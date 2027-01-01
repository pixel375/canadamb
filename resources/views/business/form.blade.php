@php($site = request()->attributes->get('site'))
<x-layouts.site :title="$business->exists ? 'Manage '.$business->name : 'Add a business'">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><h1>{{ $business->exists ? $business->name : 'Add a business' }}</h1><a class="text-link mt-2" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses') }}">My businesses</a></div></div>
        @if($business->exists)<x-business-management-navigation :business="$business" current="profile"/>@endif
                @if($business->exists)
            <section class="panel form-stack" aria-label="Business overview" id="business-overview" tabindex="-1" data-section-link-target>
                <div class="inline-actions"><span class="member-listing-status" data-status="{{ $business->status }}">{{ ucfirst($business->status) }}</span><span class="field-note">{{ $business->status !== 'active' ? 'This profile is not currently public.' : (!$directoryEnabled ? 'The business directory is disabled on this portal.' : ($branches->contains(fn ($branch) => $branch->isOpen()) ? 'Your profile is public on this portal.' : 'Your profile is approved but has no open branches on this portal.')) }}</span></div>
                <div class="inline-actions"><a class="button button-primary" href="#profile-information">Edit profile information</a><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/team') }}">Business team and permissions</a>
                @if(\App\Support\BusinessMedia::enabled())<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/media') }}">Logo, cover and photos</a>@endif</div>
                @if(\App\Support\CommercialRecords::internalWorkspace(auth()->user()) && $business->status === 'active' && $business->members()->whereKey(auth()->id())->wherePivot('role', 'owner')->exists())<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/advertising') }}">Advertising requests</a>@endif
                @if(\App\Support\BusinessChanges::enabled() && $business->status === 'active' && $business->members()->whereKey(auth()->id())->wherePivotIn('role', ['owner', 'manager'])->exists())
                    <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/changes') }}">Manage branches and contact verification</a>
                @endif
                @if(\App\Support\BusinessInquirySettings::enabled() && $business->status === 'active' && $business->members()->whereKey(auth()->id())->wherePivot('role', 'owner')->exists())
                    @php($inquiryPreferences = \App\Support\BusinessInquirySettings::preferences($business, auth()->id()))
                    <form class="form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/inquiry-settings') }}">@csrf
                        <input type="hidden" name="version" value="{{ \App\Support\BusinessInquirySettings::version($business, auth()->id(), $inquiryPreferences) }}">
                        <h2>Private inquiries</h2><p class="field-note">New inquiries go to your account. Existing conversations stay available.</p>
                        <label>Business inquiries<select name="business_inquiries"><option value="0">Off</option><option value="1" @selected($inquiryPreferences['business_inquiries'])>On</option></select></label>
                        <label>Job inquiries<select name="job_inquiries"><option value="0">Off</option><option value="1" @selected($inquiryPreferences['job_inquiries'])>On</option></select></label>
                        <button class="button button-outline">Save inquiry preferences</button>
                    </form>
                @endif
                @if($business->status === 'active' && $business->members()->whereKey(auth()->id())->wherePivot('role', 'owner')->exists()
                    && (\App\Support\BusinessVerification::renewalEnabled() || \App\Support\BusinessVerification::pendingRenewal($business->id, auth()->id())))
                    <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/verification') }}">Business verification</a>
                @endif
        @if($business->status === 'active' && app(\App\Support\JobBoard::class)->enabled($site)
            && $business->members()->whereKey(auth()->id())->wherePivotIn('role', ['owner', 'manager'])->exists())
            <div><a href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/jobs') }}" class="button button-outline">Manage job postings</a></div>
        @endif
                <h2>Branches on this portal ({{ $branches->count() }})</h2>
                @forelse($branches as $branch)
                    <div id="business-location-{{ $branch->id }}">
                        <strong>{{ $branch->location->name }}</strong><p>{{ $branch->address }} @if(!$branch->isOpen()) · Closed @endif</p>
                        @if($canEditBranches && $branch->isOpen())
                            @php($retryLocation = $errors->any() && (int) old('location_edit') === $branch->id)
                            <details @if($retryLocation) open @endif>
                                <summary class="text-link">Edit location details</summary>
                                <form class="form-stack mt-3" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/locations/'.$branch->id) }}">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="version" value="{{ $branch->detailsVersion() }}">
                                    <input type="hidden" name="location_edit" value="{{ $branch->id }}">
                                    <label>Website<input type="url" name="website" maxlength="255" value="{{ $retryLocation ? old('website') : $branch->website }}" placeholder="Business default"></label>
                                    <label>Public email<input type="email" name="public_email" maxlength="254" value="{{ $retryLocation ? old('public_email') : $branch->public_email }}" placeholder="Business default"></label>
                                    <label>Phone<input type="tel" name="phone" maxlength="32" value="{{ $retryLocation ? old('phone') : $branch->phone }}" placeholder="Business default"></label>
                                    <label>Hours<textarea name="hours" maxlength="1000" rows="3" placeholder="Business default">{{ $retryLocation ? old('hours') : $branch->hours }}</textarea></label>
                                    <div><button class="button button-outline">Save location</button></div>
                                </form>
                            </details>
                        @endif
                    </div>
                @empty<p>No branches on this portal. Manage other locations on CanadaMB.ca.</p>@endforelse
                @if($business->status === 'active' && $directoryEnabled && $branches->contains(fn ($branch) => $branch->isOpen()))<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$business->slug) }}">View public profile</a>@endif
            </section>
        @endif
        @if(!$business->exists && $draft)
            <section class="panel form-stack" id="business-matches" tabindex="-1" data-section-link-target>
                <h2>Is this your business?</h2>
                @foreach($matchCards as $match)
                    <article class="item-row">
                        <div><h3>{{ $match['name'] }}</h3><p>{{ $match['address'] }} · {{ $match['community'] }}@if($match['closed']) · Closed @endif</p></div>
                        <div class="inline-actions">
                            @if($match['closed'])
                                <a class="button button-outline" href="{{ $match['url'] }}">Request reopening</a>
                            @elseif($match['claim'])
                                <a class="button button-outline" href="{{ $match['claim'] }}">Claim this business</a>
                            @else
                                <a class="button button-outline" href="{{ $match['url'] }}">View business</a>
                                @if($match['access'])<a class="text-link" href="{{ $match['access'] }}">Request access</a>@endif
                            @endif
                        </div>
                    </article>
                @endforeach
                @if($draft['blocked'])
                    @unless($errors->has('address'))<p class="field-note">A profile already matches this business and location.</p>@endunless
                @else
                    <div><button class="button button-outline" form="create-business" name="confirm_match" value="{{ $draft['token'] }}">This is not my business — Continue</button></div>
                @endif
            </section>
        @endif
        @php($retryProfile = !old('location_edit'))
        <form class="panel form-stack" @unless($business->exists) id="create-business" @endunless method="post" action="{{ \App\Support\LocationScope::detailUrl($business->exists ? '/account/businesses/'.$business->id : '/account/businesses') }}">
            @csrf
            @unless($business->exists)
                <input type="hidden" name="business_editor" value="1">
                <x-shared-publication-note/>
            @endunless
            <h2 id="profile-information" tabindex="-1" class="section-link-target">{{ $business->exists ? 'Profile information' : 'Business information' }}</h2>
            @if($business->exists)
                <p class="field-note">{{ $business->status === 'active' ? 'Saving profile information updates the approved profile immediately.' : 'Saving profile information does not publish this profile.' }}</p>
            @endif
            @if($business->exists)@method('PUT')<input type="hidden" name="version" value="{{ $retryProfile ? old('version', $business->profileVersion()) : $business->profileVersion() }}">
                @if($retryProfile && old('version') && old('version') !== $business->profileVersion())
                    <p class="notice notice-error" role="alert">This profile changed. <a href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id) }}#profile-information">Reload the editor</a> before saving.</p>
                @endif
            @else
                <label>Business name<input name="name" value="{{ old('name') }}" required maxlength="140"></label>
                <label>Category<select name="category" required><option value="">Choose a category</option>@foreach($categories as $key => $category)<option value="{{ $key }}" @selected(old('category') === $key)>{{ $category }}</option>@endforeach</select></label>
                <label>Public business address<input name="address" value="{{ old('address') }}" maxlength="255" required></label>
                @if($site->isNetwork())<x-community-location :places="$places" :suggested-location="$suggestedLocation" :allow-custom="true"/>
                @else
                    <label>Location<input value="{{ $site->location->name }}" readonly></label>
                    <p class="field-note">Outside this community? <a href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/account/businesses/new') }}">Choose your community on CanadaMB.ca.</a></p>
                @endif
            @endif
            @if(\App\Support\BusinessVerification::enabled() && (!$business->exists || ($business->status === 'pending' && $business->members()->whereKey(auth()->id())->wherePivot('role', 'owner')->exists() && !\App\Support\BusinessVerification::application($business->id, null))))
                <x-business-verification-fields :new-profile="true"/>
            @endif
            <label>Description<textarea data-character-count name="description" rows="5" maxlength="2500">{{ old('description', $business->description) }}</textarea><small class="field-note" data-character-feedback></small></label>
            <label>Hours<textarea name="hours" rows="3" maxlength="1000">{{ $retryProfile ? old('hours', $business->hours) : $business->hours }}</textarea></label>
            <h3 id="business-contact-heading" tabindex="-1" class="section-link-target">Public contact information</h3>
            <label>Website<input type="url" name="website" maxlength="255" value="{{ $retryProfile ? old('website', $business->website) : $business->website }}"></label>
            <p class="field-note">Only enter contact details you want to share publicly.</p>
            <label>Public contact email<input type="email" name="public_email" maxlength="254" value="{{ $retryProfile ? old('public_email', $business->public_email) : $business->public_email }}"></label>
            <label>Public phone<input type="tel" name="phone" maxlength="32" value="{{ $retryProfile ? old('phone', $business->phone) : $business->phone }}"></label>
            @unless($business->exists)<x-posting-terms/>@endunless
            @unless($business->exists)<x-turnstile action="business-create" />@endunless
            <div id="business-save" tabindex="-1" data-section-link-target><button class="button button-primary">{{ $business->exists ? 'Save profile' : (isset($draft) ? 'Check again' : 'Submit profile') }}</button></div>
        </form>
        @if($business->status === 'active' && $branches->contains(fn ($branch) => $branch->isOpen()))
            <form class="panel form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/updates') }}">@csrf
                <x-shared-publication-note/>
                <h2>Publish a business update</h2>
                <label>Branch<select name="business_location_id" required>@foreach($branches->filter(fn ($branch) => $branch->isOpen()) as $branch)<option value="{{ $branch->id }}" @selected((int) old('business_location_id') === $branch->id)>{{ $branch->location->name }} · {{ $branch->address }}</option>@endforeach</select></label>
                <label>Type<select name="type" required>@foreach(['announcement', 'promotion', 'update'] as $type)<option value="{{ $type }}" @selected(old('type') === $type)>{{ ucfirst($type) }}</option>@endforeach</select></label>
                <label>Title<input name="title" value="{{ old('title') }}" maxlength="140" required></label>
                <label>Update<textarea data-character-count name="body" rows="5" maxlength="3000" required>{{ old('body') }}</textarea><small class="field-note" data-character-feedback></small></label>
                <x-posting-terms/>
                <x-turnstile action="business-update" />
                <div><button class="button button-primary">Post update</button></div>
            </form>
        @endif
        @if($business->exists)<div class="panel" id="business-updates" tabindex="-1" data-section-link-target><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/updates') }}">Manage all business updates</a></div>@endif
        @if($business->exists && ($recentUpdates ?? collect())->isNotEmpty())
            <section class="panel mt-4"><h2>Recent business updates</h2><p class="field-note">Public visibility also depends on the profile, branch and portal availability.</p>
                @foreach($recentUpdates as $update)<article class="item-row"><div><h3>{{ $update->title }}</h3><p>{{ ucfirst($update->type) }} · {{ $update->branch->location->name }} · {{ $update->created_at->format('M j, Y') }}</p>
                    <x-business-update-visibility :update="$update" :business="$business" :directory-enabled="$directoryEnabled"/>
                    <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id.'/updates', ['reference' => $update->id]) }}">Manage update</a></div><span class="member-listing-status" data-status="{{ $update->status }}">{{ ucfirst($update->status) }}</span></article>@endforeach
            </section>
        @endif
    </div>
</x-layouts.site>
