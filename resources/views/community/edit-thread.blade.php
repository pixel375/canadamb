<x-layouts.site title="Edit discussion">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><a class="text-link" href="{{ $returnPath }}">Back to discussion</a><h1>Edit discussion</h1><p>{{ $item->location?->name ?? 'Manitoba' }} · {{ ucfirst($item->status) }}</p></div></div>
        <p class="notice">Changed discussions return to moderation. Published replies will be hidden while the discussion is under review and restored if it is approved again. Location cannot be changed.</p>
        <x-section-links label="Discussion form sections" :links="['discussion-info-heading' => 'Discussion information', 'discussion-body-heading' => 'Your post', 'discussion-submit' => 'Save']"/>
        <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/discussions/'.$item->id) }}" class="panel form-stack">@csrf @method('PUT')
            @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
            <input type="hidden" name="version" value="{{ old('version', $item->contentVersion()) }}">
            <h2 id="discussion-info-heading" tabindex="-1" class="section-link-target">Discussion information</h2>
            <label>Discussion title<input name="title" required maxlength="140" value="{{ old('title', $item->title) }}"></label>
            <label>Category<select name="category" required>@foreach(\App\Support\Community::FORUMS as $key => $label)<option value="{{ $key }}" @selected(old('category', $item->category) === $key)>{{ $label }}</option>@endforeach</select></label>
            <h2 id="discussion-body-heading" tabindex="-1" class="section-link-target">Write your post</h2>
            <label>Your post<textarea name="body" data-character-count required minlength="10" maxlength="5000" rows="8">{{ old('body', $item->body) }}</textarea><small class="field-note" data-character-feedback></small></label>
            @if(old('version') && old('version') !== $item->contentVersion())
                <p role="alert">This discussion changed while the form was open. <a href="{{ \App\Support\LocationScope::detailUrl('/account/discussions/'.$item->id.'/edit', $returnFilters ? ['return_filters' => $returnFilters] : []) }}">Reload editor</a> before saving.</p>
            @endif
            <x-posting-terms/>
            <div class="inline-actions" id="discussion-submit" tabindex="-1" data-section-link-target><button class="button button-primary">Save for review</button><a class="button button-outline" href="{{ $returnPath }}">Cancel</a></div>
        </form>
    </div>
</x-layouts.site>
