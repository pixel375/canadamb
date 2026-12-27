<x-layouts.site title="Edit my reply">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><a class="text-link" href="{{ $returnPath }}">{{ ($origin['from'] ?? null) === 'discussion' ? 'Back to discussion' : 'My replies' }}</a><h1>Edit my reply</h1><p>{{ $item->thread->title }}</p></div></div>
        <form class="panel form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/replies/'.$item->id) }}">@csrf @method('PUT')
            @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
            @if(($origin['from'] ?? null) === 'discussion')<input type="hidden" name="from" value="discussion"><input type="hidden" name="page" value="{{ $origin['page'] ?? 1 }}">@endif
            <input type="hidden" name="version" value="{{ old('version', $item->contentVersion()) }}">
            @if($needsReview)<p class="field-note">{{ $item->status === 'approved' ? 'Changes need approval before they appear.' : 'This reply needs approval before it appears.' }}</p>@endif
            <label>Reply<textarea name="body" minlength="5" maxlength="3000" rows="6" required data-character-count>{{ old('body', $item->body) }}</textarea><small class="field-note" data-character-feedback></small></label>
            @if(old('version') && old('version') !== $item->contentVersion())
                <p role="alert">This reply changed while the form was open. <a href="{{ \App\Support\LocationScope::detailUrl('/account/replies/'.$item->id.'/edit', $origin) }}">Reload editor</a> before saving.</p>
            @endif
            <x-posting-terms/>
            <div class="inline-actions"><button class="button button-primary">Save reply</button><a class="button button-outline" href="{{ $returnPath }}">Cancel</a></div>
        </form>
        <section class="panel form-stack mt-4" aria-label="Remove your reply"><h2>Remove reply</h2>
        <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/replies/'.$item->id.'/withdraw') }}" data-confirm-action="{{ $item->status === 'approved' ? 'Remove the text of this published comment?' : 'Withdraw this reply?' }}">@csrf
            <input type="hidden" name="version" value="{{ $item->contentVersion() }}">
            @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
            @if(($origin['from'] ?? null) === 'discussion')<input type="hidden" name="from" value="discussion"><input type="hidden" name="page" value="{{ $origin['page'] ?? 1 }}">@endif
            <button class="button button-outline">{{ $item->status === 'approved' ? 'Delete comment' : 'Withdraw reply' }}</button>
        </form>
        </section>
    </div>
</x-layouts.site>
