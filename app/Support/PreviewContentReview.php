<?php

namespace App\Support;

use App\Models\CommunityReply;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

final class PreviewContentReview
{
    public const TYPES = ['marketplace' => 'Marketplace', 'businesses' => 'Businesses', 'business-updates' => 'Business updates',
        'discussions' => 'Discussions', 'replies' => 'Discussion replies', 'events' => 'Events', 'jobs' => 'Jobs',
        'news' => 'News', 'property' => 'Real estate'];

    public const HOSTS = ['canadamb.ca', 'brandonmb.ca'];

    // Review the public surface, not private drafts or raw member records.
    // Past/cancelled events and public replies remain directly accessible.
    public function records(Site $site, string $type, array $filters): ?LengthAwarePaginator
    {
        $marketplace = app(Marketplace::class);
        $directory = app(BusinessDirectory::class);
        $community = app(Community::class);
        $jobs = app(JobBoard::class);
        $news = app(News::class);
        $location = $site->location_id;
        $query = match ($type) {
            'marketplace' => $marketplace->enabled($site) ? $marketplace->visible($site) : null,
            'businesses' => $directory->enabled($site) ? $directory->visible($site) : null,
            'business-updates' => $directory->enabled($site) ? $directory->updates($location) : null,
            'discussions' => $community->enabled($site, 'community') ? $community->threads($location) : null,
            'replies' => $community->enabled($site, 'community') ? CommunityReply::where('status', 'approved')
                ->whereHas('thread', fn ($thread) => $thread->where('status', 'approved')
                    ->when($location, fn ($local, $id) => $local->where('location_id', $id))) : null,
            'events' => $community->enabled($site, 'events') ? $community->events($location)->whereIn('status', ['approved', 'cancelled']) : null,
            'jobs' => $jobs->enabled($site) ? $jobs->visible($location) : null,
            'news' => $news->enabled($site) ? $news->visible($location) : null,
            'property' => PublicProperties::enabled($site) ? PublicProperties::visible($site) : null,
            default => null,
        };
        if (! $query instanceof Builder) {
            return null;
        }

        $label = match ($type) {
            'businesses' => 'name',
            'replies' => 'body',
            default => 'title',
        };
        $key = $query->getModel()->getQualifiedKeyName();
        $columns = [$key, $label.' as label'];
        if ($type === 'businesses') {
            $columns[] = 'slug';
        } elseif ($type === 'replies') {
            $columns[] = 'thread_id';
        }
        $items = $query->withoutEagerLoads()->select($columns)
            ->when(filled($filters['q'] ?? null), fn ($search) => KeywordSearch::apply($search, $filters['q'], [$label]))
            ->when($filters['reference'] ?? null, fn ($search, $id) => $search->whereKey($id))
            ->reorder()->orderByDesc($key)->paginate(25)->appends($filters);
        $items->getCollection()->transform(function ($record) use ($site, $type) {
            return [
                'id' => $record->id,
                'label' => Str::limit($record->label, 160),
                'public_url' => NetworkUrl::to($site, match ($type) {
                    'marketplace' => '/marketplace/'.$record->id,
                    'businesses' => '/businesses/'.rawurlencode($record->slug),
                    'business-updates' => '/business-updates?'.http_build_query(['q' => Str::limit($record->label, 100, '')], '', '&', PHP_QUERY_RFC3986),
                    'discussions' => '/community/'.$record->id,
                    'replies' => '/community/'.$record->thread_id.'/replies/'.$record->id,
                    'events' => '/events/'.$record->id,
                    'jobs' => '/jobs/'.$record->id,
                    'news' => '/news/'.$record->id,
                    'property' => '/real-estate/'.$record->id,
                }),
                'review_url' => match ($type) {
                    'marketplace' => '/admin/moderation?status=active&listing_reference='.$record->id.'#listing-review-results',
                    'businesses' => '/admin/business-review?history=completed&kind=profiles&reference='.$record->id.'#profiles',
                    'business-updates' => '/admin/business-review?history=completed&kind=updates&reference='.$record->id.'#updates',
                    'discussions' => '/admin/community?kind=threads&reference='.$record->id.'#threads',
                    'replies' => '/admin/community?kind=replies&reference='.$record->id.'#replies',
                    'events' => '/admin/community?kind=events&reference='.$record->id.'#events',
                    'jobs' => '/admin/jobs?status=approved&reference='.$record->id,
                    'news' => '/admin/news?status=published&reference='.$record->id.'#editorial-queue',
                    'property' => '/admin/properties?status=published&reference='.$record->id,
                },
            ];
        });

        return $items;
    }
}
