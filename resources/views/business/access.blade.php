<x-layouts.site title="Business access requests">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><h1>Invitations and ownership transfers</h1><p>Accept only requests you recognize. No access is granted by an invitation alone.</p></div></div>
        <x-business-account-navigation current="access"/>
        <nav class="message-filter-tabs" aria-label="Access request shortcuts">
            <a href="{{ \App\Support\LocationScope::detailUrl('/account/business-access', array_filter(array_replace($filters, ['direction' => null, 'status' => null]))) }}" @if(empty($filters['direction']) && empty($filters['status'])) aria-current="page" @endif>All requests</a>
            <a href="{{ \App\Support\LocationScope::detailUrl('/account/business-access', array_filter(array_replace($filters, ['direction' => 'received', 'status' => 'open']))) }}" @if(($filters['direction'] ?? null) === 'received' && ($filters['status'] ?? null) === 'open') aria-current="page" @endif>Received ({{ $openReceived }} open)</a>
            <a href="{{ \App\Support\LocationScope::detailUrl('/account/business-access', array_filter(array_replace($filters, ['direction' => 'sent', 'status' => 'open']))) }}" @if(($filters['direction'] ?? null) === 'sent' && ($filters['status'] ?? null) === 'open') aria-current="page" @endif>Sent ({{ $openSent }} open)</a>
        </nav>
        <x-query-filter-chips path="/account/business-access" :filters="$filters" :labels="['direction' => ucfirst($filters['direction'] ?? ''), 'status' => ucfirst($filters['status'] ?? ''), 'kind' => ucfirst($filters['kind'] ?? ''), 'reference' => 'Request #'.($filters['reference'] ?? ''), 'business' => 'Business #'.($filters['business'] ?? '')]"/>
        <x-saved-search-disclosure :filters="$filters">
            <form method="get" action="/account/business-access" class="panel form-stack mb-4">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach

            @if(isset($filters['business']))
                <input type="hidden" name="business" value="{{ $filters['business'] }}">
            @endif
            <div class="form-grid">
                <label>Direction<select name="direction"><option value="">Sent and received</option>@foreach(['sent','received'] as $direction)<option value="{{ $direction }}" @selected(($filters['direction'] ?? '') === $direction)>{{ ucfirst($direction) }}</option>@endforeach</select></label>
                <label>Status<select name="status"><option value="">All statuses</option>@foreach(['open','expired','completed','declined','rejected','cancelled'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></label>
                <label>Request type<select name="kind"><option value="">All types</option>@foreach(['editor','manager','transfer'] as $kind)<option value="{{ $kind }}" @selected(($filters['kind'] ?? '') === $kind)>{{ ucfirst($kind) }}</option>@endforeach</select></label>
                <label>Request reference<input name="reference" type="number" min="1" value="{{ $filters['reference'] ?? '' }}"></label>
            </div>
            <div class="inline-actions"><button class="button button-primary">Filter requests</button><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/business-access') }}">Reset</a></div>
        </form>
            </x-saved-search-disclosure>
        <p class="field-note">{{ $items->total() }} matching access requests</p>
        <section class="panel form-stack">@forelse($items as $item)
            @php($expired = in_array($item->status, ['pending','accepted'], true) && $item->expires_at <= now()->toDateTimeString())
            <article class="admin-review-card form-stack"><h2>{{ $item->business_name }}</h2><div class="inline-actions"><span class="member-listing-status" data-status="{{ $expired ? 'expired' : $item->status }}">{{ $expired ? 'Expired' : ucfirst($item->status) }}</span><span>{{ ucfirst($item->kind) }} · {{ (int) $item->recipient_id === auth()->id() ? 'Received' : 'Sent' }}</span></div>
                <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/business-access', ['business' => $item->business_id]) }}">Requests for this business</a>
                <p>Request #{{ $item->id }} · {{ $item->requester_name ?? 'Former account' }} (#{{ $item->requester_id ?? '—' }}) → {{ $item->recipient_name ?? 'Former account' }} (#{{ $item->recipient_id ?? '—' }})</p>
                <p class="field-note">Expires {{ \Illuminate\Support\Carbon::parse($item->expires_at)->setTimezone('America/Winnipeg')->format('M j, Y g:i A') }} Manitoba time.</p>
                @if(!$expired && $item->status === 'pending' && (int) $item->recipient_id === auth()->id())
                    <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/business-access/'.$item->id.'/respond') }}" class="form-stack">@csrf
                        <x-return-filter-fields :filters="$filters"/>
                        <p class="field-note">{{ $item->kind === 'transfer' ? 'Acceptance requests independent review. You will not become owner until approved.' : 'Acceptance grants the indicated team role.' }}</p>
                        <x-password-field name="current_password" label="Current password" autocomplete="current-password" :maximum="72" :field-id="'business-access-password-'.$item->id"/>
                        <div class="inline-actions"><button class="button button-primary" name="action" value="accept">Accept</button><button class="button button-outline" name="action" value="decline">Decline</button></div>
                    </form>
                @endif
                @if(!$expired && in_array($item->status, ['pending','accepted'], true))<form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/business-access/'.$item->id.'/cancel') }}">@csrf<x-return-filter-fields :filters="$filters"/><button class="button button-outline">Cancel request</button></form>@endif
            </article>
        @empty<p>{{ array_filter($filters) ? 'No access requests match these filters.' : 'No access requests yet.' }}</p>@endforelse{{ $items->links() }}</section>
    </div>
</x-layouts.site>
