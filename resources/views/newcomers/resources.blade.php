<x-layouts.site :title="$heading.' — Move to Manitoba'" :canonical="$canonical">
    <div class="container page-shell narrow">
        <div class="page-intro"><div><a class="text-link" href="/move-to-manitoba">Move to Manitoba</a><h1>{{ $heading }}</h1><p>{{ $summary }}</p></div></div>
        @include('newcomers.notice')
        @if($pathways)
            <section class="panel form-stack"><h2>Pathway resources</h2>
                @foreach($pathways as $slug => $pathway)
                    <div><a class="text-link" href="/move-to-manitoba/pathways/{{ $slug }}">{{ $pathway['title'] }}</a><p>{{ $pathway['summary'] }}</p></div>
                @endforeach
            </section>
        @endif
        @include('newcomers.sources')
    </div>
</x-layouts.site>
