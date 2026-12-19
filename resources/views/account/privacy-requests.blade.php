<x-layouts.site title="Privacy requests">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/settings') }}">Account settings</a><h1>Privacy requests</h1></div></div>
        <x-section-links label="Privacy request sections" :links="array_filter(['privacy-new' => 'Make a request', 'privacy-history' => 'Track requests'])"/>
        <section class="panel form-stack"><h2 id="privacy-new" tabindex="-1" data-section-link-target>New privacy request</h2><p>Requests are reviewed privately. We aim to send an initial response within five business days. Submitting a request does not delete or disable your account.</p><p><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/data-export') }}">Download selected records</a> · <a class="text-link" href="/privacy-overview">Account privacy overview</a></p>
            <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/data-export') }}">Download your available data first</a>
            <form class="form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/privacy-requests') }}">@csrf
                <label>Request type<select name="kind"><option value="deletion" @selected(old('kind', 'deletion') === 'deletion')>Account deletion</option><option value="data-review" @selected(old('kind') === 'data-review')>More complete access to my data</option></select></label>
                <label class="checkbox"><input type="checkbox" name="confirm_request" value="1" required> I understand this submits a request, not immediate deletion.</label>
                <x-password-field name="current_password" label="Current password" autocomplete="current-password"/>
                <button class="button button-primary">Submit private request</button>
            </form>
        </section>
        <section class="panel form-stack"><h2 id="privacy-history" tabindex="-1" data-section-link-target>Request history</h2><p>{{ $openCount }} open {{ \Illuminate\Support\Str::plural('request', $openCount) }} across your account.</p>
            <x-saved-search-disclosure :filters="$filters">
            <form method="get" action="/account/privacy-requests#privacy-history" class="form-stack">
                @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <div class="form-grid"><label>Status<select name="status"><option value="">All statuses</option>@foreach(['pending', 'in-review', 'withdrawn', 'responded'] as $state)<option value="{{ $state }}" @selected(($filters['status'] ?? '') === $state)>{{ ucfirst(str_replace('-', ' ', $state)) }}</option>@endforeach</select></label>
                <label>Request type<select name="kind"><option value="">All types</option><option value="deletion" @selected(($filters['kind'] ?? '') === 'deletion')>Account deletion</option><option value="data-review" @selected(($filters['kind'] ?? '') === 'data-review')>Data review</option></select></label><label>Reference<input name="reference" type="number" min="1" value="{{ $filters['reference'] ?? '' }}"></label></div>
                <div class="inline-actions"><button class="button button-primary">Filter history</button><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/privacy-requests', [], '#privacy-history') }}">Reset filters</a></div>
            </form>
            </x-saved-search-disclosure>
            <p class="field-note">{{ $items->total() }} matching requests</p>
            @forelse($items as $item)
            <article class="admin-review-card form-stack"><h3>{{ $item->kind === 'deletion' ? 'Account deletion' : 'Data review' }}</h3><p>Reference #{{ $item->id }} · {{ ucfirst(str_replace('-', ' ', $item->status)) }}</p><p class="field-note">Submitted {{ \Illuminate\Support\Carbon::parse($item->created_at, config('app.timezone'))->timezone('America/Winnipeg')->format('M j, Y · g:i a T') }} · Updated {{ \Illuminate\Support\Carbon::parse($item->updated_at, config('app.timezone'))->timezone('America/Winnipeg')->format('M j, Y · g:i a T') }}</p>
                @php($initialResponse = $responses[(int) $item->id] ?? null)
                @if($initialResponse !== null)
                    <p class="field-note">Initial response recorded {{ \Illuminate\Support\Carbon::parse($initialResponse, config('app.timezone'))->timezone('America/Winnipeg')->format('M j, Y · g:i a T') }}</p>
                @elseif(in_array($item->status, ['pending', 'in-review'], true))
                    <p class="field-note">Awaiting initial response</p>
                @endif
                @if($item->status === 'in-review')
                    <p class="field-note">Your request remains open while reviewed.</p>
                @elseif($item->status === 'responded')
                    <p class="field-note">A completed data-review response was recorded. No account data was deleted.</p>
                @endif
                @if(in_array($item->status, ['pending', 'in-review'], true))<details><summary>Withdraw request</summary><form class="form-stack mt-2" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/privacy-requests/'.$item->id.'/withdraw') }}">@csrf
                    <x-return-filter-fields :filters="$filters"/>
                    <x-password-field name="current_password" label="Current password" autocomplete="current-password" :field-id="'privacy-withdraw-password-'.$item->id"/><button class="button button-outline">Confirm withdrawal</button>
                </form></details>@endif
            </article>
        @empty<p>{{ array_filter($filters) ? 'No requests match these filters.' : 'No privacy requests.' }}</p>@endforelse{{ $items->links() }}</section>
        <p>Need to follow up? <a class="text-link" href="/contact?topic=privacy">Contact privacy support</a> with your request reference number.</p>
    </div>
</x-layouts.site>
