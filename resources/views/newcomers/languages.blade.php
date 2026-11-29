<x-layouts.site title="Newcomer resources by language" description="Find original English and French immigration resources from government authorities." :canonical="$canonical">
    <div class="container page-shell newcomer-shell narrow">
        <div class="page-intro"><div><a class="text-link" href="/move-to-manitoba">Move to Manitoba</a><h1>Official resources by language</h1><p>CanadaMB guides are currently in English. Choose an original official resource in your preferred language. These links are not translations of our guides.</p></div></div>
        @foreach($languageGroups as $language => $group)
            <section class="panel form-stack" lang="{{ $language }}">
                <h2>{{ $group['label'] }}</h2>
                <p>{{ $group['description'] }}</p>
                @foreach($group['resources'] as $source)
                    <div><a class="text-link" href="{{ $source['url'] }}" hreflang="{{ $language }}" rel="noreferrer">{{ $source['title'] }}</a><p class="field-note">{{ $source['authority'] }}</p></div>
                @endforeach
            </section>
        @endforeach
        <p>Check current requirements with the responsible authority. Additional CanadaMB guide languages require independent translation and content review before publication.</p>
    </div>
</x-layouts.site>
