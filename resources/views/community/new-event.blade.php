<x-layouts.site title="Submit an event">
    <div class="container page-shell narrow">
        <div class="page-intro"><div><h1>Submit an event</h1>@if($source)<p>Choose new dates. The original event stays unchanged.</p>@endif</div></div>
        <x-section-links label="Event form sections" :links="['event-info-heading' => 'Event information', 'event-schedule-heading' => 'Dates and time', 'event-description-heading' => 'Description', 'event-submit' => 'Submit']"/>
        <form method="post" action="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/events', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}" class="panel form-stack">@csrf
            <x-shared-publication-note/>
            <h2 id="event-info-heading" tabindex="-1" class="section-link-target">Event information</h2>
            <label>Title<input name="title" required maxlength="140" value="{{ old('title', $source?->title) }}"></label>
            <label>Category<select name="category" required><option value="">Choose a category</option>@foreach(\App\Support\Community::EVENTS as $id => $label)<option value="{{ $id }}" @selected(old('category', $source?->category) === $id)>{{ $label }}</option>@endforeach</select></label>
            <x-community-location :places="$places" :suggested-location="$suggestedLocation" :allow-custom="true"/>
            <label>Venue or address<input name="venue" required maxlength="180" value="{{ old('venue', $source?->venue) }}"></label>
            <label>Organizer<input name="organizer" required maxlength="150" value="{{ old('organizer', $source?->organizer) }}"></label>
            <h2 id="event-schedule-heading" tabindex="-1" class="section-link-target">Dates and time</h2>
            <x-event-schedule-fields/>
            <x-event-repeat-fields/>
            <h2 id="event-description-heading" tabindex="-1" class="section-link-target">Description and link</h2>
            <label>Event or tickets link (optional, HTTPS)<input type="url" name="event_url" pattern="[Hh][Tt][Tt][Pp][Ss]://.+" title="Use an HTTPS address" maxlength="1024" value="{{ old('event_url', $source?->event_url) }}"></label>
            <label>Description<textarea data-character-count name="body" required minlength="10" maxlength="5000" rows="7">{{ old('body', $source?->body) }}</textarea><small class="field-note" data-character-feedback></small></label>
            <x-posting-terms/>
            <div id="event-submit" tabindex="-1" data-section-link-target><button class="button button-primary">Submit event</button></div>
        </form>
    </div>
</x-layouts.site>
