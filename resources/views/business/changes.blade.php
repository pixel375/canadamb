<x-layouts.site title="Business branches and contact review">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id) }}">Business dashboard</a><h1>Branches and contact review</h1><p>{{ $item->name }}</p></div></div>
        <x-section-links label="Branch and contact sections" :links="array_filter(['branch-add' => 'Add branch', 'branch-existing' => 'Existing branches', 'branch-contact' => ($isOwner ? 'Contact verification' : null), 'change-history' => 'Request history'])"/>
        <section class="panel form-stack"><h2 id="branch-add" tabindex="-1" data-section-link-target>Add a branch</h2><p>New addresses require independent review before appearing publicly.</p>
            <form class="form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/changes') }}">@csrf<input type="hidden" name="kind" value="branch-add">
                @if(request()->attributes->get('site')->isNetwork())<x-community-location :places="$places" :allow-custom="true" form-kind="branch-add"/>
                @else<p>{{ request()->attributes->get('site')->location->name }}</p>@endif
                <label>Public business address<input name="address" maxlength="255" required value="{{ old('kind') === 'branch-add' && is_string(old('address')) ? old('address') : '' }}"></label><button class="button button-primary">Request new branch</button>
            </form>
        </section>
        <section class="panel form-stack"><h2 id="branch-existing" tabindex="-1" data-section-link-target>Manage existing branches</h2><p>Correct addresses within the same community. Owners may request closure, reopening or, from CanadaMB, relocation.</p>
            @forelse($branches as $branch)<details @if($errors->any() && is_scalar(old('branch_id')) && (string) old('branch_id') === (string) $branch->id) open @endif><summary>{{ $branch->location->name }} · {{ $branch->address }} @if(!$branch->isOpen()) · Closed @endif</summary>
                @if($branch->isOpen())
                <form class="form-stack mt-2" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/changes') }}">@csrf<input type="hidden" name="kind" value="branch-address"><input type="hidden" name="branch_id" value="{{ $branch->id }}">
                    <label>Corrected public address<input name="address" maxlength="255" required value="{{ $branch->address }}"></label><button class="button button-outline">Request correction</button>
                </form>
                @if($isOwner)
                    <form class="form-stack mt-3" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/changes') }}">@csrf<input type="hidden" name="kind" value="branch-close"><input type="hidden" name="branch_id" value="{{ $branch->id }}">
                        <label>Reason for closure<textarea name="reason" required minlength="10" maxlength="255"></textarea></label><p class="field-note">Approval hides this branch and withdraws its open jobs and announcements. Historical records remain.</p><button class="button button-outline">Request branch closure</button>
                    </form>
                    @if(request()->attributes->get('site')->isNetwork())
                        <form class="form-stack mt-3" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/changes') }}">@csrf<input type="hidden" name="kind" value="branch-relocate"><input type="hidden" name="branch_id" value="{{ $branch->id }}">
                            <x-community-location :places="$places->where('id', '!=', $branch->location_id)" :allow-custom="true" form-kind="branch-relocate" :branch-ref="$branch->id" :excluded-id="$branch->location_id"/>
                            <label>New public address<input name="address" maxlength="255" required value="{{ old('kind') === 'branch-relocate' && is_scalar(old('branch_id')) && (string) old('branch_id') === (string) $branch->id && is_string(old('address')) ? old('address') : '' }}"></label><p class="field-note">Approval creates a new branch and closes the old one. Jobs and updates are not moved.</p><button class="button button-outline">Request relocation</button>
                        </form>
                    @endif
                @endif
                @else
                    <p class="field-note">Closed branch retained for history. Reopening requires independent review. Previously withdrawn jobs and announcements stay withdrawn.</p>
                    @if($isOwner)<form class="form-stack mt-3" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/changes') }}">@csrf<input type="hidden" name="kind" value="branch-reopen"><input type="hidden" name="branch_id" value="{{ $branch->id }}">
                        <label>Reason for reopening<textarea name="reason" required minlength="10" maxlength="255"></textarea></label><button class="button button-outline">Request reopening</button>
                    </form>@endif
                @endif
                </details>
            @empty<p>No branches in this community.</p>@endforelse
        </section>
        @if($isOwner)<section class="panel form-stack"><h2 id="branch-contact" tabindex="-1" data-section-link-target>Public contact email review</h2><p>Current email: {{ $item->public_email ?? 'Not set' }}</p><p>Reviewers must independently confirm control of the exact address. Changing it invalidates prior approval. No public badge or automated email is issued.</p>
            @if($item->public_email)<form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/changes') }}">@csrf<input type="hidden" name="kind" value="contact"><button class="button button-outline">Request contact verification</button></form>@endif
        </section>@endif
        <section class="panel form-stack" id="change-history" tabindex="-1" data-section-link-target><h2>Change request history</h2>
            <x-saved-search-disclosure :filters="$filters">
            <form method="get" action="/account/businesses/{{ $item->id }}/changes#change-history" class="form-stack">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <div class="form-grid"><label>Status<select name="status"><option value="">All statuses</option>@foreach(['pending','approved','rejected','withdrawn','stale'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></label>
                <label>Request type<select name="kind"><option value="">All types</option>@foreach(['branch-add','branch-address','branch-close','branch-reopen','branch-relocate','contact'] as $kind)@if($kind !== 'contact' || $isOwner)<option value="{{ $kind }}" @selected(($filters['kind'] ?? '') === $kind)>{{ ucfirst(str_replace('-', ' ', $kind)) }}</option>@endif @endforeach</select></label>
                <label>Reference<input type="number" name="reference" min="1" value="{{ $filters['reference'] ?? '' }}"></label></div>
                <div class="inline-actions"><button class="button button-primary">Filter history</button><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/changes', [], '#change-history') }}">Reset</a></div>
            </form>
            </x-saved-search-disclosure>
            <p class="field-note">{{ $items->total() }} matching requests</p>
            @forelse($items as $row)
            <article class="admin-review-card form-stack"><h3>{{ ucfirst(str_replace('-', ' ', $row->kind)) }}</h3><p>{{ $row->value }} · {{ ucfirst($row->status) }}</p><p class="field-note">Reference #{{ $row->id }} · Submitted {{ \Illuminate\Support\Carbon::parse($row->created_at)->timezone('America/Winnipeg')->format('M j, Y') }}</p>
                @if($row->status === 'pending' && (int) $row->requester_id === auth()->id())<form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/changes/'.$row->id.'/withdraw') }}">@csrf<x-return-filter-fields :filters="$filters"/><button class="button button-outline">Withdraw request</button></form>@endif
            </article>
        @empty<p>{{ array_filter($filters) ? 'No requests match these filters.' : 'No requests submitted.' }}</p>@endforelse{{ $items->links() }}</section>
    </div>
</x-layouts.site>
