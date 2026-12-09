<x-layouts.site title="Message property advertiser">
    <div class="container page-shell narrow">
        <div class="page-intro">
            <div>
                <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/real-estate/'.$item->id) }}">Back to property listing</a>
                <h1>Message advertiser</h1>
                <p>About {{ $item->title }}</p>
            </div>
        </div>
        <form class="panel form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/real-estate/'.$item->id.'/message') }}">
            @csrf
            <input type="hidden" name="submission" value="{{ $submission }}">
            <p>This is a private CanadaMB message. Don't send deposits, passwords or identity documents in chat.</p>
            <label><span id="property-message-label">Message</span><textarea name="body" aria-labelledby="property-message-label" required maxlength="2000" rows="5" data-character-count>{{ old('body') }}</textarea><small class="field-note" data-character-feedback></small></label>
            <button class="button button-primary">Send message</button>
        </form>
    </div>
</x-layouts.site>
