<x-layouts.site :title="$item->exists ? 'Edit private property draft' : 'New private property draft'">
    @php($returnParams = $returnFilters ? ['return_filters' => $returnFilters] : [])
    @php($workspacePath = \App\Support\LocationScope::detailUrl('/account/properties', $returnFilters))
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><a class="text-link" href="{{ $workspacePath }}">Private property drafts</a><h1>{{ $item->exists ? 'Edit private property draft' : 'New private property draft' }}</h1><p>Only you and authorized reviewers can access a submitted draft.</p></div></div>
        @if($duplicating ?? false)<p class="notice">Copied property details only. Private address, legal land description, availability date, photos and review declarations are not copied. Review the information before saving a new private draft.</p>@endif
        <x-section-links label="Property form sections" :links="['property-overview-heading' => 'Overview', 'property-features-heading' => 'Features', 'property-private-heading' => 'Private information', 'property-photos-heading' => 'Photos', 'property-submit' => 'Save draft']"/>
        <form method="post" enctype="multipart/form-data" action="{{ \App\Support\LocationScope::detailUrl('/account/properties'.($item->exists ? '/'.$item->id : '')) }}" class="form-stack">@csrf
            @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
            @unless($item->exists)
                <input type="hidden" name="submission" value="{{ $errors->has('submission') ? \App\Support\PropertySubmission::issue(auth()->id(), request()->attributes->get('site')->id) : old('submission', \App\Support\PropertySubmission::issue(auth()->id(), request()->attributes->get('site')->id)) }}">
            @endunless
            @if($item->exists)
                @method('PUT')
                <input type="hidden" name="version" value="{{ old('version', $item->contentVersion()) }}">
                @if(old('version') && old('version') !== $item->contentVersion())<p class="notice notice-error">This draft changed. <a href="{{ \App\Support\LocationScope::detailUrl('/account/properties/'.$item->id.'/edit', $returnParams) }}">Reload the editor</a> before saving.</p>@endif
            @endif
            <section class="panel form-stack listing-editor-section"><h2 id="property-overview-heading" tabindex="-1" class="section-link-target">Property overview</h2>
            <label>Title<input name="title" required maxlength="140" value="{{ old('title', $item->title) }}"></label>
            <div class="form-grid">
                <label>Transaction<select name="transaction" required><option value="">Choose a transaction</option><option value="sale" @selected(old('transaction', $item->transaction ?? $suggestedTransaction) === 'sale')>For sale</option><option value="rent" @selected(old('transaction', $item->transaction ?? $suggestedTransaction) === 'rent')>For rent</option></select></label>
                <label>Property type<select name="property_type" required><option value="">Choose a property type</option>@foreach(\App\Models\PropertyListing::TYPES as $id => $label)<option value="{{ $id }}" @selected(old('property_type', $item->property_type ?? $suggestedType) === $id)>{{ $label }}</option>@endforeach</select></label>
                <label>Seller role<select name="seller_type" required><option value="">Choose a role</option>@foreach(\App\Models\PropertyListing::SELLERS as $id => $label)<option value="{{ $id }}" @selected(old('seller_type', $item->seller_type) === $id)>{{ $label }}</option>@endforeach</select></label>
            </div>
            @if(\App\Support\AgentProfiles::enabled())
                @php($agentCard = \App\Support\AgentProfiles::approvedCard(auth()->id()))
                <div data-sale-agent-profile @if(old('transaction', $item->transaction ?? $suggestedTransaction) !== 'sale') hidden @endif>
                    @if($agentCard)<p>{{ $agentCard['name'] }} · {{ $agentCard['brokerage'] }}</p><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/agent-profile') }}" target="_blank" rel="noopener">Manage agent profile</a>
                    @else<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/agent-profile') }}" target="_blank" rel="noopener">I'm a real estate agent — apply or check status</a>@endif
                </div>
            @endif
            @if(request()->attributes->get('site')->isNetwork())
                <x-community-location :places="$places" :suggested-location="$suggestedLocation" :selected-id="$item->location_id" :allow-custom="!$item->exists"/>
            @else <p>Location · {{ request()->attributes->get('site')->location->name }}</p> @endif
            <label>Price or monthly rent (CAD)<input name="price" type="number" min="0.01" max="1000000000" step="0.01" required value="{{ old('price', $item->price_cents === null ? '' : $item->price_cents / 100) }}"></label>
            </section>
            <section class="panel form-stack listing-editor-section"><h2 id="property-features-heading" tabindex="-1" class="section-link-target">Property features</h2>
            <div class="form-grid">
                <label>Bedrooms<input name="bedrooms" type="number" min="0" max="100" value="{{ old('bedrooms', $item->bedrooms) }}"></label>
                <label>Bathrooms<input name="bathrooms" type="number" min="0" max="100" step="0.5" value="{{ old('bathrooms', $item->bathrooms) }}"></label>
                <label>Floor area (sq ft)<input name="floor_area" type="number" min="0" max="10000000" value="{{ old('floor_area', $item->floor_area) }}"></label>
                <label>Acreage<input name="acreage" type="number" min="0" max="10000000" step="0.0001" value="{{ old('acreage', $item->acreage) }}"></label>
                <label>Year built<input name="year_built" type="number" min="1600" max="{{ now()->year + 5 }}" value="{{ old('year_built', $item->year_built) }}"></label>
            </div>
            <div class="form-grid">
                <label>Availability date<input name="available_on" type="date" value="{{ old('available_on', $item->available_on?->toDateString()) }}"></label>
                <label>Pets<select name="pets_allowed"><option value="">Unspecified</option><option value="1" @selected(in_array(old('pets_allowed', $item->pets_allowed), [true, '1'], true))>Pets allowed</option><option value="0" @selected(in_array(old('pets_allowed', $item->pets_allowed), [false, '0'], true))>Pets restricted</option></select></label>
            </div>
            </section>
            <section class="panel form-stack listing-editor-section"><h2 id="property-private-heading" tabindex="-1" class="section-link-target">Private information and description</h2>
            <p class="property-private-notice">Submitting this property for private review requires an authority declaration. Agent and brokerage advertising details will need independent verification before a public property listing can be considered.</p>
            <label>Private street address<input name="private_address" maxlength="240" value="{{ old('private_address', $item->private_address) }}"></label>
            <label>Private legal land description<input name="legal_land_description" maxlength="240" value="{{ old('legal_land_description', $item->legal_land_description) }}"></label>
            <label>Description<textarea data-character-count name="description" required minlength="20" maxlength="6000" rows="6">{{ old('description', $item->description) }}</textarea><small class="field-note" data-character-feedback></small></label>
            </section>
            <section class="panel form-stack listing-editor-section"><h2 id="property-photos-heading" tabindex="-1" class="section-link-target">Private photos</h2>
                @if(old('new_photos_selected') === '1')<p class="notice notice-error" data-photo-recovery>Choose your new photos again.</p>@endif
                @if(old('new_photos_selected') === '0')<noscript><p class="field-note">If you selected new photos, choose them again.</p></noscript>@endif
                <input type="hidden" name="new_photos_selected" value="0" data-new-photos-selected>
                <label>Add photos<input data-listing-photos aria-describedby="listing-photo-help listing-photo-feedback" data-photo-limit="6" data-photo-mb="5" type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp"><small id="listing-photo-help" class="field-note">Up to 6 JPEG, PNG or WebP photos, 5 MB and 16 megapixels each. Photos stay private.</small></label>
                @if($item->exists && $item->photos->isNotEmpty())
                    <input type="hidden" name="manage_photos" value="1">
                    <h3>Current photos</h3><p class="field-note">First kept photo is the cover; new photos follow.</p>
                    <?php
                        $selection = \App\Support\RetainedPhotoSelection::forEditor($item->photos, old('manage_photos') && old('version') === $item->contentVersion(), old('keep_photos'));
                    ?>
                    @if($selection['restored'])<p class="field-note">Previous photo choices restored.</p>@endif
                    <div class="listing-photo-preview" data-existing-photo-grid>
                        @foreach($selection['photos'] as $photo)
                            <figure data-existing-photo="{{ $photo->id }}" data-saved-photo-position="{{ $photo->position }}">
                                <img src="/account/properties/{{ $item->id }}/media/{{ $photo->id }}" alt="Current property photo {{ $loop->iteration }}" loading="lazy">
                                <figcaption data-existing-caption id="existing-photo-caption-{{ $photo->id }}">{{ $loop->first ? 'Cover photo' : 'Photo '.$loop->iteration }}</figcaption>
                                <label class="checkbox"><input type="checkbox" name="keep_photos[]" aria-describedby="existing-photo-caption-{{ $photo->id }}" value="{{ $photo->id }}" {{ in_array($photo->id, $selection['keep'], true) ? 'checked' : '' }}> Keep photo</label>
                                <div class="listing-photo-actions" data-existing-controls hidden>
                                    <button type="button" class="button button-outline" data-existing-cover>Make cover</button>
                                    <button type="button" class="button button-outline" data-existing-move>Move earlier</button>
                                    <button type="button" class="button button-outline" data-existing-later>Move later</button>
                                </div>
                            </figure>
                        @endforeach
                    </div>
                    <p class="field-note" data-existing-feedback role="status"></p>
                @endif
                <p class="field-note" id="listing-photo-feedback" data-photo-feedback role="status" aria-live="polite"></p><button type="button" class="button button-outline photo-reset" data-reset-photo-changes hidden>{{ $item->exists && $item->photos->isNotEmpty() ? 'Undo photo changes' : 'Clear selected photos' }}</button>
                <div class="listing-photo-preview" data-photo-preview hidden></div>
            </section>
            <div class="inline-actions" id="property-submit" tabindex="-1" data-section-link-target><button class="button button-primary">Save private draft</button><a class="text-link" href="{{ $workspacePath }}">Back to private drafts</a></div>
        </form>
    </div>
</x-layouts.site>
