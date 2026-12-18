<?php
    $composerSite = request()->attributes->get('site');
    $newcomerComposer = config('network.prelaunch') && $postType === 'discussion' && $suggestedCategory === \App\Support\Community::NEWCOMER_CATEGORY;
    $browsePlace = \App\Support\LocationScope::currentBrowsing($composerSite);
    $locationParams = $composerSite->isNetwork() && $browsePlace ? ['location' => $browsePlace->slug] : \App\Support\LocationScope::preserveAll([]);
?>
<x-layouts.site :title="$postType === 'event' ? 'Submit an event' : 'Start a discussion'">
    <div class="container page-shell narrow">
        @if($newcomerComposer)
            <a class="text-link mb-4" href="/move-to-manitoba/discussions"><x-icon name="arrow-left" size="16"/> Back to newcomer discussions</a>
        @else
            <a class="text-link mb-4" href="/community{{ $locationParams ? '?'.http_build_query($locationParams) : '' }}"><x-icon name="arrow" size="16"/> Back to Discussions</a>
        @endif
        <div class="page-intro">
            <div>
                <h1>{{ $postType === 'event' ? 'Submit an event' : 'Start a discussion' }}</h1>
                <p>{{ $postType === 'event' ? 'Share what’s happening nearby.' : 'Ask a question or share something with your neighbours.' }}</p>
            </div>
        </div>
        <nav class="discussion-composer-switch" aria-label="Choose post type">
            <a href="/community/new{{ $locationParams ? '?'.http_build_query($locationParams) : '' }}" @if($postType === 'discussion') aria-current="page" @endif><x-icon name="discussions" size="19"/> Discussion</a>
            @if($eventsEnabled)<a href="/community/new?{{ http_build_query(['type' => 'event'] + $locationParams) }}" @if($postType === 'event') aria-current="page" @endif><x-icon name="calendar" size="19"/> Event</a>@endif
        </nav>
        @if($postType === 'event')
            @if($source)<p class="notice">Choose new dates. Your original event stays unchanged.</p>@endif
            <x-section-links label="Event form sections" :links="['event-info-heading' => 'Event information', 'event-schedule-heading' => 'Dates and time', 'event-description-heading' => 'Description', 'event-submit' => 'Submit']"/>
            <form method="post" action="{{ \App\Support\LocationScope::browseUrl($composerSite, '/events', $browsePlace) }}" class="panel form-stack">
                @csrf
                <x-shared-publication-note/>
                <h2 id="event-info-heading" tabindex="-1" class="section-link-target">Event information</h2>
                <label>Event title<input name="title" required maxlength="140" value="{{ old('title', $source?->title) }}"></label>
                <label>Event category<select name="category" required><option value="">Choose a category</option>@foreach(\App\Support\Community::EVENTS as $key => $label)<option value="{{ $key }}" @selected(old('category', $source?->category) === $key)>{{ $label }}</option>@endforeach</select></label>
                <x-community-location :places="$places" :suggested-location="$suggestedLocation" :allow-custom="true"/>
                <div class="form-grid">
                    <label>Venue or address<input name="venue" required maxlength="180" value="{{ old('venue', $source?->venue) }}"></label>
                    <label>Organizer<input name="organizer" required maxlength="150" value="{{ old('organizer', $source?->organizer) }}"></label>
                </div>
                <h2 id="event-schedule-heading" tabindex="-1" class="section-link-target">Dates and time</h2>
                <x-event-schedule-fields/>
                <x-event-repeat-fields/>
                <h2 id="event-description-heading" tabindex="-1" class="section-link-target">Description and link</h2>
                <label>Event or tickets link (optional, HTTPS)<input type="url" name="event_url" pattern="[Hh][Tt][Tt][Pp][Ss]://.+" title="Use an HTTPS address" maxlength="1024" value="{{ old('event_url', $source?->event_url) }}"></label>
                <label>Event details<textarea data-character-count name="body" required minlength="10" maxlength="5000" rows="7">{{ old('body', $source?->body) }}</textarea><small class="field-note" data-character-feedback></small></label>
                <x-posting-terms/>
            <div class="discussion-form-footer" id="event-submit" tabindex="-1" data-section-link-target>@if(\App\Support\EventDiscussions::enabled())<p>Events and their discussions may be reviewed separately.</p>@endif<button class="button button-primary" type="submit">Submit event</button></div>
            </form>
        @else
            <x-section-links label="Discussion form sections" :links="['discussion-info-heading' => 'Discussion information', 'discussion-body-heading' => 'Your post', 'discussion-submit' => 'Submit']"/>
            <form method="post" action="{{ \App\Support\LocationScope::browseUrl($composerSite, '/community', $browsePlace) }}" class="panel form-stack">
                @csrf
                <x-shared-publication-note/>
                @if($newcomerComposer)
                    @include('newcomers.discussion-safety')
                    @if($composerSite->isNetwork())<p class="field-note">Choose Province-wide discussion if you have not decided where in Manitoba to live.</p>@endif
                @endif
                <h2 id="discussion-info-heading" tabindex="-1" class="section-link-target">Discussion information</h2>
                <label>Discussion title<input name="title" required maxlength="140" value="{{ old('title') }}"></label>
                <label>Category<select name="category" required><option value="">Choose a category</option>@foreach(\App\Support\Community::FORUMS as $key => $label)<option value="{{ $key }}" @selected(old('category', $suggestedCategory) === $key)>{{ $label }}</option>@endforeach</select></label>
                <x-community-location :places="$places" :suggested-location="$suggestedLocation" :allow-custom="true" :allow-network="true"/>
                <h2 id="discussion-body-heading" tabindex="-1" class="section-link-target">Write your post</h2>
                <label>Your post<textarea data-character-count name="body" required minlength="10" maxlength="5000" rows="7">{{ old('body') }}</textarea><small class="field-note" data-character-feedback></small></label>
                <x-posting-terms/>
            <div class="discussion-form-footer" id="discussion-submit" tabindex="-1" data-section-link-target><button class="button button-primary" type="submit">Submit</button></div>
            </form>
        @endif
    </div>
</x-layouts.site>
