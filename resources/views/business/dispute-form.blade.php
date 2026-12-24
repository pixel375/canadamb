<x-layouts.site title="Report business ownership">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$item->slug) }}">Back to business</a><h1>Report incorrect ownership</h1><p>{{ $item->name }}</p></div></div>
        <form class="panel form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$item->slug.'/dispute') }}">@csrf
            <p>A moderator may contact you about this report.</p>
            <label>Explain the ownership concern<textarea name="explanation" minlength="10" maxlength="2000" rows="6" required>{{ old('explanation') }}</textarea></label>
            <p class="field-note"></p>
            <button class="button button-primary">Submit report</button>
        </form>
    </div>
</x-layouts.site>
