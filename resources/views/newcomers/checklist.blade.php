<x-layouts.site :title="$record['title'].' — Move to Manitoba'" description="Printable personal planning prompts and official references for moving to Manitoba. Not a legal or application checklist." :canonical="$canonical">
    <div class="container page-shell newcomer-shell newcomer-checklist narrow">
        <div class="page-intro"><div><a class="text-link checklist-screen-only" href="/move-to-manitoba/{{ $stage }}">Back to resource guide</a><p class="section-label">CanadaMB · personal planning</p><h1>{{ $record['title'] }}</h1><p>Use these prompts to organize your own research. They are not an application checklist or an assessment of eligibility.</p></div></div>
        @include('newcomers.notice')
        <p class="checklist-screen-only">Tick tasks as you work, or use your browser’s Print command to print or save a PDF. This page does not submit or save your choices. Refreshing or leaving the page may clear them.</p>
        @foreach($groups as $group)
            <section class="panel form-stack">
                <h2>{{ $group['title'] }}</h2>
                <ul>
                    @foreach($group['items'] as $item)
                        <li><label><input type="checkbox"> <span>{{ $item['text'] }}</span></label>
                            <span class="checklist-reference"><a class="text-link" href="{{ $item['source']['url'] }}" rel="noreferrer">{{ $item['source']['title'] }}</a><span class="checklist-print-url">{{ $item['source']['url'] }}</span></span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        <p>Always confirm current official requirements before acting. Do not add passport numbers, immigration file numbers or private documents to a shared copy.</p>
    </div>
</x-layouts.site>
