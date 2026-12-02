@if(!empty($researchNotes))
    <section class="panel form-stack">
        <h2>Source-linked research notes</h2>
        <p>Draft research for independent editorial review. Verify the original instructions for your circumstances before acting.</p>
        @if(count($researchNotes) > 8)
            <details class="form-stack" data-newcomer-research-details>
                <summary>Show {{ count($researchNotes) }} research notes</summary>
        @endif
        @foreach($researchNotes as $note)
            @if($note['review'] === 'current')
                <div><h3>{{ $note['title'] }}</h3><p>{{ $note['text'] }}</p><a class="text-link" href="{{ $note['source_record']['url'] }}" rel="noreferrer">{{ $note['source_record']['title'] }}</a><p class="field-note">Source checked {{ $note['checked_on'] }} · Review due {{ $note['review_due'] }}</p></div>
            @else
                <div><p>Stored research note withheld pending source review. Use the current official directory or program instructions instead.</p>@if(!empty($note['source_record']['url']))<a class="text-link" href="{{ $note['source_record']['url'] }}" rel="noreferrer">{{ $note['source_record']['title'] }}</a>@endif</div>
            @endif
        @endforeach
        @if(count($researchNotes) > 8)
            </details>
        @endif
    </section>
@endif
