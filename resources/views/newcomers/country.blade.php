<x-layouts.site :title="'Moving from '.$country['name'].' to Manitoba'" :description="'Official research references for moving from '.$country['name'].' to Manitoba: application instructions, Canadian missions, visa offices and settlement resources.'" :canonical="$canonical">
    <div class="container page-shell newcomer-shell narrow">
        <div class="page-intro"><div><a class="text-link" href="/move-to-manitoba">Move to Manitoba</a><h1>Moving from {{ $country['name'] }}</h1><p>Official starting points for people researching a move to Manitoba.</p></div></div>
        @include('newcomers.notice')
        @include('newcomers.discussion-link', ['discussionTerm' => $country['name']])
        @include('newcomers.research-notes')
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
        <section class="panel form-stack">
            <h2>Immigration processing office</h2>
            @if($officeCurrent && !empty($country['office']))
                <p>{{ $country['office'] }}</p>
                <p class="field-note">Listed in IRCC's country-of-application directory when checked {{ $contactCheckedOn }}. This is not a case assignment, appointment location or instruction to travel. Follow your own application's directions.</p>
            @else
                <p>The stored office listing is due for review. Use the current IRCC directory instead.</p>
            @endif
            <a class="text-link" href="{{ $sources['office']['url'] }}" rel="noreferrer">Check the current IRCC visa-office directory</a>
            <p>Use IRCC's contact channels for inquiries; contact a visa office directly only when instructed by IRCC.</p>
        </section>
        <section class="panel form-stack">
            <h2>Visa application centres</h2>
            <p>These contracted service centres are separate from the visa processing office. They do not decide applications or provide immigration advice. Book biometrics if instructed and confirm services with the current IRCC directory before travelling.</p>
            @if($officeCurrent && !empty($country['vac_cities']))
                <p class="field-note">City listings checked {{ $contactCheckedOn }}; this is not a confirmation of current opening hours or availability.</p>
                <ul class="form-grid">
                    @foreach($country['vac_cities'] as $city)<li>{{ $city }}</li>@endforeach
                </ul>
                @if(!empty($country['vac_notice']))<p><strong>Service restriction:</strong> {{ $country['vac_notice'] }}</p>@endif
            @else
                <p>Stored centre information is unavailable or due for review. Check the current directory for locations and service restrictions.</p>
            @endif
            <a class="text-link" href="{{ $sources['vac']['url'] }}" rel="noreferrer">Find current visa application centres and service notices</a>
        </section>
        @if(!empty($country['police']))
            <section class="panel form-stack">
                <h2>Police certificate from {{ $country['name'] }}</h2>
                <p>Check whether your application requires a certificate from this country, including any residence-history requirements. Follow the current official document and translation instructions, not a generic checklist.</p>
                <a class="text-link" href="{{ $country['police'] }}" rel="noreferrer">IRCC: police certificate instructions for {{ $country['name'] }}</a>
            </section>
        @endif
        <section class="panel form-stack">
            <h2>Citizenship, residence and application location</h2>
            <p>These may be three different places. This page provides geographic references for {{ $country['name'] }}, not a determination of your citizenship, residence, processing office or eligibility. Select the applicable place in the official instructions for each task.</p>
            <a class="text-link" href="/move-to-manitoba/country-directory">Search for another country or territory</a>
        </section>
        @foreach($researchGroups as $group)
            <section class="panel form-stack">
                <h2>{{ $group['title'] }}</h2><p>{{ $group['summary'] }}</p>
                @foreach($group['sources'] as $source)
                    <div><a class="text-link" href="{{ $source['url'] }}" rel="noreferrer">{{ $source['title'] }}</a><p class="field-note">{{ $source['authority'] }}</p></div>
                @endforeach
            </section>
        @endforeach
        @include('newcomers.sources')
        <p><a class="text-link" href="/move-to-manitoba/prepare">Prepare for your move</a> · <a class="text-link" href="/move-to-manitoba/settle">Settlement resources</a></p>
    </div>
</x-layouts.site>
