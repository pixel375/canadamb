@if(app(\App\Support\Community::class)->enabled(request()->attributes->get('site'), 'community'))
    <section class="panel form-stack">
        <h2>Newcomer discussions</h2>
        <p>Ask questions, share your experiences and meet people preparing for life in Manitoba. Member conversations are separate from official immigration resources.</p>
        <div class="inline-actions"><a class="button button-primary" href="/move-to-manitoba/discussions">Browse newcomer discussions <x-icon name="arrow" size="16"/></a></div>
    </section>
@endif
