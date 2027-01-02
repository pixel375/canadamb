<?php

namespace App\Support;

use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PropertyPublishing
{
    public static function hasSnapshots(): bool
    {
        return Schema::hasTable('property_publications');
    }

    // Merely staging the snapshot table must not alter the private workspace.
    // Existing advertisements must remain manageable after a feature shutdown.
    public static function hasWorkspacePublications(): bool
    {
        return self::hasSnapshots() && (((config('network.real_estate_public_listings') || PublicProperties::privatePreviewEnabled()) && PropertyPublicationProvenance::enabled())
            || DB::table('property_publications')->exists());
    }

    public static function enabled(Site $site): bool
    {
        return (bool) config('network.property_drafts') && PublicProperties::enabled($site)
            && PropertyPublicationProvenance::enabled();
    }

    public static function submit(Site $site, User $member, int $property, array $data): bool
    {
        abort_unless(self::enabled($site), 404);

        return DB::transaction(function () use ($site, $member, $property, $data) {
            abort_unless(BusinessActors::eligible($member->id), 403);
            $item = self::item($site, $property, $member->id);
            abort_unless(in_array($item->status, ['draft', 'changes_requested'], true), 409, 'This property is not an editable draft.');
            abort_unless(hash_equals($item->contentVersion(), $data['version']), 409, 'Draft changed. Reload before requesting publication.');
            abort_if(DB::table('property_publications')->where('property_listing_id', $item->id)->exists(), 409);
            $action = self::submissionAction($item);
            $policy = self::policy($item, $action);
            $previouslyReviewed = $item->status === 'changes_requested';
            $agent = self::advertiser($item, $data['authorization_capacity']);
            self::checkCopy($item);
            $photos = self::photoProof($item);
            $item->forceFill(['status' => 'submitted', 'review_note' => null])->save();
            $reference = 'property-'.Str::uuid()->toString();
            $audit = DB::table('audit_logs')->insertGetId([
                'action' => 'property-publication.authority-confirmed', 'actor_id' => $member->id,
                'site_id' => $site->id, 'created_at' => now(),
                'context' => json_encode(['property' => $item->id, 'reference' => $reference,
                    'capacity' => $data['authorization_capacity'], 'version' => 1,
                    'content_sha256' => $item->contentFingerprint(), 'photos_sha256' => self::digest($photos),
                    'agent_generation' => $agent?->approval_generation], JSON_THROW_ON_ERROR),
            ]);
            $automatic = ! $previouslyReviewed && PublicationPolicy::eligible($policy['mode'], $member);
            // Builder/other nonstandard authority stays in human review until
            // its eligibility can be independently assessed. No blanket exemption.
            if (! $automatic || $policy['local_manual'] || $item->seller_type === 'builder') {
                return false;
            }
            self::publish($item, $photos, $agent, $reference, $audit, $policy['revision'], null);

            return true;
        }, attempts: 3);
    }

    public static function revisionEnabled(Site $site): bool
    {
        return self::enabled($site) && Schema::hasColumns('property_publication_history', [
            'id', 'property_listing_id', 'owner_id', 'reviewer_id', 'retired_at', 'reason', 'record',
        ]);
    }

    public static function renew(Site $site, User $member, int $property, array $data): bool
    {
        abort_unless(self::revisionEnabled($site), 404);

        return DB::transaction(function () use ($site, $member, $property, $data) {
            $item = self::retireForRevision($site, $member, $property, $data['version'], 'renewal');
            $data['version'] = $item->fresh()->contentVersion();

            // Renewal uses fresh consent and the current policy; a manual
            // renewal stays offline until a reviewer approves the new snapshot.
            return self::submit($site, $member, $property, $data);
        }, attempts: 3);
    }

    public static function reopen(Site $site, User $member, int $property, string $version): void
    {
        abort_unless(self::revisionEnabled($site), 404);
        DB::transaction(fn () => self::retireForRevision($site, $member, $property, $version, 'editing'), attempts: 3);
    }

    private static function retireForRevision(Site $site, User $member, int $property, string $version, string $reason): PropertyListing
    {
        abort_unless(BusinessActors::eligible($member->id), 403);
        $item = self::item($site, $property, $member->id);
        abort_unless($item->status === 'published' && hash_equals($item->contentVersion(), $version), 409);
        $snapshot = DB::table('property_publications')->where('property_listing_id', $property)->lockForUpdate()->firstOrFail();
        abort_unless($snapshot->revoked_at === null, 409);
        abort_if(ContentReports::propertyPending($property), 409, 'This advertisement has a pending report. You may withdraw it, or contact support before editing or renewing.');
        $photos = DB::table('property_publication_photos')->where('property_listing_id', $property)->lockForUpdate()->get();
        $automatic = DB::table('property_automatic_publications')->where('property_listing_id', $property)->lockForUpdate()->first();
        $agent = Schema::hasTable('agent_property_links')
            ? DB::table('agent_property_links')->where('property_listing_id', $property)->lockForUpdate()->first() : null;
        abort_if($agent?->sold_at !== null, 409);
        DB::table('property_publication_history')->insert([
            'property_listing_id' => $property, 'owner_id' => $member->id, 'reviewer_id' => $snapshot->reviewer_id,
            'retired_at' => now(), 'reason' => $reason,
            'record' => json_encode(['snapshot' => $snapshot, 'photos' => $photos, 'automatic' => $automatic, 'agent' => $agent], JSON_THROW_ON_ERROR),
        ]);
        // Archive the previous approval metadata before detaching dependent
        // records. Underlying draft photos remain available to the owner.
        if ($agent) {
            DB::table('agent_property_links')->where('property_listing_id', $property)->delete();
        }
        DB::table('property_automatic_publications')->where('property_listing_id', $property)->delete();
        DB::table('property_publication_photos')->where('property_listing_id', $property)->delete();
        DB::table('property_publications')->where('property_listing_id', $property)->delete();
        $item->forceFill(['status' => 'draft', 'review_note' => null])->save();
        Audit::record('property-publication.retired-for-revision', $member->id, context: ['property' => $property, 'reason' => $reason]);

        return $item;
    }

    public static function consent(PropertyListing $item): ?array
    {
        if ($item->status !== 'submitted') {
            return null;
        }
        $event = $item->latestLifecycleEvent();
        if (! $event || $event->action !== 'property-publication.authority-confirmed' || (int) $event->actor_id !== (int) $item->owner_id) {
            return null;
        }
        $context = json_decode($event->context, true, flags: JSON_THROW_ON_ERROR);
        if (($context['version'] ?? null) !== 1 || ($context['property'] ?? null) !== $item->id
            || ! is_string($context['reference'] ?? null) || ! is_string($context['content_sha256'] ?? null)
            || ! hash_equals($item->contentFingerprint(), $context['content_sha256'])) {
            return null;
        }

        return $context + ['audit_id' => $event->id];
    }

    public static function approve(Site $site, User $reviewer, int $property, string $version): void
    {
        abort_unless(self::enabled($site) && $site->isNetwork(), 404);
        DB::transaction(function () use ($site, $reviewer, $property, $version) {
            BusinessActors::reviewer($reviewer->id);
            $item = self::item($site, $property);
            ModerationAccess::authorizeSubmissionReview($reviewer->id, (int) $item->owner_id === $reviewer->id, 'property-publication', $property);
            abort_unless(BusinessActors::eligible($item->owner_id), 403);
            abort_unless(hash_equals($item->contentVersion(), $version), 409);
            $consent = self::consent($item);
            abort_unless($consent && ! DB::table('property_publications')->where('property_listing_id', $item->id)->exists(), 409);
            $policy = self::policy($item);
            $agent = self::advertiser($item, $consent['capacity']);
            abort_unless(($consent['agent_generation'] ?? null) === $agent?->approval_generation, 409);
            self::checkCopy($item);
            $photos = self::photoProof($item);
            abort_unless(hash_equals($consent['photos_sha256'], self::digest($photos)), 409);
            self::publish($item, $photos, $agent, $consent['reference'], $consent['audit_id'], $policy['revision'], $reviewer->id);
            OwnerNotifications::record($item->owner_id, 'property', $item->id, 'approved');
        }, attempts: 3);
    }

    public static function complete(Site $site, User $member, int $property, string $version): string
    {
        abort_unless(self::enabled($site), 404);

        return DB::transaction(function () use ($site, $member, $property, $version) {
            abort_unless(BusinessActors::eligible($member->id), 403);
            $item = self::item($site, $property, $member->id);
            abort_unless($item->status === 'published' && hash_equals($item->contentVersion(), $version), 409);
            $snapshot = DB::table('property_publications')->where('property_listing_id', $property)->lockForUpdate()->firstOrFail();
            abort_unless(PublicProperties::visible($site)->whereKey($property)->exists(), 404);
            // Professional sales continue through the generation-bound sold portfolio action.
            abort_if($snapshot->transaction === 'sale' && in_array($snapshot->seller_type, ['agent', 'brokerage'], true), 409);
            $status = $snapshot->transaction === 'rent' ? 'rented' : 'sold';
            $item->forceFill(['status' => $status])->save();
            Audit::record('property-publication.completed', $member->id, context: ['property' => $property, 'status' => $status]);

            return $status;
        }, attempts: 3);
    }

    public static function withdraw(Site $site, User $actor, int $property, string $version, bool $administrator): void
    {
        // Withdrawal is available even if new publication is switched off.
        abort_unless(self::hasSnapshots(), 404);
        DB::transaction(function () use ($site, $actor, $property, $version, $administrator) {
            if ($administrator) {
                abort_unless($site->isNetwork(), 403);
                BusinessActors::reviewer($actor->id);
            } else {
                User::lockForUpdate()->findOrFail($actor->id);
            }
            $item = self::item($site, $property, $administrator ? null : $actor->id);
            if ($administrator) {
                ModerationAccess::authorizeSubmissionReview($actor->id, (int) $item->owner_id === $actor->id, 'property-withdrawal', $property);
            }
            abort_unless(in_array($item->status, ['published', 'sold', 'rented'], true) && hash_equals($item->contentVersion(), $version), 409);
            $snapshot = DB::table('property_publications')->where('property_listing_id', $item->id)->lockForUpdate()->firstOrFail();
            abort_unless($snapshot->revoked_at === null, 409);
            DB::table('property_publications')->where('property_listing_id', $item->id)->update(['revoked_at' => now()]);
            $item->forceFill(['status' => 'withdrawn'])->save();
            Audit::record('property-publication.withdrawn', $actor->id, context: ['property' => $item->id, 'administrator' => $administrator]);
            if ($administrator) {
                OwnerNotifications::record($item->owner_id, 'property', $item->id, 'removed');
            }
        }, attempts: 3);
    }

    private static function item(Site $site, int $property, ?int $owner = null): PropertyListing
    {
        return PropertyListing::when($owner !== null, fn ($query) => $query->where('owner_id', $owner))
            ->when($site->location_id, fn ($query, int $location) => $query->where('location_id', $location))
            ->lockForUpdate()->findOrFail($property);
    }

    private static function submissionAction(PropertyListing $item): string
    {
        if (! Schema::hasTable('property_publication_history')) {
            return 'create';
        }

        $reason = DB::table('property_publication_history')->where('property_listing_id', $item->id)->latest('id')->value('reason');

        return match ($reason) {
            'renewal' => 'renew',
            'editing' => 'edit',
            default => 'create',
        };
    }

    private static function policy(PropertyListing $item, string $action = 'create'): array
    {
        $state = DB::table('network_configuration')->where('id', 1)->lockForUpdate()->firstOrFail();
        $place = Location::selectable()->lockForUpdate()->findOrFail($item->location_id);
        $local = Site::where('location_id', $place->id)->lockForUpdate()->first();
        $settings = app(NetworkSettings::class)->revision($state->published_id);
        foreach (['marketplace', 'real-estate'] as $module) {
            abort_unless(($settings['modules'][$module] ?? false) === true, 409);
            abort_if($local && in_array($module, $settings['permitted_module_overrides'], true)
                && ($local->overrides['modules'][$module] ?? true) === false, 409);
        }

        return ['revision' => $state->published_id, 'mode' => PublicationPolicy::mode($settings, 'properties', $action),
            'local_manual' => PublicationPolicy::localManual($local, 'properties', $action)];
    }

    private static function advertiser(PropertyListing $item, string $capacity): ?object
    {
        if (in_array($item->seller_type, ['agent', 'brokerage'], true)) {
            abort_unless(AgentPortfolios::enabled() && $capacity === 'authorized-agent', 422, 'A verified agent and current owner authorization are required.');
            $agent = AgentProfiles::record($item->owner_id, true);
            abort_unless($agent && AgentProfiles::approvedCard($item->owner_id), 422, 'A current verified agent profile is required.');

            return $agent;
        }
        abort_unless($capacity === 'owner'
            && in_array($item->seller_type, $item->transaction === 'sale' ? ['owner', 'builder'] : ['owner', 'landlord'], true),
            422, 'The advertiser capacity does not match the property transaction.');

        return null;
    }

    private static function checkCopy(PropertyListing $item): void
    {
        $copy = $item->title."\n".$item->description;
        $invalid = ! in_array($item->transaction, ['sale', 'rent'], true)
            || ! isset(PropertyListing::TYPES[$item->property_type]) || $item->price_cents <= 0
            || preg_match('~https?://|www[.]|[A-Z0-9._%+-]+@[A-Z0-9.-]+[.][A-Z]{2,}|(?:\+?1[ .-]?)?\(?[0-9]{3}\)?[ .-]?[0-9]{3}[ .-]?[0-9]{4}~i', $copy);
        foreach ([$item->private_address, $item->legal_land_description] as $private) {
            if (is_string($private) && trim($private) !== '' && Str::contains(Str::lower($copy), Str::lower(trim($private)))) {
                $invalid = true;
            }
        }
        if ($invalid) {
            throw ValidationException::withMessages(['publication' => 'Review the property details. Remove contact information, links and private address or legal description from the public copy.']);
        }
    }

    private static function photoProof(PropertyListing $item): array
    {
        $photos = $item->photos()->lockForUpdate()->get();
        abort_if($photos->count() > 6, 409);
        $rows = [];
        foreach ($photos as $photo) {
            $row = ['property_listing_id' => $item->id, 'property_photo_id' => $photo->id];
            foreach (['image' => false, 'thumbnail' => true] as $kind => $thumbnail) {
                $path = $photo->{$kind.'_path'};
                abort_unless(ListingPhotos::readablePath('local', 'property-drafts', $path, $thumbnail), 409);
                $bytes = @file_get_contents(Storage::disk('local')->path($path), false, null, 0, 8 * 1024 * 1024 + 1);
                abort_unless(is_string($bytes) && strlen($bytes) <= 8 * 1024 * 1024
                    && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP', 409);
                $row[$kind.'_path'] = $path;
                $row[$kind.'_sha256'] = hash('sha256', $bytes);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private static function digest(array $rows): string
    {
        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    private static function publish(PropertyListing $item, array $photos, ?object $agent, string $reference, int $audit, int $policy, ?int $reviewer): void
    {
        $at = now();
        // Proposed limits for private acceptance; adoption required before launch.
        $expires = $at->copy()->addDays($item->transaction === 'rent' ? 30 : 60);
        DB::table('property_publications')->insert($item->only([
            'location_id', 'title', 'description', 'transaction', 'property_type', 'seller_type', 'price_cents',
            'bedrooms', 'bathrooms', 'floor_area', 'acreage', 'year_built', 'pets_allowed',
        ]) + [
            'available_on' => $item->available_on?->toDateString(), 'property_listing_id' => $item->id,
            'reviewer_id' => $reviewer, 'brokerage_name' => $agent?->brokerage_name,
            'registration_reference' => $agent?->registration_reference, 'authority_reference' => $reference,
            'approved_at' => $at, 'expires_at' => $expires,
        ]);
        if ($photos) {
            DB::table('property_publication_photos')->insert($photos);
        }
        if ($reviewer === null) {
            DB::table('property_automatic_publications')->insert([
                'property_listing_id' => $item->id, 'owner_id' => $item->owner_id, 'publication_approved_at' => $at,
                'authority_reference' => $reference, 'authority_audit_id' => $audit, 'policy_revision_id' => $policy,
            ]);
        }
        if ($agent) {
            AgentPortfolios::bind($item);
        }
        $item->forceFill(['status' => 'published'])->save();
        Audit::record('property-publication.published', $reviewer, context: [
            'property' => $item->id, 'authority_audit_id' => $audit, 'policy_revision_id' => $policy,
            'mode' => $reviewer === null ? 'automatic' : 'manual', 'photo_sha256' => self::digest($photos),
        ]);
    }
}
