<x-layouts.site title="Move to Manitoba" description="Official immigration and newcomer resource directory for Manitoba." :canonical="$canonical">
    <div class="container page-shell newcomer-shell">
        <div class="page-intro"><div><p class="section-label">Newcomer resources</p><h1>Move to Manitoba</h1><p>Start exploring your journey to Manitoba, Canada.</p></div></div>
        @include('newcomers.notice')
        @include('newcomers.discussion-link')
        <section class="panel form-stack" aria-labelledby="country-title">
            <h2 id="country-title">Where are you moving from?</h2>
            <p>Choose your country of residence or application location. Citizenship and residence can have different requirements.</p>
            <form method="get" action="/move-to-manitoba" class="form-grid" role="search">
                <label>Search country resources<input type="search" name="q" maxlength="100" value="{{ $term }}" placeholder="Country name or code"></label>
                <div class="inline-actions"><button class="button button-primary">Search countries</button><a class="text-link" href="/move-to-manitoba">Reset</a></div>
            </form>
            <div class="form-grid">
                @forelse($countries as $slug => $country)
                    <a class="button button-outline" href="/move-to-manitoba/countries/{{ $slug }}">{{ $country['name'] }}</a>
                @empty
                    <p>No matching pilot country. Use the worldwide official directories below.</p>
                @endforelse
            </div>
            <p><a class="button button-outline" href="/move-to-manitoba/country-directory">Search all countries and territories</a></p>
            <p>Other countries: <a class="text-link" href="/move-to-manitoba/contacts">Find official immigration and consular directories</a> or <a class="text-link" href="{{ config('newcomers.sources.worldwide.url') }}" rel="noreferrer">browse the official worldwide country and territory directory</a>. More country resource previews will be added as research is completed.</p>
        </section>
        <section class="panel form-stack" aria-labelledby="pathway-title">
            <h2 id="pathway-title">Explore immigration pathways</h2>
            @foreach($pathways as $slug => $pathway)
                <div><a class="text-link" href="/move-to-manitoba/pathways/{{ $slug }}">{{ $pathway['title'] }}</a><p>{{ $pathway['summary'] }}</p></div>
            @endforeach
            <a class="button button-outline" href="/move-to-manitoba/pathways">All pathway resources</a>
        </section>
        <section class="panel form-stack" aria-labelledby="journey-title">
            <h2 id="journey-title">Plan your journey</h2>
            <div class="form-grid">
                @foreach($sections as $slug => $section)
                    <a class="button button-outline" href="/move-to-manitoba/{{ $slug }}">{{ $section['title'] }}</a>
                @endforeach
            </div>
        </section>
        @include('newcomers.local-resources')
    </div>
</x-layouts.site>
