<x-layouts.site title="Manage business updates">
    <div class="container page-shell">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id) }}">Business dashboard</a><h1>Manage business updates</h1><p>{{ $item->name }} · Updates on this portal</p></div></div>
        <x-business-management-navigation :business="$item" current="updates"/>
        @if($item->status === 'active' && $branches->contains(fn ($branch) => $branch->isOpen()))
            <form method="post" class="panel form-stack mb-4" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/updates') }}">@csrf
                <input type="hidden" name="return_to_updates" value="1">
                <h2>Post an update</h2>
                <label>Branch<select name="business_location_id" required>@foreach($branches->filter(fn ($branch) => $branch->isOpen()) as $branch)<option value="{{ $branch->id }}" @selected(old('business_location_id') == $branch->id)>{{ $branch->location->name }} · {{ $branch->address }}</option>@endforeach</select></label>
                <label>Type<select name="type">@foreach(['update' => 'Update', 'announcement' => 'Announcement', 'promotion' => 'Promotion'] as $type => $label)<option value="{{ $type }}" @selected(old('type') === $type)>{{ $label }}</option>@endforeach</select></label>
                <label>Title<input name="title" required maxlength="140" value="{{ old('title') }}"></label>
                <label>Update<textarea name="body" required maxlength="3000" rows="4">{{ old('body') }}</textarea></label>
                <x-turnstile action="business-update" />
                <x-posting-terms/><button class="button button-primary">Post update</button>
            </form>
        @endif
        
        @php($returnFilters = array_filter($filters, fn ($value) => $value !== null && $value !== ''))
        @php($ownerFilterCount = collect($filters)->filter(fn ($value, $key) => filled($value) && ! in_array($key, ['sort', 'status'], true))->count())
        <nav class="seller-status-grid owner-status-navigation" aria-label="Filter business updates by status">
            @foreach(['all', 'pending', 'approved', 'rejected', 'withdrawn'] as $status)
                @php($params = array_filter(array_diff_key($filters, ['status' => true]) + ['status' => $status === 'all' ? null : $status], fn ($value) => $value !== null && $value !== ''))
                <a class="seller-status-tile" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/updates', $params) }}" @if(($filters['status'] ?? 'all') === $status) aria-current="page" @endif><strong>{{ $status === 'all' ? $counts->sum() : ($counts[$status] ?? 0) }}</strong><span>{{ ucfirst($status) }}</span></a>
            @endforeach
        </nav>
        <details class="search-disclosure owner-search-disclosure" @if($errors->any()) open @endif><summary><x-icon name="search" size="18"/> <span>Search &amp; filters @if($ownerFilterCount)<small>({{ $ownerFilterCount }} active {{ \Illuminate\Support\Str::plural('filter', $ownerFilterCount) }})</small>@endif</span> <x-icon name="chevron-down" class="disclosure-arrow" size="17"/></summary>
        <form class="panel saved-search" method="get">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
<label>Reference<input name="reference" type="number" min="1" value="{{ $filters['reference'] ?? '' }}"></label><label>Search updates<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>@if($filters['status'] ?? null)<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif<label>Type<select name="type"><option value="">All types</option>@foreach(['announcement','promotion','update'] as $type)<option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ ucfirst($type) }}</option>@endforeach</select></label><label>Branch<select name="branch"><option value="">All branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((int) ($filters['branch'] ?? 0) === $branch->id)>{{ $branch->location->name }} · {{ $branch->address }}</option>@endforeach</select></label>@if($filters['sort'] ?? null)<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif<button class="button button-primary">Filter updates</button><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/updates') }}">Reset</a></form>
        </details>
        <div class="browse-results-tools">
            <p id="business-update-results" tabindex="-1" data-section-link-target class="field-note">{{ $updates->total() }} matching updates · {{ $counts['pending'] ?? 0 }} pending · {{ $counts['approved'] ?? 0 }} approved</p>
            <x-browse-results-sort :path="'/account/businesses/'.$item->id.'/updates'" :filters="$filters + \App\Support\LocationScope::detailParams()" :options="['newest' => 'Newest', 'oldest' => 'Oldest']"/>
        </div>
        @if($updates->contains(fn ($update) => ($canManageAll || $update->author_id === auth()->id()) && in_array($update->status, ['pending','approved','rejected'], true)))
            <details class="panel form-stack mb-4"><summary>Withdraw selected updates</summary>
                <form id="update-batch" data-review-selection data-selection-limit="10" class="form-stack mt-2" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/updates/withdraw-selected') }}">@csrf
                    <x-return-filter-fields :filters="$returnFilters"/>
                    <p class="field-note">Select up to ten updates below. This hides them from public view and preserves their history.</p>
                    <x-review-selection-status/>
                    <label class="checkbox-line"><input type="checkbox" name="confirm_withdraw" value="1" required> Confirm withdrawal</label>
                    <button class="button button-outline">Withdraw selected updates</button>
                </form>
            </details>
        @endif
        <section class="panel form-stack">
            @forelse($updates as $update)
                <article class="admin-review-card form-stack">
                    <h2>{{ $update->title }}</h2><p class="field-note">Reference #{{ $update->id }}</p><p>{{ $update->branch->location->name }} · {{ ucfirst($update->type) }} · {{ ucfirst($update->status) }}</p><p class="prose-text">{{ $update->body }}</p>
                    <x-business-update-visibility :update="$update" :business="$item" :directory-enabled="$directoryEnabled"/>
                    @if(($canManageAll || $update->author_id === auth()->id()) && in_array($update->status, ['pending','approved','rejected'], true))
                        <label class="checkbox-line"><input form="update-batch" type="checkbox" name="updates[]" value="{{ $update->id }}"> Select for withdrawal</label>
                        <input form="update-batch" type="hidden" name="versions[{{ $update->id }}]" value="{{ $update->reviewVersion() }}">
                        @if($item->status === 'active' && $update->branch->isOpen())
                            <details><summary>Edit update</summary>
                                <form method="post" class="form-stack mt-2" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/updates/'.$update->id) }}">@csrf @method('PUT')
                                    <x-return-filter-fields :filters="$returnFilters"/>
                                    <input type="hidden" name="version" value="{{ $update->reviewVersion() }}">
                                    <label>Type<select name="type">@foreach(['announcement','promotion','update'] as $type)<option value="{{ $type }}" @selected($update->type === $type)>{{ ucfirst($type) }}</option>@endforeach</select></label>
                                    <label>Title<input name="title" maxlength="140" required value="{{ $update->title }}"></label>
                                    <label>Update<textarea data-character-count name="body" required maxlength="3000" rows="5">{{ $update->body }}</textarea><small class="field-note" data-character-feedback></small></label>
                                    <x-posting-terms/>
                        <button class="button button-primary">Save revision</button>
                                </form>
                            </details>
                        @endif
                        <details><summary>Withdraw update</summary><form method="post" class="form-stack mt-2" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/updates/'.$update->id.'/withdraw') }}">@csrf<x-return-filter-fields :filters="$returnFilters"/><input type="hidden" name="version" value="{{ $update->reviewVersion() }}"><p>Remove this update from public view while retaining its history.</p><button class="button button-outline">Confirm withdrawal</button></form></details>
                    @endif
                </article>
            @empty<p>No matching updates.</p><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/updates') }}">View all updates</a>@endforelse
            {{ $updates->fragment('business-update-results')->links() }}
        </section>
    </div>
</x-layouts.site>
