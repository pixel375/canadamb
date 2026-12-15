<x-layouts.site title="My businesses">
    <div class="container page-shell">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}">My account</a><h1>My businesses</h1></div><a class="button button-primary" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/new') }}"><x-icon name="plus" size="18"/> Add a business</a></div>
        <x-business-account-navigation current="profiles"/>
        <x-section-links label="Business account sections" :links="array_filter(['managed-profiles' => 'Managed profiles', 'received-invitations' => ($pendingInvitations > 0 ? 'Pending invitations' : null), 'business-claims' => ($claimCounts->isNotEmpty() ? 'Claim requests' : null)])"/>
        @if($pendingInvitations > 0)
            <div class="panel form-stack mb-4">
                <h2 id="received-invitations" tabindex="-1" data-section-link-target>{{ $pendingInvitations }} pending {{ \Illuminate\Support\Str::plural('invitation', $pendingInvitations) }}</h2>
                <p>Review requests from business owners. No new role is granted until you accept.</p>
                <div><a class="button button-primary" href="{{ \App\Support\LocationScope::detailUrl('/account/business-access') }}{{ \App\Support\LocationScope::detailParams() ? '&' : '?' }}direction=received&amp;status=open">Review received requests</a></div>
            </div>
        @endif
        <?php $site = request()->attributes->get('site'); ?>
        <h2 id="managed-profiles" tabindex="-1" data-section-link-target>Managed business profiles</h2>
        @if($total > 0)
            <x-saved-search-disclosure :filters="\Illuminate\Support\Arr::only($filters, ['q', 'role'])">
            <form method="get" action="/account/businesses" class="panel form-stack mb-4">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                @if(filled($filters['claim_reference'] ?? null))<input type="hidden" name="claim_reference" value="{{ $filters['claim_reference'] }}">@endif
                @if(filled($filters['claim_status'] ?? null))<input type="hidden" name="claim_status" value="{{ $filters['claim_status'] }}">@endif
                <div class="form-grid"><label>Search managed profiles<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label><label>My role<select name="role"><option value="">All roles</option>@foreach(['owner', 'manager', 'editor'] as $role)<option value="{{ $role }}" @selected(($filters['role'] ?? '') === $role)>{{ ucfirst($role) }}</option>@endforeach</select></label></div>
                <div class="inline-actions"><button class="button button-primary">Filter profiles</button><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses', \Illuminate\Support\Arr::only($filters, ['claim_reference', 'claim_status']), '#managed-profiles') }}">Reset filters</a></div>
            </form>
            </x-saved-search-disclosure>
            <p class="field-note">{{ $businesses->total() }} matching · {{ $total }} managed across the network</p>
        @endif
        <section aria-label="Managed business profiles" class="seller-listing-grid">
            @forelse($businesses as $business)
                <?php $role = $business->members->first()?->pivot->role; ?>
                <article class="panel seller-listing-card">
                    <div class="seller-listing-top"><span class="seller-listing-thumbnail"><x-icon name="building" size="28"/></span>
                        <div class="member-listing-info"><span class="member-listing-status" data-status="{{ $business->status }}">{{ ucfirst($business->status) }}</span><h2>{{ $business->name }}</h2><p>{{ \App\Support\BusinessDirectory::CATEGORIES[$business->category] ?? $business->category }} · {{ ucfirst($role ?? 'member') }}</p></div>
                    </div>
                    <p class="field-note">{{ $business->locations->filter(fn ($branch) => $branch->isOpen())->count() }} open {{ \Illuminate\Support\Str::plural('branch', $business->locations->filter(fn ($branch) => $branch->isOpen())->count()) }} · {{ $business->locations->filter(fn ($branch) => $branch->isOpen())->pluck('location.name')->unique()->implode(', ') }}</p>
                    <p class="seller-lifecycle-note">{{ $business->status === 'active' ? 'Profile approved. Manage your business information and publish updates.' : 'This profile is not currently public. Open the profile to manage its details.' }}</p>
                    <div class="inline-actions seller-listing-actions">
                        <a class="button button-primary" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id) }}">Manage profile</a>
                        <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/team') }}">Team</a>
                        @if($business->locations->contains(fn ($branch) => $site->isNetwork() || $branch->location_id === $site->location_id))
                            <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/updates') }}">Manage updates</a>
                        @endif
                        @if($business->status === 'active' && in_array($role, ['owner','manager'], true) && app(\App\Support\JobBoard::class)->enabled($site))
                            <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/jobs') }}"><x-icon name="briefcase" size="17"/> Manage jobs</a>
                        @endif
                        @if($business->status === 'active' && app(\App\Support\BusinessDirectory::class)->enabled($site) && $business->locations->contains(fn ($branch) => $branch->isOpen() && ($site->isNetwork() || $branch->location_id === $site->location_id)))
                            <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$business->slug) }}">View public profile <x-icon name="arrow" size="16"/></a>
                        @endif
                    </div>
                </article>
            @empty
                <div class="panel market-results-empty"><x-icon name="building" size="32"/><h2>{{ $total ? 'No managed profiles match your filters.' : 'You do not manage any business profiles yet.' }}</h2><p>{{ $total ? 'Try another search or role.' : 'Add your business or find an existing profile to request a claim.' }}</p><div class="inline-actions"><a class="button button-primary" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/new') }}">Add a business</a><a class="button button-outline" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/businesses', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Find my business</a></div></div>
            @endforelse
        </section>
        {{ $businesses->links() }}
        @if($claimCounts->isNotEmpty())
            <section class="panel mt-4"><h2 id="business-claims" tabindex="-1" data-section-link-target>Claim requests</h2><p class="field-note">Ownership requests are reviewed before management access is granted.</p>
                <x-saved-search-disclosure :filters="\Illuminate\Support\Arr::only($filters, ['claim_reference', 'claim_status'])">
            <form method="get" action="/account/businesses" class="form-stack mb-4">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                    @if(filled($filters['q'] ?? null))<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
                    @if(filled($filters['role'] ?? null))<input type="hidden" name="role" value="{{ $filters['role'] }}">@endif
                    <label>Claim reference<input type="number" name="claim_reference" min="1" value="{{ $filters['claim_reference'] ?? '' }}"></label><label>Claim status<select name="claim_status"><option value="">All claims ({{ $claimCounts->sum() }})</option>@foreach(['pending', 'approved', 'rejected', 'withdrawn', 'superseded'] as $status)<option value="{{ $status }}" @selected(($filters['claim_status'] ?? '') === $status)>{{ ucfirst($status) }} ({{ $claimCounts[$status] ?? 0 }})</option>@endforeach</select></label>
                    <div class="inline-actions"><button class="button button-outline">Filter claims</button><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses', \Illuminate\Support\Arr::only($filters, ['q', 'role']), '#business-claims') }}">Reset filters</a></div>
                </form>
            </x-saved-search-disclosure>
                @forelse($claims as $claim)<div class="item-row"><div><h3>{{ $claim->name }}</h3><p>Reference #{{ $claim->id }} · Submitted {{ \Illuminate\Support\Carbon::parse($claim->created_at)->format('M j, Y') }}</p></div><div class="form-stack"><span class="member-listing-status" data-status="{{ $claim->status }}">{{ ucfirst($claim->status) }}</span>
                    @if($claim->status === 'pending')<form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/business-claims/'.$claim->id.'/withdraw') }}">@csrf<button class="button button-outline">Withdraw claim</button></form>@endif
                    </div></div>@empty<p>No claims match this status.</p>@endforelse
                {{ $claims->links() }}
            </section>
        @endif
    </div>
</x-layouts.site>
