<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Schema;

final class PropertyPublicationProvenance
{
    public static function enabled(): bool
    {
        return (bool) config('network.property_publication_lifecycle')
            && Schema::hasColumns('property_automatic_publications', ['property_listing_id', 'owner_id', 'publication_approved_at',
                'authority_reference', 'authority_audit_id', 'policy_revision_id']);
    }

    // The parent query supplies publication and draft aliases.
    // Manual publication requires a reviewer or a recorded administrative self-approval.
    // Automatic records require distinct provenance; never impersonate an admin.
    public static function restrict(Builder $query): void
    {
        // Both manually and automatically approved ads require an eligible
        // current owner, including after account suspension or email changes.
        $query->whereExists(fn (Builder $owner) => $owner->selectRaw('1')->from('users as property_owner')
            ->whereColumn('property_owner.id', 'draft.owner_id')->whereNotNull('property_owner.email_verified_at'));
        if (Schema::hasTable('account_restrictions')) {
            $query->whereNotExists(fn (Builder $blocked) => $blocked->selectRaw('1')->from('account_restrictions')
                ->whereColumn('account_restrictions.user_id', 'draft.owner_id')->whereIn('status', ['suspended', 'banned']));
        } elseif (config('network.account_restrictions')) {
            $query->whereRaw('1 = 0');
        }

        $automatic = self::enabled();
        $query->where(function (Builder $mode) use ($automatic) {
            $mode->where(fn (Builder $manual) => ModerationAccess::recordedReviewer($manual,
                'publication.reviewer_id', 'draft.owner_id', 'property-publication', 'draft.id'));
            if ($automatic) {
                $mode->orWhere(fn (Builder $auto) => $auto->whereNull('publication.reviewer_id')
                    ->whereExists(fn (Builder $proof) => self::proof($proof)));
            }
        });
    }

    private static function proof(Builder $query): Builder
    {
        $query->selectRaw('1')->from('property_automatic_publications as provenance')
            ->join('users as advertiser', 'advertiser.id', '=', 'provenance.owner_id')
            ->join('audit_logs as authority', 'authority.id', '=', 'provenance.authority_audit_id')
            ->join('configuration_revisions as policy', 'policy.id', '=', 'provenance.policy_revision_id')
            ->whereColumn('provenance.property_listing_id', 'publication.property_listing_id')
            ->whereColumn('provenance.owner_id', 'draft.owner_id')
            ->whereColumn('provenance.publication_approved_at', 'publication.approved_at')
            ->whereColumn('provenance.authority_reference', 'publication.authority_reference')
            ->whereColumn('authority.actor_id', 'provenance.owner_id')
            ->where('authority.action', 'property-publication.authority-confirmed')
            ->whereColumn('authority.context->property', 'publication.property_listing_id')
            ->whereColumn('authority.context->reference', 'publication.authority_reference')
            ->whereColumn('authority.created_at', '<=', 'publication.approved_at')
            ->whereNotNull('advertiser.email_verified_at');
        if (Schema::hasTable('account_restrictions')) {
            $query->whereNotExists(fn (Builder $blocked) => $blocked->selectRaw('1')->from('account_restrictions')
                ->whereColumn('account_restrictions.user_id', 'advertiser.id')->whereIn('status', ['suspended', 'banned']));
        } elseif (config('network.account_restrictions')) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }
}
