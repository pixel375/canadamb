<x-layouts.site :title="$heading.' — Move to Manitoba'" :description="$summary" :canonical="$canonical">
    <div class="container page-shell newcomer-shell narrow">
        <div class="page-intro"><div><a class="text-link" href="/move-to-manitoba">Move to Manitoba</a><h1>{{ $heading }}</h1><p>{{ $summary }}</p></div></div>
        @include('newcomers.notice')
        @include('newcomers.research-notes')
        @if(!empty($checklistStage))
            <section class="panel form-stack"><h2>Printable planning checklist</h2><p>Keep track of your research and practical tasks on paper or on this page. Nothing is submitted or saved by CanadaMB.</p><div><a class="button button-primary" href="/move-to-manitoba/checklists/{{ $checklistStage }}">Open planning checklist</a></div></section>
        @endif
        @include('newcomers.discussion-link')
        @if($pathways)
            <section class="panel form-stack"><h2>Pathway resources</h2>
                @foreach($pathways as $slug => $pathway)
                    <div><a class="text-link" href="/move-to-manitoba/pathways/{{ $slug }}">{{ $pathway['title'] }}</a><p>{{ $pathway['summary'] }}</p></div>
                @endforeach
            </section>
        @endif
        @if(!empty($pathwayGuide))
            <section class="panel form-stack"><h2>Research this pathway</h2><p>These are suggested research steps, not mandatory application stages or a determination of eligibility. Confirm current program availability and follow the authority’s actual instructions.</p><a class="text-link" href="/move-to-manitoba/pathways">Compare all pathways</a></section>
        @endif
        @foreach(($contactGroups ?? []) as $group)
            <section class="panel form-stack">
                <h2>{{ $group['title'] }}</h2><p>{{ $group['summary'] }}</p>
                @foreach($group['sources'] as $source)
                    <div><a class="text-link" href="{{ $source['url'] }}" rel="noreferrer">{{ $source['title'] }}</a><p class="field-note">{{ $source['authority'] }}</p></div>
                @endforeach
            </section>
        @endforeach
        @foreach(($journey ?? []) as $step)
            <section class="panel form-stack">
                <h2>@if(!empty($pathwayGuide)){{ $loop->iteration }}. @endif{{ $step['title'] }}</h2>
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
