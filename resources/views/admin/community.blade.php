<x-layouts.admin title="Community moderation">
    <div class="page-intro"><div><h1>Community moderation</h1></div></div>
    <x-admin-moderation-navigation/>
    @if($localScope !== null)<p class="notice">Local moderation is limited to {{ $places->first()?->name ?? 'your assigned community' }}. Your own submissions are excluded.</p>@endif
    <x-admin-queue-filters path="/admin/community" :filters="$filters" :counts="$counts" :statuses="['pending','approved','cancelled','rejected','withdrawn','removed']" :status-labels="['withdrawn' => 'Deleted', 'removed' => 'Deleted comments']" :places="$places" search-label="Search discussion, reply or event" reference-label="Content reference" :reference-types="['threads' => 'Discussions', 'replies' => 'Replies', 'events' => 'Events']" :locked-filters="$localScope !== null ? ['location'] : []"/>
    @php($reportLinks = $localScope === null && \App\Support\ContentReports::enabled())
    @if(empty($filters['kind']) || $filters['kind'] === 'threads')
    <section class="panel" id="threads" tabindex="-1" data-section-link-target><h2>Discussions</h2>
        @forelse($threads as $item)
            <article class="admin-review-card form-stack">
                <div><h3>@if($live = \App\Support\ContentReports::livePath('discussion', $item))<a class="text-link" href="{{ $live }}">{{ $item->title }}</a>@else{{ $item->title }}@endif</h3><p class="field-note">Discussion #{{ $item->id }}</p><p>{{ $item->author?->name ?? 'Former member' }} · {{ $item->location?->name ?? 'Manitoba' }} · {{ in_array($item->status, ['withdrawn', 'removed'], true) ? 'Deleted' : ucfirst($item->status) }} · Submitted {{ $item->created_at->diffForHumans() }}</p></div>
                <p class="prose-text">{{ $item->body }}</p>
                @if(in_array($item->status, ['pending', 'approved'], true))
                    <x-discussion-photo-thumbnails :photos="$item->photos" :base="'/admin/community/threads/'.$item->id.'/photos'" :viewer="false"/>
                @endif
                @if($reportLinks)<a class="text-link" href="/admin/content-reports?type=discussion&amp;target_reference={{ $item->id }}">Related reports</a>@endif
                @if(in_array($item->status, ['pending', 'approved'], true))<x-community-moderation-form :path="'/admin/community/threads/'.$item->id" :approved="$item->status === 'approved'" :thread-controls="true" :pinned="$item->pinned" :locked="$item->locked" :version="$item->contentVersion()" :return-filters="$filters + $pages"/>@else<p class="field-note">Historical record</p>@endif
            </article>
        @empty<p>No discussions to moderate.</p>@endforelse
        {{ $threads->links() }}
    </section>
    @endif
    @if(empty($filters['kind']) || $filters['kind'] === 'replies')
    <section class="panel" id="replies" tabindex="-1" data-section-link-target><h2>Replies</h2>
        @forelse($replies as $item)
            <article class="admin-review-card form-stack"><h3>@if($live = \App\Support\ContentReports::livePath('reply', $item))<a class="text-link" href="{{ $live }}">{{ $item->thread->title }}</a>@else{{ $item->thread->title }}@endif</h3><p class="field-note">Reply #{{ $item->id }}</p><p>{{ $item->author?->name ?? 'Former member' }}</p><p class="prose-text">{{ $item->body }}</p>
                <p>{{ in_array($item->status, ['withdrawn', 'removed'], true) ? 'Deleted' : ucfirst($item->status) }} · Submitted {{ $item->created_at->diffForHumans() }}</p>@if($reportLinks)<a class="text-link" href="/admin/content-reports?type=reply&amp;target_reference={{ $item->id }}">Related reports</a>@endif @if(in_array($item->status, ['pending', 'approved'], true))<x-community-moderation-form :path="'/admin/community/replies/'.$item->id" :approved="$item->status === 'approved'" :version="$item->contentVersion()" :return-filters="$filters + $pages"/>@else<p class="field-note">Historical record</p>@endif
            </article>
        @empty<p>No replies awaiting review.</p>@endforelse
        {{ $replies->links() }}
    </section>
    @endif
    @if(empty($filters['kind']) || $filters['kind'] === 'events')
    <section class="panel" id="events" tabindex="-1" data-section-link-target><h2>Events</h2>
        @forelse($events as $item)
            <article class="admin-review-card form-stack"><h3>@if($live = \App\Support\ContentReports::livePath('event', $item))<a class="text-link" href="{{ $live }}">{{ $item->title }}</a>@else{{ $item->title }}@endif</h3><p class="field-note">Event #{{ $item->id }}</p><p>{{ $item->location->name }} · {{ $item->venue }} · {{ $item->organizer }} · {{ $item->startLabel('M j, Y · g:i a T') }}</p>
                <p class="prose-text">{{ $item->body }}</p>
                @if($item->endLabel())<p>Ends {{ $item->endLabel('M j, Y · g:i a T') }}</p>@endif
                @if($item->event_url)<a class="text-link" rel="noreferrer" href="{{ $item->event_url }}">{{ $item->event_url }}</a>@endif
                <p>{{ in_array($item->status, ['withdrawn', 'removed'], true) ? 'Deleted' : ucfirst($item->status) }} · Submitted {{ $item->created_at->diffForHumans() }}</p>
                @if($reportLinks)<a class="text-link" href="/admin/content-reports?type=event&amp;target_reference={{ $item->id }}">Related reports</a>@endif
                @if($item->cancellation_note && $localScope === null)<p>Private cancellation note · {{ $item->cancellation_note }}</p>@endif
                @if(in_array($item->status, ['pending', 'approved', 'cancelled'], true))<x-community-moderation-form :path="'/admin/community/events/'.$item->id" :approved="$item->status !== 'pending'" :version="$item->contentVersion()" :return-filters="$filters + $pages"/>@else<p class="field-note">Historical record</p>@endif
            </article>
        @empty<p>No events awaiting review.</p>@endforelse
        {{ $events->links() }}
    </section>
    @endif
</x-layouts.admin>
