<x-layouts.site :title="'Media — '.$item->name">
    <div class="container page-shell form-stack">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id) }}">Business dashboard</a><h1>Logo, cover and photos</h1></div></div>
        <x-section-links label="Business media sections" :links="array_filter(['media-upload' => 'Submit image', 'media-history' => 'Submitted images'])"/>
        <form class="panel form-stack" method="post" enctype="multipart/form-data" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/media') }}">@csrf
            <h2 id="media-upload" tabindex="-1" data-section-link-target>Submit a business image</h2>
            <label>Image type<select name="kind" required><option value="logo" @selected(old('kind') === 'logo')>Logo</option><option value="cover" @selected(old('kind') === 'cover')>Cover photo</option><option value="gallery" @selected(old('kind') === 'gallery')>Gallery photo</option></select></label>
            <label>Photo<input type="file" name="photo" required accept="image/jpeg,image/png,image/webp"></label>
            <label class="checkbox-line"><input type="checkbox" name="rights" required value="1"> I have permission to publish this image and it contains no private information.</label>
            <p class="field-note">JPEG, PNG or WebP up to 8 MB. Photos remain private until reviewed. Withdrawn photos remain in private retention.</p>
            <button class="button button-primary">Submit image</button>
        </form>
        <h2 id="media-history" tabindex="-1" data-section-link-target>Submitted images ({{ $items->total() }})</h2>
        <x-saved-search-disclosure :filters="$filters">
            <form method="get" action="/account/businesses/{{ $item->id }}/media#media-history" class="panel form-stack">
                @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <div class="form-grid"><label>Status<select name="status"><option value="">All statuses</option>@foreach(['pending','approved','rejected','withdrawn'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></label>
                    <label>Image type<select name="kind"><option value="">All types</option>@foreach(['logo','cover','gallery'] as $kind)<option value="{{ $kind }}" @selected(($filters['kind'] ?? '') === $kind)>{{ ucfirst($kind) }}</option>@endforeach</select></label>
                    <label>Reference<input type="number" name="reference" min="1" value="{{ $filters['reference'] ?? '' }}"></label></div>
                <div class="inline-actions"><button class="button button-primary">Filter images</button><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/media', [], '#media-history') }}">Reset filters</a></div>
            </form>
        </x-saved-search-disclosure>
        <div class="place-grid">@forelse($items as $row)<article class="panel form-stack"><h2>{{ ucfirst($row->kind) }}</h2><p class="field-note">Reference #{{ $row->id }}</p><span class="member-listing-status" data-status="{{ $row->status }}">{{ ucfirst($row->status) }}</span>
            <a href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/media/'.$row->id, ['size' => 'full']) }}"><img class="business-media-preview" src="/account/businesses/{{ $item->id }}/media/{{ $row->id }}" alt="{{ $row->kind }}"></a>
            @if($row->review_note)<p>{{ $row->review_note }}</p>@endif
            @if(in_array($row->status, ['pending', 'approved'], true))<form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/media/'.$row->id.'/withdraw') }}">@csrf<x-return-filter-fields :filters="$filters"/><input type="hidden" name="version" value="{{ \App\Support\BusinessMedia::version($row) }}"><button class="button button-outline">Withdraw image</button></form>@endif
        </article>@empty<p>{{ array_filter($filters) ? 'No images match these filters.' : 'No images submitted.' }}</p>@endforelse</div>{{ $items->links() }}
    </div>
</x-layouts.site>
