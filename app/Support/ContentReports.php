<?php

namespace App\Support;

use App\Models\Business;
use App\Models\BusinessUpdate;
use App\Models\CommunityEvent;
use App\Models\CommunityReply;
use App\Models\CommunityThread;
use App\Models\JobPosting;
use App\Models\Message;
use App\Models\PropertyListing;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ContentReports
{
    public const TYPES = ['discussion' => 'Discussion', 'reply' => 'Discussion reply', 'event' => 'Event', 'job' => 'Job posting', 'business' => 'Business profile', 'business-update' => 'Business update', 'profile' => 'Member profile', 'property' => 'Property advertisement', 'message' => 'Private message', 'message-photo' => 'Private message photo', 'message-document' => 'Private text attachment'];

    private const PREVIEW_REVIEWABLE_TYPES = ['discussion', 'reply', 'event', 'job', 'business', 'business-update', 'profile'];

    public const REASONS = ['spam' => 'Spam or scam', 'harassment' => 'Harassment or threats', 'privacy' => 'Personal information', 'misleading' => 'Misleading content', 'other' => 'Other concern'];

    public static function previewReviewable(string $type): bool
    {
        return in_array($type, self::PREVIEW_REVIEWABLE_TYPES, true);
    }

    public static function enabled(): bool
    {
        return (bool) config('network.content_reports') && Schema::hasTable('content_reports');
    }

    public static function visible(Site $site, string $type, int $id, int $member): Model
    {
        abort_unless(self::enabled(), 404);
        // Profiles and inboxes are network-wide, rather than geographically scoped.
        if ($type === 'profile') {
            return User::whereKey($id)->where('id', '!=', $member)->firstOrFail();
        }
        if (self::privateType($type)) {
            abort_if($type === 'message-photo' && ! MessageAttachments::enabled(), 404);
            abort_if($type === 'message-document' && ! MessageDocuments::enabled(), 404);

            return Message::whereKey($id)->where('sender_id', '!=', $member)
                ->whereHas('conversation', fn ($query) => $query->forMember($member))
                ->when($type === 'message-photo', fn ($query) => $query->whereHas('attachment'))
                ->when($type === 'message-document', fn ($query) => $query->whereHas('document'))->firstOrFail();
        }

        if ($type === 'property') {
            abort_unless(self::propertyReportingEnabled(), 404);

            return PublicProperties::visible($site)->whereNotIn('id', PropertyListing::where('owner_id', $member)->select('id'))->findOrFail($id);
        }

        $community = app(Community::class);
        $module = match ($type) {
            'event' => 'events', 'job' => 'jobs', 'business', 'business-update' => 'businesses', default => 'community',
        };
        abort_unless($community->enabled($site, $module), 404);

        return match ($type) {
            'discussion' => $community->threads($site->location_id)
                ->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $member))->findOrFail($id),
            'reply' => CommunityReply::where('status', 'approved')
                ->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $member))
                ->whereHas('thread', fn ($query) => $query->where('status', 'approved')
                    ->when($site->location_id, fn ($thread, $location) => $thread->where('location_id', $location)))->findOrFail($id),
            'event' => $community->events($site->location_id)->whereIn('status', ['approved', 'cancelled'])->findOrFail($id),
            'job' => app(JobBoard::class)->visible($site->location_id)->findOrFail($id),
            'business' => app(BusinessDirectory::class)->visible($site)->findOrFail($id),
            'business-update' => app(BusinessDirectory::class)->updates($site->location_id)->findOrFail($id),
            default => abort(404),
        };
    }

    public static function reviewQueue(int $reviewer): Builder
    {
        $query = DB::table('content_reports')->where(fn ($report) => $report->whereNull('reporter_id')->orWhere('reporter_id', '!=', $reviewer))
            ->where(fn ($report) => $report->whereNotIn('target_type', ['message', 'message-photo', 'message-document'])
                ->orWhere(fn ($private) => $private->whereIn('target_type', ['message', 'message-photo', 'message-document'])
                    ->whereExists(fn ($messages) => $messages->selectRaw('1')->from('messages')
                        ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                        ->whereColumn('messages.id', 'content_reports.target_id')
                        ->whereColumn('messages.sender_id', '!=', 'content_reports.reporter_id')
                        ->where(fn ($participants) => $participants->whereColumn('conversations.buyer_id', 'content_reports.reporter_id')
                            ->orWhereColumn('conversations.seller_id', 'content_reports.reporter_id'))
                        ->where('conversations.buyer_id', '!=', $reviewer)
                        ->where('conversations.seller_id', '!=', $reviewer))))
            ->where(fn ($report) => $report->where('target_type', '!=', 'profile')->orWhere('target_id', '!=', $reviewer));

        foreach (['discussion' => 'community_threads', 'reply' => 'community_replies', 'event' => 'community_events', 'job' => 'job_postings', 'business-update' => 'business_updates'] as $type => $table) {
            $query->where(fn ($report) => $report->where('target_type', '!=', $type)
                ->orWhereNotExists(fn ($target) => $target->selectRaw('1')->from($table)->whereColumn($table.'.id', 'content_reports.target_id')->where('author_id', $reviewer)));
        }
        $query->where(fn ($report) => $report->where('target_type', '!=', 'property')
            ->orWhereNotExists(fn ($target) => $target->selectRaw('1')->from('property_listings')
                ->whereColumn('property_listings.id', 'content_reports.target_id')->where('owner_id', $reviewer)));
        $query->where(fn ($report) => $report->where('target_type', '!=', 'business')
            ->orWhereNotExists(fn ($members) => $members->selectRaw('1')->from('business_memberships')
                ->whereColumn('business_id', 'content_reports.target_id')->where('user_id', $reviewer)));
        foreach (['job' => 'job_postings', 'business-update' => 'business_updates'] as $type => $table) {
            $query->where(fn ($report) => $report->where('target_type', '!=', $type)
                ->orWhereNotExists(fn ($members) => $members->selectRaw('1')->from($table)
                    ->join('business_locations', 'business_locations.id', '=', $table.'.business_location_id')
                    ->join('business_memberships', 'business_memberships.business_id', '=', 'business_locations.business_id')
                    ->whereColumn($table.'.id', 'content_reports.target_id')->where('business_memberships.user_id', $reviewer)));
        }

        if (ModerationAccess::previewOwner(User::findOrFail($reviewer))) {
            return DB::table('content_reports')->where(fn ($reports) => $reports
                ->whereIn('target_type', self::PREVIEW_REVIEWABLE_TYPES)->orWhereIn('id', $query->select('id')));
        }

        return $query;
    }

    public static function privateType(string $type): bool
    {
        return in_array($type, ['message', 'message-photo', 'message-document'], true);
    }

    public static function label(Model $target): string
    {
        return $target instanceof Message ? 'Reported private message' : ($target->title ?? $target->name ?? 'Discussion reply');
    }

    public static function relatedReviewPath(string $type, Model $target): ?string
    {
        $id = (int) $target->id;
        $section = match ($type) {
            'discussion' => 'threads',
            'reply' => $target->thread?->status === 'approved' || in_array($target->status, ['rejected', 'withdrawn', CommunityReply::STATUS_REMOVED], true) ? 'replies' : null,
            'event' => 'events',
            default => null,
        };
        if ($section !== null) {
            return '/admin/community?kind='.$section.'&reference='.$id.'#'.$section;
        }
        if (in_array($type, ['business', 'business-update'], true)) {
            $section = $type === 'business' ? 'profiles' : 'updates';
            $history = $target->status === 'pending' ? 'pending' : 'completed';

            return '/admin/business-review?history='.$history.'&kind='.$section.'&reference='.$id.'#'.$section;
        }

        return match ($type) {
            'job' => '/admin/jobs?reference='.$id,
            'profile' => '/admin/members?reference='.$id,
            default => null,
        };
    }

    public static function publicPath(string $type, Model $target): ?string
    {
        return match ($type) {
            'discussion' => '/community/'.$target->id,
            'reply' => '/community/'.$target->thread_id.'/replies/'.$target->id,
            'event' => '/events/'.$target->id,
            'job' => '/jobs/'.$target->id,
            'business' => '/businesses/'.$target->slug,
            default => null,
        };
    }

    // Only link to currently visible public content, never to private evidence
    // or a replacement property advertisement that was not the reported version.
    public static function livePath(string $type, Model $target): ?string
    {
        $site = NetworkUrl::main();
        $community = app(Community::class);
        $directory = app(BusinessDirectory::class);
        $jobs = app(JobBoard::class);
        $id = (int) $target->id;
        $path = match ($type) {
            'discussion' => $community->enabled($site, 'community') && $target->status === 'approved' ? '/community/'.$id : null,
            'reply' => $community->enabled($site, 'community') && $target->status === 'approved' && $target->thread?->status === 'approved' ? '/community/'.$target->thread_id.'/replies/'.$id : null,
            'event' => $community->enabled($site, 'events') && in_array($target->status, ['approved', 'cancelled'], true) ? '/events/'.$id : null,
            'job' => $jobs->enabled($site) && $jobs->visible(null)->whereKey($id)->exists() ? '/jobs/'.$id : null,
            'profile' => '/users/'.$id,
            'business' => $directory->enabled($site) && $directory->visible($site)->whereKey($id)->exists() ? '/businesses/'.$target->slug : null,
            'business-update' => self::liveUpdatePath($directory, $site, $target),
            'property' => $target->status === 'published' && PublicProperties::visible($site)->whereKey($id)->exists() ? '/real-estate/'.$id : null,
            'listing' => app(Marketplace::class)->enabled($site) && app(Marketplace::class)->visible($site)->whereKey($id)->exists() ? '/marketplace/'.$id : null,
            default => null,
        };

        return $path !== null && request()->attributes->get('site')?->isNetwork() === false ? NetworkUrl::to($site, $path) : $path;
    }

    private static function liveUpdatePath(BusinessDirectory $directory, Site $site, BusinessUpdate $update): ?string
    {
        if (! $directory->enabled($site) || ! $directory->updates(null)->whereKey($update->id)->exists()) {
            return null;
        }
        $business = $update->branch?->business;
        if (! $business) {
            return null;
        }
        $position = $directory->updates(null)->whereIn('business_location_id', $business->openLocations()->pluck('id'))
            ->where(fn ($query) => $query->where('published_at', '>', $update->published_at)
                ->orWhere(fn ($same) => $same->where('published_at', $update->published_at)->where('id', '>=', $update->id)))->count();
        $page = max(1, (int) ceil($position / 12));

        return '/businesses/'.$business->slug.($page > 1 ? '?page='.$page : '').'#business-update-'.$update->id;
    }

    public static function summary(Model $target): string
    {
        return $target instanceof User ? 'Public display name only.' : (string) ($target->body ?? $target->description ?? '');
    }

    public static function conflicts(Model $target, int $reviewer): bool
    {
        if ($target instanceof PropertyListing) {
            return (int) $target->owner_id === $reviewer;
        }
        if ($target instanceof User) {
            return (int) $target->id === $reviewer;
        }
        if ($target instanceof Message) {
            return ! $target->conversation || in_array($reviewer, [(int) $target->conversation->buyer_id, (int) $target->conversation->seller_id], true);
        }
        if ((int) $target->author_id === $reviewer) {
            return true;
        }
        $business = $target instanceof Business ? $target : (($target instanceof JobPosting || $target instanceof BusinessUpdate) ? $target->branch?->business : null);

        return $business && $business->members()->whereKey($reviewer)->exists();
    }

    public static function propertyReportingEnabled(): bool
    {
        return self::enabled() && Schema::hasColumns('content_reports', ['target_generation', 'property_evidence']);
    }

    public static function propertyGeneration(object $snapshot): string
    {
        return hash('sha256', json_encode([$snapshot->authority_reference, $snapshot->approved_at], JSON_THROW_ON_ERROR));
    }

    // Caller holds the property lock and has checked current public visibility.
    public static function propertyEvidence(int $property): array
    {
        $snapshot = DB::table('property_publications')->where('property_listing_id', $property)->firstOrFail();
        $fields = ['title', 'description', 'location_id', 'transaction', 'property_type', 'seller_type', 'price_cents',
            'bedrooms', 'bathrooms', 'floor_area', 'acreage', 'year_built', 'available_on', 'pets_allowed', 'brokerage_name', 'approved_at', 'expires_at'];
        $copy = array_intersect_key((array) $snapshot, array_flip($fields));
        $copy['photo_digests'] = DB::table('property_publication_photos')->where('property_listing_id', $property)
            ->orderBy('property_photo_id')->get(['property_photo_id', 'image_sha256', 'thumbnail_sha256'])->all();

        return ['target_generation' => self::propertyGeneration($snapshot), 'property_evidence' => json_encode($copy, JSON_THROW_ON_ERROR)];
    }

    public static function propertyPending(int $property): bool
    {
        return Schema::hasTable('content_reports') && DB::table('content_reports')->where('target_type', 'property')
            ->where('target_id', $property)->where('status', 'pending')->exists();
    }

    private static function propertyForReview(int $id, ?object $report): ?PropertyListing
    {
        // Never substitute current copy for historical evidence, or private
        // draft fields for public copy. Legacy pending reports may use the
        // still-locked original snapshot; historical legacy evidence is unknown.
        if (! Schema::hasTable('property_publications') || ! $report) {
            return null;
        }
        $draft = PropertyListing::whereKey($id)->first(['id', 'owner_id', 'status']);
        if (! $draft) {
            return null;
        }
        $snapshot = DB::table('property_publications')->where('property_listing_id', $id)->first();
        if (filled($report->target_generation ?? null)) {
            $copy = json_decode($report->property_evidence ?? '', true);
            if (! is_array($copy) || ! is_string($copy['title'] ?? null) || ! is_string($copy['description'] ?? null)) {
                return null;
            }
            $same = $snapshot && hash_equals(self::propertyGeneration($snapshot), $report->target_generation);
            $draft->forceFill(['title' => $copy['title'], 'description' => $copy['description'],
                'status' => $same ? $draft->status : null]);

            return $draft;
        }
        if ($report->status !== 'pending' || ! $snapshot) {
            return null;
        }

        return $draft->forceFill(['title' => $snapshot->title, 'description' => $snapshot->description]);
    }

    public static function forReview(string $type, int $id, ?object $report = null): ?Model
    {
        return match ($type) {
            'discussion' => CommunityThread::find($id),
            'reply' => CommunityReply::with('thread')->find($id),
            'event' => CommunityEvent::find($id),
            'job' => JobPosting::with('branch.business')->find($id),
            'business' => Business::find($id),
            'business-update' => BusinessUpdate::with('branch.business')->find($id),
            'profile' => User::select('id', 'name')->find($id),
            'property' => self::propertyForReview($id, $report),
            'message', 'message-photo', 'message-document' => Message::with('conversation:id,buyer_id,seller_id')->find($id),
            default => null,
        };
    }
}
