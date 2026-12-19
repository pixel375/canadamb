<x-layouts.admin title="Opening content review">
    <div class="page-intro"><div><h1>Opening content review</h1><p>Review the records visitors can currently see before removing the preview gate.</p></div><a class="button button-outline" href="/admin/readiness/opening">Public opening check</a></div>
    <section class="panel form-stack mb-4">
        <h2>Legacy preview accounts</h2>
        <p>{{ $legacy }} legacy registrations · {{ $manual }} unresolved manual verifications</p>
        <p class="field-note">Preview registration does not establish that an account is disposable. Review any manually verified account before public opening. No ordinary member is flagged solely for joining in preview.</p>
        @if(config('network.prelaunch'))
            <a class="button button-outline" href="/admin/test-accounts?status=manual">Review manual verifications</a>
        @endif
    </section>
    <form class="panel form-stack mb-4" action="/admin/readiness/content" method="get">
        <div class="form-grid">
            <label>Portal<select name="portal">
                @foreach($hosts as $host)
                    <option value="{{ $host }}" @selected($filters['portal'] === $host)>{{ $host }}</option>
                @endforeach
            </select></label>
            <label>Content type<select name="type">
                @foreach($types as $value => $label)
                    <option value="{{ $value }}" @selected($filters['type'] === $value)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Search public title or reply<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>
            <label>Exact record reference<input type="number" name="reference" min="1" value="{{ $filters['reference'] ?? '' }}"></label>
        </div>
        <div class="inline-actions"><button class="button button-primary">Review content</button><a class="button button-outline" href="/admin/readiness/content?{{ http_build_query(['portal' => $filters['portal'], 'type' => $filters['type']]) }}">Clear search</a></div>
    </form>
    <section class="panel form-stack">
        <h2>{{ $types[$filters['type']] }} on {{ $filters['portal'] }}</h2>
        <p class="field-note">Records can appear on both portals. Counts reflect current public visibility, not whether a record is genuine. Existing moderation and conflict-of-interest safeguards still apply; this review never changes or deletes content.</p>
        @if($items === null)
            <p>This module is not currently available on this portal.</p>
        @else
            <p>{{ $items->total() }} matching visible records</p>
            @forelse($items as $record)
                <article class="item-row">
                    <div><h3>{{ $record['label'] }}</h3><p class="field-note">Reference #{{ $record['id'] }}</p></div>
                    <div class="inline-actions"><a class="button button-outline" href="{{ $record['public_url'] }}">View public content</a><a class="button button-outline" href="{{ $record['review_url'] }}">Review record</a></div>
                </article>
            @empty
                <p>No visible records match these filters.</p>
            @endforelse
            {{ $items->links() }}
        @endif
    </section>
</x-layouts.admin>
