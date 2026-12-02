@if(!empty($researchNotes))
    @php
        $currentNotes = collect($researchNotes)->where('review', 'current');
        $withheldNotes = collect($researchNotes)->where('review', '!=', 'current');
        $fallbackSources = $withheldNotes->pluck('source_record')->filter(fn ($source) => !empty($source['url']))->unique('url');
    @endphp
    <section class="panel form-stack">
        <h2>Source-linked research notes</h2>
        <p>Draft research for independent editorial review. Verify the original instructions for your circumstances before acting.</p>
        @if(count($researchNotes) > 8)
            <details class="form-stack" data-newcomer-research-details>
                <summary>Show {{ count($researchNotes) }} research notes</summary>
        @endif
        @foreach($currentNotes as $note)
            <div><h3>{{ $note['title'] }}</h3><p>{{ $note['text'] }}</p><a class="text-link" href="{{ $note['source_record']['url'] }}" rel="noreferrer">{{ $note['source_record']['title'] }}</a><p class="field-note">Source checked {{ $note['checked_on'] }} · Review due {{ $note['review_due'] }}</p></div>
        @endforeach
        @if($withheldNotes->isNotEmpty())
            <div class="form-stack" data-newcomer-withheld-summary>
                <p>Stored research note withheld pending source review. @if($withheldNotes->count() > 1){{ $withheldNotes->count() }} notes need a fresh review. @endif Use the current official directory or program instructions instead.</p>
                @foreach($fallbackSources as $source)
                    <a class="text-link" href="{{ $source['url'] }}" rel="noreferrer">{{ $source['title'] }}</a>
                @endforeach
            </div>
        @endif
        @if(count($researchNotes) > 8)
            </details>
        @endif
    </section>
@endif
