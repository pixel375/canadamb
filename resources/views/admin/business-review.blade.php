<x-layouts.admin title="Business review">
    <div class="page-intro">
        <div><h1>Manage businesses</h1></div>
        <div class="inline-actions">
            <a class="button button-outline" href="/admin/business-ownership">Ownership lookup</a>
            @if(\Illuminate\Support\Facades\Schema::hasColumns('business_verifications', ['invalidated_at', 'profile_version']))
                <a class="button button-outline" href="/admin/business-verifications">Existing business verification</a>
            @endif
        </div>
    </div>
    <x-admin-moderation-navigation/>
    <x-query-filter-chips path="/admin/business-review" :scoped="false" :filters="$filters" :remove-together="['kind' => ['reference']]" :labels="['history' => match ($filters['history'] ?? 'pending') {'completed' => 'Completed records', 'all' => 'All records', default => null}, 'location' => $places->firstWhere('id', $filters['location'] ?? null)?->name, 'q' => 'Search: '.($filters['q'] ?? ''), 'kind' => ucfirst($filters['kind'] ?? ''), 'reference' => 'Record #'.($filters['reference'] ?? '')]"/>
    <x-saved-search-disclosure :filters="$filters" :defaults="['history' => 'pending']">
    <form method="get" action="/admin/business-review" class="panel form-stack mb-4">
        <div class="form-grid"><label>Queue<select name="history"><option value="all" @selected(($filters['history'] ?? 'pending') === 'all')>All records</option><option value="pending" @selected(($filters['history'] ?? 'pending') === 'pending')>Pending reviews</option><option value="completed" @selected($history)>Completed records</option></select></label><label>Community<select name="location"><option value="">All communities</option>@foreach($places as $place)<option value="{{ $place->id }}" @selected((int) ($filters['location'] ?? 0) === $place->id)>{{ $place->name }}</option>@endforeach</select></label><label>Search<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Business or update"></label><label>Record type<select name="kind"><option value="">All types</option>@foreach(['profiles' => 'Profiles', 'claims' => 'Claims', 'updates' => 'Updates', 'imports' => 'Imports'] as $key => $label)<option value="{{ $key }}" @selected(($filters['kind'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label><label>Record reference<input type="number" min="1" name="reference" value="{{ $filters['reference'] ?? '' }}"><small class="field-note">Choose a record type for an exact reference.</small></label></div>
        <div class="inline-actions"><button class="button button-primary">Filter reviews</button><a class="button button-outline" href="/admin/business-review">Reset</a></div>
    </form>
    </x-saved-search-disclosure>
    @php($reportLinks = \App\Support\ContentReports::enabled())
    @php($returnFilters = array_filter($filters + $pages, fn ($value) => $value !== null && $value !== ''))
    @if(empty($filters['kind']) || $filters['kind'] === 'profiles')
    <section class="panel" id="profiles" tabindex="-1" data-section-link-target>
        <h2>Profile submissions</h2>
        @forelse($businesses as $item)
            <article class="admin-review-card form-stack"><h3>{{ $item->name }}</h3><p class="field-note">Business #{{ $item->id }} · Submitted {{ $item->created_at->diffForHumans() }}</p>
                @foreach($item->locations as $branch)<p>{{ $branch->location->name }} · {{ $branch->address }}</p>@endforeach
                <p>{{ $item->description }}</p>
                @if($reportLinks)<a class="text-link" href="/admin/content-reports?type=business&amp;target_reference={{ $item->id }}">Related reports</a>@endif
                @if($item->status !== 'pending')
                    <p class="field-note">{{ ucfirst($item->status) }}</p>
                    @if($item->status === 'active')
                        <form method="post" action="/admin/business-review/{{ $item->id }}">@csrf<x-return-filter-fields :filters="$returnFilters"/><input type="hidden" name="version" value="{{ $item->profileVersion() }}"><input type="hidden" name="simple_review" value="1"><button class="button button-outline" name="decision" value="rejected">Remove from public view</button></form>
                    @endif
                @else
                    @php($ownPreview = $previewOwner && $item->members()->whereKey(auth()->id())->exists())
                    @php($verification = $ownPreview ? null : \App\Support\BusinessVerification::application($item->id, null))
                    @php($unclaimedImport = $verification === null && $item->isUnclaimedImport())
                    @if($unclaimedImport)<p class="field-note">Approve the imported directory profile. Owners can verify their ownership by submitting a claim.</p>@endif
                    @if($ownPreview)<p class="field-note">Private preview: approving your own test profile does not verify its ownership.</p>@endif
                    <x-review-decision :simple="true" :action="'/admin/business-review/'.$item->id" :version="$item->profileVersion()" :return-filters="$returnFilters" :business-verification="$verification" :requires-verification="! $ownPreview && ! $unclaimedImport && (\App\Support\BusinessVerification::enabled() || $verification !== null)"/>
                @endif
            </article>
        @empty<p>No profiles match the current review filters.</p>@endforelse
        {{ $businesses->links() }}
    </section>
    @endif
    @if(empty($filters['kind']) || $filters['kind'] === 'claims')
    <section class="panel" id="claims" tabindex="-1" data-section-link-target>
        <h2>Ownership claims</h2>
        @forelse($claims as $claim)
            <article class="admin-review-card form-stack"><div><h3>{{ $claim->name }}</h3>
                @if($claim->status !== 'pending')
                    <p class="field-note">{{ ucfirst($claim->status) }} · Claim #{{ $claim->id }}</p></div>
                @else
                <p class="field-note">Claim #{{ $claim->id }}</p><p>Account email · {{ $claim->email }}</p><p>Business contact · {{ $claim->contact_email }}</p></div>
                <p class="prose-text">{{ $claim->evidence }}</p>
                <p>Confirm ownership independently before approving.</p>
                @php($verification = \App\Support\BusinessVerification::application($claim->business_id, $claim->id))
                <x-review-decision :simple="true" :action="'/admin/business-claims/'.$claim->id" :return-filters="$returnFilters" :business-verification="$verification" :requires-verification="\App\Support\BusinessVerification::enabled() || $verification !== null"/>
                @endif
            </article>
        @empty<p>No claims match the current review filters.</p>@endforelse
        {{ $claims->links() }}
    </section>
    @endif
    @if(empty($filters['kind']) || $filters['kind'] === 'updates')
    <section class="panel" id="updates" tabindex="-1" data-section-link-target>
        <h2>Business updates</h2>
        @forelse($updates as $update)
            <article class="admin-review-card form-stack"><div><h3>{{ $update->title }}</h3><p class="field-note">Update #{{ $update->id }}</p><p>{{ $update->branch->business->name }} · {{ $update->branch->location->name }} · {{ ucfirst($update->type) }}</p></div>
                <p class="prose-text">{{ $update->body }}</p>
                @if($reportLinks)<a class="text-link" href="/admin/content-reports?type=business-update&amp;target_reference={{ $update->id }}">Related reports</a>@endif
                @if($update->status !== 'pending')
                    <p class="field-note">{{ $update->status === 'withdrawn' ? 'Deleted' : ucfirst($update->status) }}</p>
                    @if($update->status === 'approved')
                        <form method="post" action="/admin/business-updates/{{ $update->id }}">@csrf<x-return-filter-fields :filters="$returnFilters"/><input type="hidden" name="version" value="{{ $update->reviewVersion() }}"><input type="hidden" name="simple_review" value="1"><button class="button button-outline" name="decision" value="rejected">Remove from public view</button></form>
                    @endif
                @else
                    <x-review-decision :simple="true" :action="'/admin/business-updates/'.$update->id" :version="$update->reviewVersion()" :return-filters="$returnFilters"/>
                @endif
            </article>
        @empty<p>No updates match the current review filters.</p>@endforelse
        {{ $updates->links() }}
    </section>
    @endif
    @if(empty($filters['kind']) || $filters['kind'] === 'imports')
    <section class="panel table-wrap" id="imports" tabindex="-1" data-section-link-target>
        <h2>Import history</h2>
        <table><thead><tr><th>Reference</th><th>Source</th><th>Status</th><th>Added</th><th>Skipped</th><th>Detail</th></tr></thead><tbody>
            @forelse($imports as $import)
                <tr><td>#{{ $import->id }}</td><td>{{ $import->name }}</td><td>{{ ucfirst($import->status) }}</td><td>{{ $import->created }}</td><td>{{ $import->skipped }}</td><td>{{ $import->error ?? $import->created_at }}</td></tr>
            @empty<tr><td colspan="6">No business imports match the current review filters.</td></tr>@endforelse
        </tbody></table>
        {{ $imports->links() }}
    </section>
    @endif
</x-layouts.admin>
