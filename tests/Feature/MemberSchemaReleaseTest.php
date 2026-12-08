<?php

namespace Tests\Feature;

use App\Support\MemberProfileTransition;
use App\Support\MemberSchemaRelease;
use RuntimeException;
use Tests\TestCase;

class MemberSchemaReleaseTest extends TestCase
{
    public function test_release_execution_is_closed_in_testing(): void
    {
        $this->expectException(RuntimeException::class);
        MemberSchemaRelease::execute();
    }

    public function test_independent_signed_restore_and_approval_bind_exact_context_and_expire(): void
    {
        $restorePair = sodium_crypto_sign_keypair();
        $approvalPair = sodium_crypto_sign_keypair();
        $restoreKey = sodium_crypto_sign_publickey($restorePair);
        $approvalKey = sodium_crypto_sign_publickey($approvalPair);
        $signRestore = fn ($bytes) => sodium_crypto_sign_detached($bytes, sodium_crypto_sign_secretkey($restorePair));
        $signApproval = fn ($bytes) => sodium_crypto_sign_detached($bytes, sodium_crypto_sign_secretkey($approvalPair));
        $now = 1800000000;
        $context = [
            'candidate' => str_repeat('a', 40), 'source_release' => str_repeat('b', 40), 'database' => 'fixture',
            'baseline_sha256' => str_repeat('c', 64), 'files' => MemberProfileTransition::manifest(),
            'preflight_sha256' => str_repeat('d', 64), 'database_digest' => str_repeat('e', 64), 'media_digest' => str_repeat('f', 64),
        ];
        $restore = ['scope' => MemberSchemaRelease::RESTORE_SCOPE] + $context + [
            'restored_at' => $now - 10, 'database_restored' => true, 'media_restored' => true,
            'on_host' => true, 'isolated' => true, 'isolation_sha256' => str_repeat('1', 64), 'run_identity' => str_repeat('2', 32),
        ];
        $restoreBytes = json_encode($restore, JSON_THROW_ON_ERROR);
        $approval = ['scope' => MemberSchemaRelease::APPROVAL_SCOPE] + $context + [
            'restore_sha256' => hash('sha256', $restoreBytes),
            'nonce' => str_repeat('3', 32), 'issued_at' => $now - 5, 'expires_at' => $now + 60,
        ];
        $approvalBytes = json_encode($approval, JSON_THROW_ON_ERROR);
        $verify = fn ($ctx, $rb, $rs, $rk, $ab, $as, $ak, $clock) => MemberSchemaRelease::authenticate($ctx, $rb, $rs, $rk, $ab, $as, $ak, $clock);
        $valid = [$context, $restoreBytes, $signRestore($restoreBytes), $restoreKey, $approvalBytes, $signApproval($approvalBytes), $approvalKey, $now];
        $receipt = $verify(...$valid);
        $this->assertSame($approval['nonce'], $receipt['nonce']);
        $this->assertSame($context['candidate'], $receipt['commit']);
        $this->assertSame(MemberProfileTransition::fingerprint($context['files']), $receipt['manifest_sha256']);
        $reject = function (array $args) use ($verify): void {
            try {
                $verify(...$args);
                $this->fail('Invalid authorization accepted.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Member schema authorization refused.', $exception->getMessage());
            }
        };
        foreach ($context as $field => $value) {
            $args = $valid;
            $args[0][$field] = 'wrong';
            $reject($args);
        }
        foreach ([1, 2, 4, 5] as $index) {
            $args = $valid;
            $args[$index][0] = $args[$index][0] === 'x' ? 'y' : 'x';
            $reject($args);
        }
        $args = $valid;
        $args[6] = $restoreKey;
        $reject($args);
        $args = $valid;
        $args[7] = $now + 61;
        $reject($args);
        foreach (['database_restored', 'media_restored', 'on_host', 'isolated'] as $field) {
            $badRestore = array_replace($restore, [$field => false]);
            $bytes = json_encode($badRestore, JSON_THROW_ON_ERROR);
            $badApproval = json_encode(array_replace($approval, ['restore_sha256' => hash('sha256', $bytes)]), JSON_THROW_ON_ERROR);
            $reject([$context, $bytes, $signRestore($bytes), $restoreKey, $badApproval, $signApproval($badApproval), $approvalKey, $now]);
        }
        $directory = sys_get_temp_dir().'/cmb-release-auth-'.bin2hex(random_bytes(12));
        $this->assertTrue(mkdir($directory, 0700));
        try {
            MemberSchemaRelease::consume($directory, $receipt);
            $marker = $directory.'/used-'.$receipt['nonce'];
            $this->assertSame(MemberProfileTransition::fingerprint($receipt), file_get_contents($marker));
            try {
                MemberSchemaRelease::consume($directory, $receipt);
                $this->fail('Receipt replay accepted.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Member schema authorization refused.', $exception->getMessage());
            }
            $this->assertSame(MemberProfileTransition::fingerprint($receipt), file_get_contents($marker));
        } finally {
            foreach (glob($directory.'/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }
}
