@php($site = request()->attributes->get('site'))
<x-layouts.site :title="$item->exists ? 'Edit listing' : 'Post a listing'">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><a class="text-link" href="{{ $returnUrl }}">My listings</a><h1>{{ $item->exists ? 'Edit listing' : 'Post a listing' }}</h1></div></div>
        @if($duplicating ?? false)<p class="notice">A new listing using your previous details. Previous photos are not copied.</p>@endif
        <x-section-links label="Listing form sections" :links="['listing-details-heading' => 'Item details', 'listing-price-heading' => 'Price', 'listing-photos-heading' => 'Photos', 'listing-location-heading' => 'Location', 'listing-submit' => 'Review and save']"/>
        <form class="listing-editor-form form-stack" @unless($item->exists) data-listing-review @endunless method="post" enctype="multipart/form-data" action="{{ $item->exists ? \App\Support\LocationScope::detailUrl('/account/listings/'.$item->id) : \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/marketplace', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}" x-data="{ category: @js(old('category', $item->category ?? '')) }">
            @csrf
            @unless($item->exists)
                @php($oldToken = old('submission_token'))
                <input type="hidden" name="submission_token" value="{{ is_string($oldToken) && \Illuminate\Support\Str::isUuid($oldToken) ? $oldToken : (string) \Illuminate\Support\Str::uuid() }}">
            @endunless
            @foreach($returnFilters as $key => $value)
                <input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">
            @endforeach
            @unless($item->exists)<x-shared-publication-note/><p class="field-note">Listings last 30 days. Renewals last 7 days.</p>@endunless
            @if($item->exists)@method('PUT')<input type="hidden" name="version" value="{{ old('version', $item->reviewVersion()) }}">@endif
            <section class="panel form-stack listing-editor-section" aria-labelledby="listing-details-heading">
                <h2 id="listing-details-heading" tabindex="-1" class="section-link-target">Item details</h2>
            <label>Title<input name="title" value="{{ old('title', $item->title) }}" required maxlength="120" placeholder="e.g. Solid oak dining table"></label>
            <label>Description<textarea data-character-count name="description" rows="5" required maxlength="5000" placeholder="Describe your item and anything a buyer should know.">{{ old('description', $item->description) }}</textarea><small class="field-note" data-character-feedback></small></label>
            <div class="form-grid">
                <label>Category<select name="category" x-model="category" required><option value="">Choose a subcategory</option>
                    @foreach(\App\Support\MarketplaceCategories::grouped($categories->all()) as $group)
                        <optgroup label="{{ $group['name'] }}">
                            @foreach($group['available'] as $key => $label)<option value="{{ $key }}" @selected(old('category', $item->category) === $key)>{{ $label }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select></label>
                <label>Condition (optional)<select name="condition"><option value="" @selected(blank(old('condition', $item->condition)))>Not applicable / not specified</option>@foreach($conditions as $key => $label)<option value="{{ $key }}" @selected(old('condition', $item->condition) === $key)>{{ $label }}</option>@endforeach</select></label>
            </div>
            <p class="field-note" x-show="category === 'food'" style="{{ old('category', $item->category) === 'food' ? '' : 'display:none' }}">Only lawful, safe food may be listed by authorized sellers. Follow the <a href="/policies">food listing rules</a>.</p>
            @foreach($fields as $category => $attributes)
                <fieldset class="form-grid" x-show="category === @js($category)" x-bind:disabled="category !== @js($category)" @disabled(old('category', $item->category) !== $category) style="{{ old('category', $item->category) !== $category ? 'display:none' : '' }}">
                    <legend class="mb-2 font-bold">{{ $categories[$category] }} details</legend>
                    @foreach($attributes as $key => $label)
                        @php($limits = match($key) { 'year' => [1880, now()->year + 2, '1'], 'mileage', 'hours' => [0, 9999999, '1'], 'slides' => [0, 30, '1'], 'length' => [1, 200, 'any'], default => null })
                        <label>{{ $label }}<input name="details[{{ $key }}]" value="{{ old('details.'.$key, $item->getAttribute('attributes')[$key] ?? '') }}" @if($limits) type="number" min="{{ $limits[0] }}" max="{{ $limits[1] }}" step="{{ $limits[2] }}" @else type="text" maxlength="240" @endif></label>
                    @endforeach
                </fieldset>
            @endforeach
            </section>
            <section class="panel form-stack listing-editor-section" aria-labelledby="listing-price-heading">
                <h2 id="listing-price-heading" tabindex="-1" class="section-link-target">Price</h2>
            <label>Price (CAD)<input name="price" type="number" value="{{ old('price', $item->price_cents !== null ? number_format($item->price_cents / 100, 2, '.', '') : '') }}" min="0" max="9999999.99" step=".01" required><small class="field-note">Enter 0 for a free item.</small></label>
            <input type="hidden" name="negotiable" value="0"><label class="checkbox"><input type="checkbox" name="negotiable" value="1" @checked(old('negotiable', $item->negotiable))> Negotiable</label>
            </section>
            <section class="panel form-stack listing-editor-section" aria-labelledby="listing-photos-heading">
                <h2 id="listing-photos-heading" tabindex="-1" class="section-link-target">Photos</h2>
            @if($item->exists)
                <input type="hidden" name="manage_photos" value="1">
                <input type="hidden" name="photo_version" value="{{ old('photo_version', $photoVersion) }}">
                @if(old('photo_version') && old('photo_version') !== $photoVersion)
                    <p class="notice notice-error">The existing photos changed while this form was open. <a href="{{ \App\Support\LocationScope::detailUrl('/account/listings/'.$item->id.'/edit', $returnFilters ? ['return_filters' => $returnFilters] : []) }}">Reload the editor</a> before continuing.</p>
                @endif
                <div data-existing-photos>
                    <h3>Existing photos</h3>
                    <p class="field-note">First kept photo is the cover.</p>
                    <?php
                        $selection = \App\Support\RetainedPhotoSelection::forEditor($item->media, old('manage_photos') && old('photo_version') === $photoVersion, old('keep_photos'));
                    ?>
                    @if($selection['restored'])<p class="field-note">Previous photo choices restored.</p>@endif
                    <div class="listing-photo-preview" data-existing-photo-grid>
                        @foreach($selection['photos'] as $photo)
                            <figure data-existing-photo="{{ $photo->id }}" data-saved-photo-position="{{ $photo->position }}">
                                <img src="/marketplace/{{ $item->id }}/thumbnail/{{ $photo->id }}" alt="Existing listing photo {{ $loop->iteration }}" loading="lazy">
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
                </div>
            @endif
            @if(old('new_photos_selected') === '1')<p class="notice notice-error" data-photo-recovery>Choose your new photos again.</p>@endif
                @if(old('new_photos_selected') === '0')<noscript><p class="field-note">If you selected new photos, choose them again.</p></noscript>@endif
                <input type="hidden" name="new_photos_selected" value="0" data-new-photos-selected>
                <label>Add photos<input data-listing-photos aria-describedby="listing-photo-help listing-photo-feedback" data-validation-alias="photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple><small id="listing-photo-help" class="field-note">Up to 5 photos total. JPG, PNG or WebP; 4 MB and 16 megapixels each.</small></label>
            <p class="field-note" id="listing-photo-feedback" data-photo-feedback role="status" aria-live="polite"></p>
            <button type="button" class="button button-outline photo-reset" data-reset-photo-changes hidden>{{ $item->exists && $item->media->isNotEmpty() ? 'Undo photo changes' : 'Clear selected photos' }}</button>
                <div class="listing-photo-preview" data-photo-preview hidden></div>
            </section>
            <section class="panel form-stack listing-editor-section" aria-labelledby="listing-location-heading">
                <h2 id="listing-location-heading" tabindex="-1" class="section-link-target">Location</h2>
            @if($site->isNetwork())
                <x-community-location :places="$locations" :suggested-location="$suggestedLocation" :selected-id="$item->location_id" :allow-custom="!$item->exists"/>
            @else
                <label>Location<input data-listing-fixed-location value="{{ $site->location->name }}" readonly></label>
                <p class="field-note">Posting for another Manitoba location? <a href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/marketplace/new') }}">Visit CanadaMB.ca to choose your community.</a></p>
            @endif
            </section>
            @if($item->exists && old('version') && old('version') !== $item->reviewVersion())
                <p class="notice notice-error">The listing changed while this form was open. <a href="{{ \App\Support\LocationScope::detailUrl('/account/listings/'.$item->id.'/edit', $returnFilters ? ['return_filters' => $returnFilters] : []) }}">Reload the editor</a> before continuing.</p>
            @endif
            <div class="panel listing-editor-submit" id="listing-submit" tabindex="-1" data-section-link-target><x-posting-terms/>@if($item->exists)<p>Changes may require review.</p>@endif<button type="submit" class="button button-primary" @unless($item->exists) data-listing-review-trigger @endunless>{{ $item->exists ? 'Save changes' : 'Submit' }}</button></div>
            @unless($item->exists)
                <dialog class="panel listing-review-dialog" data-listing-review-dialog aria-labelledby="listing-review-heading">
                    <div class="form-stack">
                        <h2 id="listing-review-heading">Review listing</h2>
                        <h3 data-review-value="title"></h3>
                        <dl class="listing-review-facts">
                            <div><dt>Price</dt><dd data-review-value="price"></dd></div>
                            <div><dt>Category</dt><dd data-review-value="category"></dd></div>
                            <div><dt>Community</dt><dd data-review-value="community"></dd></div>
                            <div><dt>Condition</dt><dd data-review-value="condition"></dd></div>
                        </dl>
                        <p class="listing-review-description" data-review-value="description"></p>
                        <div><h3>Photos</h3><p class="field-note" data-review-value="photo-count"></p><div class="listing-photo-preview" data-review-photos hidden></div></div>
                        <p class="field-note">Your listing will be published or sent for moderation under the existing posting rules.</p>
                        <div class="listing-review-actions">
                            <button type="button" class="button button-outline" data-review-edit autofocus>Edit listing</button>
                            <button type="button" class="button button-primary" data-review-submit>Submit listing</button>
                        </div>
                    </div>
                </dialog>
            @endunless
        </form>
        <p class="editor-return"><a class="text-link" href="{{ $returnUrl }}">Back to my listings</a></p>
    </div>
</x-layouts.site>
