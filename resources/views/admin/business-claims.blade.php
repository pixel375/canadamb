<x-layouts.admin title="Ownership claims">
    <div class="page-intro">
        <h1>Ownership claims</h1>
        <a class="button button-outline" href="/admin/business-review?history=all">Manage businesses</a>
    </div>
    <x-saved-search-disclosure :filters="$filters" :defaults="['history' => 'pending']">
        <form method="get" action="/admin/business-claims" class="panel form-grid mb-4">
            <label>Queue<select name="history"><option value="pending">Pending</option><option value="completed" @selected(($filters['history'] ?? '') === 'completed')>Completed</option><option value="all" @selected(($filters['history'] ?? '') === 'all')>All</option></select></label>
            <label>Community<select name="location"><option value="">All communities</option>@foreach($places as $place)<option value="{{ $place->id }}" @selected((int) ($filters['location'] ?? 0) === $place->id)>{{ $place->name }}</option>@endforeach</select></label>
            <label>Business<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>
            <div class="inline-actions"><button class="button button-primary">Filter</button><a class="text-link" href="/admin/business-claims">Reset</a></div>
        </form>
    </x-saved-search-disclosure>
    <section id="claims" class="panel" aria-label="Business ownership claims">
        @php($returnFilters = array_filter($filters + ['claims_page' => $claims->currentPage()], fn ($value) => $value !== null && $value !== ''))
        @forelse($claims as $claim)
            <article class="admin-review-card form-stack">
                @php($profile = $claim->awarded_business_id ?? $claim->business_id)
                @php($profileStatus = $claim->awarded_status ?? $claim->business_status)
                @php($profileSlug = $claim->awarded_slug ?? $claim->slug)
                <h2><a class="text-link" href="{{ in_array($profileStatus, ['active', 'merged'], true) ? '/businesses/'.$profileSlug : '/admin/business-review?history=all&kind=profiles&reference='.$profile.'#profiles' }}">{{ $claim->name }}</a></h2>
                @php($requestedBranches = \App\Support\BusinessOwnership::scope($claim))
                    @if($requestedBranches)
                        <ul>
                            @foreach($requestedBranches as $branch)
                                <li>{{ $branch['address'] }} @if($place = $places->firstWhere('id', $branch['location_id'])) · {{ $place->name }}@endif</li>
                            @endforeach
                        </ul>
                    @elseif($claim->status === 'pending')
                        <p class="field-note">No open locations were recorded for this request.</p>
                    @endif
                @if($claim->status === 'pending')
                    <p>{{ $claim->contact_email }}@if($claim->email !== $claim->contact_email) <span class="field-note">· Account {{ $claim->email }}</span>@endif</p>
                    <p class="prose-text">{{ $claim->evidence }}</p>
                    @php($verification = \App\Support\BusinessVerification::application($claim->business_id, $claim->id))
                    <x-review-decision :simple="true" :show-note="false" reject-label="Decline"
                        :action="'/admin/business-claims/'.$claim->id" :return-filters="$returnFilters"
                        :business-verification="$verification" :confirm-common-ownership="count(\App\Support\BusinessOwnership::scopeProfileIds($claim)) > 1" :requires-verification="\App\Support\BusinessVerification::enabled() || $verification !== null"/>
                @else
                    <p class="field-note">{{ $claim->status === 'rejected' ? 'Declined' : ucfirst($claim->status) }}</p>
                @endif
            </article>
        @empty
            <p>No claims match these filters.</p>
        @endforelse
        {{ $claims->links() }}
    </section>
</x-layouts.admin>
