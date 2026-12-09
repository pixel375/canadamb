<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class LaunchTerms
{
    // Publish a new edition at its own URL. Do not rewrite an accepted edition.
    public const VERSION = '2026-12-v1';

    public const PATH = '/terms/'.self::VERSION;

    public const ACCEPTED_ACTION = 'identity.terms.accepted';

    public static function accepted(int $member): bool
    {
        return DB::table('audit_logs')
            ->where('actor_id', $member)
            ->where('action', self::ACCEPTED_ACTION)
            ->where('context->version', self::VERSION)
            ->exists();
    }

    public static function acceptExisting(int $member, ?int $site): void
    {
        DB::transaction(function () use ($member, $site): void {
            User::query()->whereKey($member)->lockForUpdate()->firstOrFail();

            if (! self::accepted($member)) {
                Audit::record(self::ACCEPTED_ACTION, $member, $site, ['version' => self::VERSION]);
            }
        }, attempts: 3);
    }
}
