<?php

namespace App\Console\Commands;

use App\Support\IdentityMail;
use App\Support\NetworkUrl;
use Illuminate\Console\Command;

class IdentityMailCheck extends Command
{
    protected $signature = 'network:identity-mail-check';

    protected $description = 'Check identity mail configuration without connecting or printing credentials';

    public function handle(): int
    {
        if (config('network.prelaunch')) {
            if (config('mail.default') !== 'array') {
                $this->error('Prelaunch identity mail must use the non-delivering array transport.');

                return self::FAILURE;
            }
            $this->info('Prelaunch mail is safely suppressed. Real delivery remains untested.');
            $this->line('Post-preview account mailer: '.(IdentityMail::publicConfigured() ? 'configured' : 'needs review'));
            foreach (IdentityMail::configurationChecks() as $name => $passed) {
                $this->line(str_replace('_', ' ', $name).': '.($passed ? 'configured' : 'needs review'));
            }

            return self::SUCCESS;
        }

        $smtp = config('mail.mailers.smtp', []);
        $from = config('mail.from.address');
        $support = NetworkUrl::main()->contact_email;
        $checks = [
            'Authenticated SMTP mailer' => config('mail.default') === 'smtp'
                && filled($smtp['host'] ?? null) && ! in_array($smtp['host'], ['localhost', '127.0.0.1', '::1'], true)
                && filled($smtp['username'] ?? null) && filled($smtp['password'] ?? null),
            'SMTP port and transport scheme' => in_array((int) ($smtp['port'] ?? 0), [465, 587], true)
                && (($smtp['port'] ?? 0) == 465 ? ($smtp['scheme'] ?? null) === 'smtps' : in_array($smtp['scheme'] ?? null, [null, 'smtp'], true)),
            'Sender address' => is_string($from) && filter_var($from, FILTER_VALIDATE_EMAIL) && ! str_ends_with($from, '@example.com') && ! str_ends_with($from, '@example.test'),
            'CanadaMB sender name' => config('mail.from.name') === 'CanadaMB',
            'Approved public SMTP profile' => IdentityMail::publicConfigured(),
            'Central support address' => is_string($support) && filter_var($support, FILTER_VALIDATE_EMAIL) && ! str_ends_with($support, '@example.com') && ! str_ends_with($support, '@example.test'),
        ];
        foreach ($checks as $label => $passed) {
            $this->line($label.': '.($passed ? 'configured' : 'needs review'));
        }
        $this->info('Configuration check only; TLS, credentials, DNS and inbox delivery require separate acceptance.');

        return in_array(false, array_map('boolval', $checks), true) ? self::FAILURE : self::SUCCESS;
    }
}
