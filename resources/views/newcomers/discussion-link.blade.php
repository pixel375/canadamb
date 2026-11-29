@if(app(\App\Support\Community::class)->enabled(request()->attributes->get('site'), 'community'))
    <section class="panel form-stack">
        <h2>Newcomer discussions</h2>
        <p>Ask questions, share your experiences and meet people preparing for life in Manitoba. Member conversations are separate from official immigration resources.</p>
        <div class="inline-actions">
            <a class="button button-primary" href="/move-to-manitoba/discussions">Browse newcomer discussions <x-icon name="arrow" size="16"/></a>
            @if(!empty($discussionTerm))
                <a class="button button-outline" href="/move-to-manitoba/discussions?{{ http_build_query(['q' => $discussionTerm], '', '&', PHP_QUERY_RFC3986) }}">Search conversations mentioning {{ $discussionTerm }}</a>
            @endif
        </div>
        @if(!empty($discussionTerm))<p class="field-note">This searches words in discussion titles and posts, not members' nationality or immigration status.</p>@endif
    </section>
@endif
