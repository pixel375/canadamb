<?php

namespace App\Support;

use App\Models\PropertyListing;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class AgentPortfolios
{
    public static function enabled(): bool
    {
        return (bool) config('network.agent_portfolios') && AgentProfiles::enabled()
            && Schema::hasColumns('agent_property_links', ['property_listing_id', 'user_id', 'approval_generation',
                'publication_approved_at', 'publication_authority_reference', 'generation', 'sold_at', 'show_sold']);
    }

    // All professional ads require a live association, not merely a string
    // in a publication. The parent query supplies draft and publication aliases.
    public static function restrictProfessionalAds(Builder $snapshot): void
    {
        $enabled = self::enabled();
        $snapshot->where(function (Builder $query) use ($enabled) {
            $query->whereNotIn('publication.seller_type', ['agent', 'brokerage']);
            if ($enabled) {
                $query->orWhere(fn (Builder $professional) => $professional
                    ->whereIn('publication.seller_type', ['agent', 'brokerage'])
                    ->whereExists(fn (Builder $link) => self::currentLink($link)->whereNull('link.sold_at')));
            }
        });
    }

    private static function currentLink(Builder $query): Builder
    {
        $query->selectRaw('1')->from('agent_property_links as link')
            ->join('real_estate_agent_profiles as agent', 'agent.user_id', '=', 'link.user_id')
            ->join('users as registrant', 'registrant.id', '=', 'agent.user_id')
            ->whereColumn('link.property_listing_id', 'publication.property_listing_id')
            ->whereColumn('link.publication_approved_at', 'publication.approved_at')
            ->whereColumn('link.publication_authority_reference', 'publication.authority_reference')
            ->whereColumn('link.user_id', 'draft.owner_id')
            ->whereColumn('link.approval_generation', 'agent.approval_generation')
            ->whereColumn('agent.brokerage_name', 'publication.brokerage_name')
            ->whereColumn('agent.registration_reference', 'publication.registration_reference')
            ->where('agent.status', 'approved')->whereNotNull('agent.approved_registration_key')
            ->tap(fn ($query) => ModerationAccess::recordedReviewer($query, 'agent.reviewer_id', 'agent.user_id', 'agent-profile', 'agent.user_id'))
            ->whereNotNull('agent.registry_checked_at')->whereNotNull('agent.business_email_confirmed_at')
            ->whereIn('agent.designation', array_keys(AgentProfiles::DESIGNATIONS))
            ->whereNotNull('registrant.email_verified_at')
            ->where('agent.registration_expires_on', '>=', now()->toDateString())
            ->where('agent.recheck_at', '>', now());
        if (Schema::hasTable('account_restrictions')) {
            $query->whereNotExists(fn (Builder $blocked) => $blocked->selectRaw('1')->from('account_restrictions')
                ->whereColumn('account_restrictions.user_id', 'agent.user_id')->whereIn('status', ['suspended', 'banned']));
        } elseif (config('network.account_restrictions')) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    // Future publication writers must call this within the same transaction
    // as snapshot creation/replacement, holding the property and agent locks.
    // This method does not publish, create approvals or authorize a transaction.
    public static function bind(PropertyListing $property): void
    {
        abort_unless(self::enabled() && DB::transactionLevel() > 0, 409);
        $agent = AgentProfiles::record($property->owner_id, true);
        $publication = DB::table('property_publications')->where('property_listing_id', $property->id)->lockForUpdate()->firstOrFail();
        abort_unless($agent && AgentProfiles::approvedCard($property->owner_id)
            && in_array($publication->seller_type, ['agent', 'brokerage'], true)
            && $publication->brokerage_name === $agent->brokerage_name
            && $publication->registration_reference === $agent->registration_reference
            && trim($publication->authority_reference) !== '', 409);
        DB::table('agent_property_links')->updateOrInsert(['property_listing_id' => $property->id], [
            'user_id' => $property->owner_id, 'approval_generation' => $agent->approval_generation,
            'publication_approved_at' => $publication->approved_at, 'publication_authority_reference' => $publication->authority_reference,
            'generation' => Str::uuid()->toString(),
            'sold_at' => null, 'show_sold' => false,
        ]);
    }

    public static function card(PropertyListing $item): ?array
    {
        return self::enabled() && $item->agent_member_id ? AgentProfiles::approvedCard((int) $item->agent_member_id) : null;
    }

    public static function active(Site $site, int $member)
    {
        if (! self::enabled() || ! PublicProperties::enabled($site)) {
            return null;
        }

        return PublicProperties::visible($site)->where('agent_member_id', $member)->where('transaction', 'sale')
            ->with(PublicProperties::relations($site))->latest('approved_at')->latest('id')
            ->paginate(12, pageName: 'active_property_page')->appends(LocationScope::detailParams());
    }

    public static function sold(Site $site, int $member)
    {
        if (! self::enabled() || ! PublicProperties::enabled($site)) {
            return null;
        }

        return self::soldQuery($site, $member)->where('history.show_sold', true)
            ->orderByDesc('history.sold_at')->orderByDesc('history.property_listing_id')
            ->paginate(12, pageName: 'sold_property_page')->appends(LocationScope::detailParams());
    }

    private static function soldQuery(Site $site, int $member): Builder
    {
        $history = DB::table('property_publications as publication')
            ->join('property_listings as draft', 'draft.id', '=', 'publication.property_listing_id')
            ->join('locations as place', 'place.id', '=', 'publication.location_id')
            ->join('agent_property_links as history', 'history.property_listing_id', '=', 'publication.property_listing_id')
            ->where('history.user_id', $member)->where('draft.status', 'sold')
            ->whereNotNull('history.sold_at')->where('history.sold_at', '<=', now())
            ->whereColumn('publication.approved_at', '<=', 'history.sold_at')->whereColumn('publication.expires_at', '>', 'history.sold_at')
            ->whereColumn('draft.location_id', 'publication.location_id')
            ->where('publication.transaction', 'sale')->whereIn('publication.seller_type', ['agent', 'brokerage'])
            ->whereIn('publication.property_type', array_keys(PropertyListing::TYPES))
            ->whereNull('publication.revoked_at')->whereNotNull('publication.approved_at')
            ->where('publication.approved_at', '<=', now())->whereRaw("TRIM(publication.authority_reference) <> ''")
            ->where('place.province', 'MB')->where('place.selectable', true)
            ->when($site->location_id, fn (Builder $query, int $id) => $query->where('publication.location_id', $id))
            ->whereExists(fn (Builder $link) => self::currentLink($link)->whereNotNull('link.sold_at'))
            ->select(['publication.property_type', 'place.name as community', 'history.sold_at']);
        PropertyPublicationProvenance::restrict($history);

        return $history;
    }

    public static function soldPreference(PropertyListing $item): ?object
    {
        if ($item->status !== 'sold' || ! Schema::hasTable('agent_property_links')) {
            return null;
        }

        return DB::table('agent_property_links')->where('property_listing_id', $item->id)
            ->where('user_id', $item->owner_id)->whereNotNull('sold_at')->first();
    }

    public static function canShowSold(Site $site, int $member, int $property): bool
    {
        return self::enabled() && MemberProfiles::enabled() && PublicProperties::enabled($site)
            && self::soldQuery($site, $member)->where('history.property_listing_id', $property)->exists();
    }

    public static function updateSoldVisibility(Site $site, User $member, int $property, string $version, bool $show): void
    {
        // Withdrawing consent must work even with new portfolio writes disabled.
        abort_unless(Schema::hasTable('agent_property_links'), 404);
        DB::transaction(function () use ($site, $member, $property, $version, $show) {
            User::lockForUpdate()->findOrFail($member->id);
            if ($show) {
                abort_unless(BusinessActors::eligible($member->id) && self::enabled(), 403);
                AgentProfiles::record($member->id, true);
            }
            $item = PropertyListing::where('owner_id', $member->id)
                ->when($site->location_id, fn ($query, int $location) => $query->where('location_id', $location))
                ->lockForUpdate()->findOrFail($property);
            abort_unless($item->status === 'sold', 409);
            $link = DB::table('agent_property_links')->where('property_listing_id', $property)
                ->where('user_id', $member->id)->whereNotNull('sold_at')->lockForUpdate()->firstOrFail();
            abort_unless(hash_equals(hash('sha256', $link->generation), $version), 409);
            if ($show) {
                abort_unless(self::canShowSold($site, $member->id, $property), 409);
            }
            if ((bool) $link->show_sold === $show) {
                return;
            }
            DB::table('agent_property_links')->where('property_listing_id', $property)->update([
                'show_sold' => $show, 'generation' => Str::uuid()->toString(),
            ]);
            Audit::record('property.sold-visibility-updated', $member->id, context: ['property' => $property, 'show_sold' => $show]);
        }, attempts: 3);
    }

    public static function saleVersion(int $property): ?string
    {
        if (! self::enabled()) {
            return null;
        }
        $generation = DB::table('agent_property_links')->where('property_listing_id', $property)->whereNull('sold_at')->value('generation');

        return $generation ? hash('sha256', $generation) : null;
    }

    public static function markSold(Site $site, User $member, int $property, string $version, bool $showSold): void
    {
        abort_unless(self::enabled() && PublicProperties::enabled($site), 404);
        DB::transaction(function () use ($site, $member, $property, $version, $showSold) {
            abort_unless(BusinessActors::eligible($member->id), 403);
            AgentProfiles::record($member->id, true);
            $draft = PropertyListing::where('owner_id', $member->id)->lockForUpdate()->findOrFail($property);
            $publication = DB::table('property_publications')->where('property_listing_id', $property)->lockForUpdate()->firstOrFail();
            $link = DB::table('agent_property_links')->where('property_listing_id', $property)->lockForUpdate()->firstOrFail();
            abort_unless((int) $link->user_id === $member->id && $draft->status === 'published'
                && $publication->transaction === 'sale' && $link->sold_at === null
                && hash_equals(hash('sha256', $link->generation), $version), 409);
            abort_unless(PublicProperties::visible($site)->where('agent_member_id', $member->id)->whereKey($property)->exists(), 404);
            $draft->forceFill(['status' => 'sold'])->save();
            DB::table('agent_property_links')->where('property_listing_id', $property)->update([
                'sold_at' => now(), 'show_sold' => $showSold, 'generation' => Str::uuid()->toString(),
            ]);
            Audit::record('property.agent-reported-sold', $member->id, context: ['property' => $property, 'show_sold' => $showSold]);
        }, attempts: 3);
    }
}
