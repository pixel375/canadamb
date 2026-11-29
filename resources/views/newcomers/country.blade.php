<x-layouts.site :title="'Moving from '.$country['name'].' to Manitoba'" :canonical="$canonical">
    <div class="container page-shell narrow">
        <div class="page-intro"><div><a class="text-link" href="/move-to-manitoba">Move to Manitoba</a><h1>Moving from {{ $country['name'] }}</h1><p>Official starting points for people researching a move to Manitoba.</p></div></div>
        @include('newcomers.notice')
        <section class="panel form-stack">
            <h2>Start your research</h2>
            <ol class="form-stack">
                <li>Identify a program using official eligibility criteria.</li>
                <li>Check the application guide and supporting documents for your circumstances.</li>
                <li>Use the IRCC directories to find the responsible processing office and any visa application centre you are instructed to use.</li>
                <li>Review Manitoba pre-arrival resources after checking requirements for your status.</li>
            </ol>
            <p>These are research steps, not a country-specific application checklist. No individual visa or work authorization is implied.</p>
            <a class="text-link" href="/move-to-manitoba/pathways">Explore pathways</a>
        </section>
        <section class="panel form-stack">
            <h2>Canadian mission directory</h2>
            @if($country['mission'])
                <a class="text-link" href="{{ $country['mission'] }}" rel="noreferrer">Government of Canada offices in {{ $country['name'] }}</a>
            @else
                <p>A country-specific mission link has not been verified yet. Select your destination in the worldwide directory below.</p>
            @endif
            <p>Consular services are distinct from immigration processing. Check the listed services before contacting or visiting a mission.</p>
        </section>
        @include('newcomers.sources')
        <p><a class="text-link" href="/move-to-manitoba/prepare">Prepare for your move</a> · <a class="text-link" href="/move-to-manitoba/settle">Settlement resources</a></p>
    </div>
</x-layouts.site>
