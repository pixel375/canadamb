<x-layouts.site :title="$heading.' — Move to Manitoba'" :canonical="$canonical">
    <div class="container page-shell newcomer-shell narrow">
        <div class="page-intro"><div><a class="text-link" href="/move-to-manitoba">Move to Manitoba</a><h1>{{ $heading }}</h1><p>{{ $summary }}</p></div></div>
        @include('newcomers.notice')
        @include('newcomers.discussion-link')
        @if($pathways)
            <section class="panel form-stack"><h2>Pathway resources</h2>
                @foreach($pathways as $slug => $pathway)
                    <div><a class="text-link" href="/move-to-manitoba/pathways/{{ $slug }}">{{ $pathway['title'] }}</a><p>{{ $pathway['summary'] }}</p></div>
                @endforeach
            </section>
        @endif
        @foreach(($journey ?? []) as $step)
            <section class="panel form-stack">
                <h2>{{ $step['title'] }}</h2>
                <p>{{ $step['summary'] }}</p>
                @foreach($step['sources'] as $source)
                    <div><a class="text-link" href="{{ $source['url'] }}" rel="noreferrer">{{ $source['title'] }}</a><p class="field-note">{{ $source['authority'] }}</p></div>
                @endforeach
            </section>
        @endforeach
        @if(!empty($localResources))
            @include('newcomers.local-resources')
        @endif
        @include('newcomers.sources')
    </div>
</x-layouts.site>
