<x-layouts.admin title="Community moderation">
    <div class="page-intro"><div><h1>Community moderation</h1><p>Review discussions, replies, and event submissions. Rejected and withdrawn items are read-only history; pending items appear first.</p></div></div>
    @if($localScope !== null)<p class="notice">Local moderation is limited to {{ $places->first()?->name ?? 'your assigned community' }}. Your own submissions are excluded.</p>@endif
    <x-admin-queue-filters path="/admin/community" :filters="$filters" :counts="$counts" :statuses="['pending','approved','cancelled','rejected','withdrawn']" :places="$places" search-label="Search discussion, reply or event"/>
    <nav class="section-links admin-jump-links" aria-label="Community review sections"><a class="button button-outline" href="#threads">Discussions ({{ $threads->total() }})</a><a class="button button-outline" href="#replies">Replies ({{ $replies->total() }})</a><a class="button button-outline" href="#events">Events ({{ $events->total() }})</a></nav>
    <section class="panel" id="threads" tabindex="-1" data-section-link-target><h2>Discussions</h2>
        @forelse($threads as $item)
            <article class="admin-review-card form-stack">
                <div><h3>{{ $item->title }}</h3><p>{{ $item->author?->name ?? 'Former member' }} · {{ $item->location?->name ?? 'Manitoba' }} · {{ ucfirst($item->status) }}</p></div>
                <p class="prose-text">{{ $item->body }}</p>
                @if(in_array($item->status, ['pending', 'approved'], true))<x-community-moderation-form :path="'/admin/community/threads/'.$item->id" :approved="$item->status === 'approved'" :thread-controls="true" :pinned="$item->pinned" :locked="$item->locked" :version="$item->contentVersion()" :return-filters="$filters + $pages"/>@else<p class="field-note">Historical record · no moderation actions available.</p>@endif
            </article>
        @empty<p>No discussions to moderate.</p>@endforelse
        {{ $threads->links() }}
    </section>
    <section class="panel" id="replies" tabindex="-1" data-section-link-target><h2>Replies</h2>
        @forelse($replies as $item)
            <article class="admin-review-card form-stack"><h3>{{ $item->thread->title }}</h3><p>{{ $item->author?->name ?? 'Former member' }}</p><p class="prose-text">{{ $item->body }}</p>
                <p>{{ ucfirst($item->status) }}</p>@if(in_array($item->status, ['pending', 'approved'], true))<x-community-moderation-form :path="'/admin/community/replies/'.$item->id" :approved="$item->status === 'approved'" :version="$item->contentVersion()" :return-filters="$filters + $pages"/>@else<p class="field-note">Historical record · no moderation actions available.</p>@endif
            </article>
        @empty<p>No replies awaiting review.</p>@endforelse
        {{ $replies->links() }}
    </section>
    <section class="panel" id="events" tabindex="-1" data-section-link-target><h2>Events</h2>
        @forelse($events as $item)
            <article class="admin-review-card form-stack"><h3>{{ $item->title }}</h3><p>{{ $item->location->name }} · {{ $item->venue }} · {{ $item->organizer }} · {{ $item->startLabel('M j, Y · g:i a T') }}</p>
                <p class="prose-text">{{ $item->body }}</p>
                @if($item->endLabel())<p>Ends {{ $item->endLabel('M j, Y · g:i a T') }}</p>@endif
                @if($item->event_url)<a class="text-link" rel="noreferrer" href="{{ $item->event_url }}">{{ $item->event_url }}</a>@endif
                <p>{{ ucfirst($item->status) }}</p>
                @if($item->cancellation_note && $localScope === null)<p>Private cancellation note · {{ $item->cancellation_note }}</p>@endif
                @if(in_array($item->status, ['pending', 'approved', 'cancelled'], true))<x-community-moderation-form :path="'/admin/community/events/'.$item->id" :approved="$item->status !== 'pending'" :version="$item->contentVersion()" :return-filters="$filters + $pages"/>@else<p class="field-note">Historical record · no moderation actions available.</p>@endif
            </article>
        @empty<p>No events awaiting review.</p>@endforelse
        {{ $events->links() }}
    </section>
</x-layouts.admin>
