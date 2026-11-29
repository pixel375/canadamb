<x-layouts.site title="Worldwide country directory — Move to Manitoba" description="Search countries and territories for official immigration and consular resources when researching a move to Manitoba." :canonical="$canonical">
    <div class="container page-shell newcomer-shell narrow">
        <div class="page-intro"><div><a class="text-link" href="/move-to-manitoba">Move to Manitoba</a><h1>Worldwide country directory</h1><p>Search countries and territories by name or two-letter code. This is a geographic discovery tool, not a citizenship or eligibility assessment.</p></div></div>
        @include('newcomers.notice')
        @if($selected)
            <section class="panel form-stack"><h2>{{ $selected }}</h2><p>No country-specific guide has been reviewed for this selection. Use the official directories below to find current instructions. We do not infer a processing office or application requirements.</p>
                <a class="text-link" href="/move-to-manitoba/country-directory">Choose another country or territory</a>
            </section>
            @include('newcomers.sources')
        @else
            <section class="panel form-stack">
                <form method="get" action="/move-to-manitoba/country-directory" class="form-grid">
                    <label>Country or territory<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label><button class="button button-primary">Search</button>
                </form>
                <p>{{ $matches->count() }} matching countries and territories</p>
                @forelse($matches as $entry)
                    <div class="item-row" data-country-code="{{ $entry['code'] }}"><div><strong>{{ $entry['name'] }} ({{ $entry['code'] }})</strong><p class="field-note">{{ $entry['guide'] ? 'Country resource preview available' : 'Guide not yet researched' }}</p></div><a class="button button-outline" href="{{ $entry['guide'] ? '/move-to-manitoba/countries/'.$entry['guide']['slug'] : '/move-to-manitoba/country-directory?country='.$entry['code'] }}">Resources</a></div>
                @empty<p>No matching locations. <a class="text-link" href="{{ config('newcomers.sources.worldwide.url') }}" rel="noreferrer">Open the official worldwide directory</a>.</p>@endforelse
            </section>
        @endif
    </div>
</x-layouts.site>
