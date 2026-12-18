<x-layouts.site title="Edit event">
    <div class="container page-shell narrow">
        <div class="page-intro"><div><a class="text-link" href="{{ $returnUrl }}">My events</a><h1>Edit event</h1><p>Correct an upcoming occurrence in {{ $item->location->name }}. Changes return the event to moderation; unchanged submissions retain their status.</p></div></div>
        @if($occurrence)<p class="notice">Editing occurrence {{ $occurrence->position }} of {{ $occurrence->original_count }} · {{ $item->startLabel('M j, Y · g:i a') }}. Only this occurrence changes; other series dates stay unchanged.</p>@endif
        @if($linkedThread)<p class="notice">Title and description changes also update the linked discussion and return it to independent moderation. Existing replies and followers are kept. Date, venue and other event-only changes do not reset discussion approval.</p>@endif
        <x-section-links label="Event form sections" :links="['event-info-heading' => 'Event information', 'event-schedule-heading' => 'Dates and time', 'event-description-heading' => 'Description', 'event-submit' => 'Submit']"/>
        <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/events/'.$item->id) }}" class="panel form-stack">@csrf @method('PUT')
            @if($series)<input type="hidden" name="series" value="{{ $series }}">@endif
            @foreach($returnFilters as $key => $value)
                @if(filled($value))<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endif
            @endforeach
            <input type="hidden" name="version" value="{{ old('version', $item->contentVersion()) }}">
            @if($linkedThread)<input type="hidden" name="thread_version" value="{{ old('thread_version', $linkedThread->contentVersion()) }}">@endif
            @if((old('version') && old('version') !== $item->contentVersion()) || ($linkedThread && old('thread_version') && old('thread_version') !== $linkedThread->contentVersion()))
                <p class="notice notice-error" role="alert">This event or its linked discussion changed. <a href="{{ \App\Support\LocationScope::detailUrl('/account/events/'.$item->id.'/edit', array_filter(['series' => $series, 'return_filters' => $returnFilters])) }}">Reload the editor</a> before saving.</p>
            @endif
            <h2 id="event-info-heading" tabindex="-1" class="section-link-target">Event information</h2>
            <label>Title<input name="title" required maxlength="140" value="{{ old('title', $item->title) }}"></label>
            <label>Category<select name="category" required>@foreach(\App\Support\Community::EVENTS as $id => $label)<option value="{{ $id }}" @selected(old('category', $item->category) === $id)>{{ $label }}</option>@endforeach</select></label>
            <label>Venue<input name="venue" required maxlength="180" value="{{ old('venue', $item->venue) }}"></label>
            <label>Organizer<input name="organizer" required maxlength="150" value="{{ old('organizer', $item->organizer) }}"></label>
            <h2 id="event-schedule-heading" tabindex="-1" class="section-link-target">Dates and time</h2>
            <x-event-schedule-fields :item="$item"/>
            <h2 id="event-description-heading" tabindex="-1" class="section-link-target">Description and link</h2>
            <label>Event or tickets link (optional, HTTPS)<input type="url" name="event_url" pattern="[Hh][Tt][Tt][Pp][Ss]://.+" title="Use an HTTPS address" maxlength="1024" value="{{ old('event_url', $item->event_url) }}"></label>
            <label>Description<textarea data-character-count name="body" required minlength="10" maxlength="5000" rows="7">{{ old('body', $item->body) }}</textarea><small class="field-note" data-character-feedback></small></label>
            <x-posting-terms/>
            <div class="inline-actions" id="event-submit" tabindex="-1" data-section-link-target><button class="button button-primary">Save event</button><a class="button button-outline" href="{{ $returnUrl }}">Cancel</a></div>
        </form>
    </div>
</x-layouts.site>
