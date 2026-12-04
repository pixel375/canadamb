<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BroadcastConsent
{
    public static function enabled(): bool
    {
        return (bool) config('network.broadcast_previews') && Schema::hasTable('broadcast_consents');
    }

    public static function optedIn(int $member): bool
    {
        return self::memberState($member)['opted_in'];
    }

    /** @return array{enabled:bool, opted_in:bool} */
    public static function memberState(int $member): array
    {
        $enabled = self::enabled();

        return ['enabled' => $enabled, 'opted_in' => $enabled && (bool) DB::table('broadcast_consents')->where('user_id', $member)->value('opted_in')];
    }

    public static function version(bool $optedIn): string
    {
        return hash('sha256', $optedIn ? 'announcements:enabled' : 'announcements:disabled');
    }

    public static function audience(string $audience, array $members = []): Builder
    {
        abort_if(config('network.account_restrictions') && ! Schema::hasTable('account_restrictions'), 503);

        return DB::table('broadcast_consents as consent')->join('users', 'users.id', '=', 'consent.user_id')
            ->where('consent.opted_in', true)->whereNotNull('users.email_verified_at')
            ->when(Schema::hasTable('account_restrictions'), fn (Builder $query) => $query->whereNotExists(fn (Builder $restriction) => $restriction
                ->selectRaw('1')->from('account_restrictions')->whereColumn('account_restrictions.user_id', 'users.id')
                ->whereIn('account_restrictions.status', ['suspended', 'banned'])))
            ->when($audience === 'business-owners', fn (Builder $query) => $query->whereExists(fn (Builder $membership) => $membership
                ->selectRaw('1')->from('business_memberships')->join('businesses', 'businesses.id', '=', 'business_memberships.business_id')
                ->whereColumn('business_memberships.user_id', 'users.id')->where('business_memberships.role', 'owner')->where('businesses.status', 'active')))
            ->when($audience === 'selected', fn (Builder $query) => $query->whereIn('users.id', $members));
    }
}
