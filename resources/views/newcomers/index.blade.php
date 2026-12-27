<x-layouts.site :title="$page['title']" :description="$page['intro']" :canonical="$canonical">
    <div class="container page-shell narrow newcomer-shell">
        <header class="page-intro">
            <div>
                <h1>{{ $page['title'] }}</h1>
                <p class="whitespace-pre-line">{{ $page['intro'] }}</p>
            </div>
        </header>

        <nav class="discussion-category-nav" aria-label="Move to Manitoba guide">
            @foreach($pages as $key => $guidePage)
                <a class="discussion-filter-chip" href="{{ $guidePage['path'] }}" @if($key === $section) aria-current="page" @endif>{{ $guidePage['nav'] }}</a>
            @endforeach
        </nav>

        @isset($page['photo'])
            <figure class="mb-5">
                <img class="aspect-[3/1] w-full rounded-xl object-cover" src="/images/{{ $page['photo']['file'] }}" alt="{{ $page['photo']['alt'] }}">
                <figcaption class="field-note mt-2">{{ $page['photo']['credit'] }} · <a href="/photo-credits">Photo credits</a></figcaption>
            </figure>
        @endisset

        @foreach($page['sections'] as $topic)
            <section class="panel">
                <h2>{{ $topic['heading'] }}</h2>
                <p class="whitespace-pre-line">{{ $topic['text'] }}</p>
                @if(!empty($topic['links']))
                    <ul class="mt-3 list-disc space-y-2">
                        @foreach($topic['links'] as $label => $url)
                            <li><a class="text-link" href="{{ $url }}" rel="noreferrer">{{ $label }}</a></li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach

        @if($localResources)
            @include('newcomers.local-resources')
        @endif

        @if($section === 'overview' && $discussionsEnabled)
            <section class="panel form-stack">
                <h2>Ask the community</h2>
                <p>Talk with people in Manitoba about everyday life and what helped them settle in.</p>
                <a class="text-link" href="/move-to-manitoba/discussions">Browse newcomer discussions</a>
            </section>
        @endif
    </div>
</x-layouts.site>
