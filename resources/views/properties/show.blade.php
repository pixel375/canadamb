@php($path = ($review ? '/admin/properties/' : '/account/properties/').$item->id)
@php($returnFilters = $returnFilters ?? [])
@php($reviewReturnFilters = $reviewReturnFilters ?? [])
@php($reviewPath = '/admin/properties'.($reviewReturnFilters ? '?'.http_build_query($reviewReturnFilters, '', '&', PHP_QUERY_RFC3986) : ''))
@php($returnParams = $returnFilters ? ['return_filters' => $returnFilters] : [])
@php($workspacePath = \App\Support\LocationScope::detailUrl('/account/properties', $returnFilters))
<x-layouts.site :title="$item->title.' | Private property draft'">
    <div class="container page-shell property-private-detail">
        <a class="text-link mb-4" href="{{ $review ? $reviewPath : $workspacePath }}">Back to {{ $review ? 'private reviews' : 'property drafts' }}</a>
        <article class="panel">
            <p class="section-label">Private draft · {{ $item->location->name }}</p>
            <h1>{{ $item->title }}</h1>
            <p>{{ $item->transaction === 'rent' ? 'For rent' : 'For sale' }} · {{ \App\Models\PropertyListing::TYPES[$item->property_type] }} · {{ $item->displayPrice() }}</p>
            <p><span class="member-listing-status" data-status="{{ $item->status }}">{{ $item->status === 'withdrawn' ? 'Deleted' : ucfirst(str_replace('_', ' ', $item->status)) }}</span></p>
            @if(!$review && $item->status === 'published' && ($publication ?? null))
                <p class="field-note">{{ \Illuminate\Support\Carbon::parse($publication->expires_at)->isPast() ? 'Expired on' : 'Publication expires' }} {{ \Illuminate\Support\Carbon::parse($publication->expires_at)->format('M j, Y') }}</p>
            @endif
            <div class="property-private-notice">
                <strong>Authority and review status — private</strong>
                <p>Private address, legal description and authority records are not included in public listings. Published advertisements use a separate approved snapshot.</p>
            </div>
            @if($displayed ?? false)<p><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/real-estate/'.$item->id) }}">View listing</a></p>@endif
            @if($item->review_note)<p class="notice">{{ $item->review_note }}</p>@endif
            <p class="prose-text">{{ $item->description }}</p>
            <x-property-gallery :photos="$item->photos" :title="$item->title" :base="$path.'/media'"/>
            <dl class="job-detail-facts mt-3">
                @foreach(['bedrooms' => 'Bedrooms', 'bathrooms' => 'Bathrooms', 'floor_area' => 'Floor area (sq ft)', 'acreage' => 'Acreage', 'year_built' => 'Year built', 'private_address' => 'Street address', 'legal_land_description' => 'Legal land description'] as $field => $label)
                    @if($item->{$field} !== null)<div><dt>{{ $label }}</dt><dd>{{ $item->{$field} }}</dd></div>@endif
                @endforeach
                <div><dt>Declared seller role</dt><dd>{{ \App\Models\PropertyListing::SELLERS[$item->seller_type] }}</dd></div>
                @if($item->available_on)<div><dt>Available</dt><dd>{{ $item->available_on->format('M j, Y') }}</dd></div>@endif
                @if($item->pets_allowed !== null)<div><dt>Pets</dt><dd>{{ $item->pets_allowed ? 'Allowed' : 'Restricted' }}</dd></div>@endif
            </dl>
        </article>
        @if($review && in_array($item->status, ['published', 'sold', 'rented'], true))
            <div class="panel inline-actions">
                <x-delete-confirmation :action="$path.'/withdraw-publication'" :id="'admin-remove-property-'.$item->id" item="advertisement" :version="$item->contentVersion()">
                    <input type="hidden" name="confirm_withdraw" value="1">
                </x-delete-confirmation>
            </div>
        @endif
        @if($review && ($publicationRequest ?? null))
            <form method="post" action="{{ $path }}/publish" class="panel form-stack">@csrf
                <input type="hidden" name="version" value="{{ $item->contentVersion() }}">
                <h2>Approve advertisement for publication</h2>
                <p>The member has requested public advertising. Review the exact title, description, details and all selected photos above.</p>
                @foreach(['owner_authority_checked' => 'Independently verified owner authority and advertiser eligibility', 'seller_role_checked' => 'Verified seller role and applicable registration', 'property_details_checked' => 'Checked public copy, factual claims and fair-housing compliance', 'media_checked' => 'Checked image rights, privacy and suitability'] as $key => $label)
                    <label class="checkbox-line"><input type="checkbox" name="{{ $key }}" value="1" required> {{ $label }}</label>
                @endforeach
                <button class="button button-primary">Approve and publish</button>
            </form>
        @endif
        @if($review && in_array($item->status, ['submitted', 'reviewed'], true))
            <form method="post" action="{{ $path }}" class="panel form-stack">
                @csrf
                @foreach($reviewReturnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
                <input type="hidden" name="version" value="{{ $item->contentVersion() }}">
                <h2>{{ ($publicationRequest ?? null) ? 'Request changes' : ($item->status === 'submitted' ? 'Private review checklist' : 'Reopen a reviewed draft') }}</h2>
                @if($item->status === 'submitted' && ! ($publicationRequest ?? null))
                    @if($authority ?? null)
                        <p class="field-note">Current self-declaration: {{ $authority->capacity === 'owner' ? 'Owner' : 'Authorized representative' }} · {{ $authority->created_at }}. Written authority must be checked independently.</p>
                    @else
                        <p class="notice notice-error">No matching authority declaration for this revision. Request changes and ask the owner to resubmit.</p>
                    @endif
                    <fieldset class="property-review-checks">
                        <legend>Check each item before marking reviewed</legend>
                        <label><input type="checkbox" name="owner_authority_checked" value="1"> I have independently checked the owner's or authorized agent's advertising authority.</label>
                        <label><input type="checkbox" name="seller_role_checked" value="1"> I have checked the seller role and any applicable brokerage registration information.</label>
                        <label><input type="checkbox" name="property_details_checked" value="1"> I have reviewed the property details, pricing, and location.</label>
                        <label><input type="checkbox" name="media_checked" value="1"> I have reviewed the photos for suitability and privacy.</label>
                    </fieldset>
                @endif
                <label>Private review note<textarea name="note" minlength="10" maxlength="1200" required rows="4">{{ old('note') }}</textarea></label>
                <div class="inline-actions">
                    @if($item->status === 'submitted' && ($authority ?? null) && ! ($publicationRequest ?? null))
                        <button class="button button-primary" name="action" value="review">Mark privately reviewed</button>
                    @endif
                    <button class="button button-outline" name="action" value="request-changes">Request changes</button>
                </div>
            </form>
        @elseif(!$review)
            <div class="panel property-private-actions">
                <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl($path.'/duplicate', $returnParams) }}">Create similar draft</a>
                @if(in_array($item->status, ['draft', 'changes_requested'], true))
                    <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl($path.'/edit', $returnParams) }}">Edit draft</a>
                    @if(\App\Support\PropertyPublishing::enabled(request()->attributes->get('site')))
                        <form method="post" action="{{ \App\Support\LocationScope::detailUrl($path.'/publish') }}" class="form-stack property-attestation">@csrf
                            <input type="hidden" name="version" value="{{ $item->contentVersion() }}">
                            <h2>Request publication</h2>
                            <p>Review the title, description, property details and photos above. These fields may be shown on the listing. Exact private address and legal description fields remain private.</p>
                            @if(in_array($item->seller_type, ['agent', 'brokerage'], true))
                                <p class="field-note">Keep your approved agent profile and brokerage details current, and have the owner's permission to advertise. Your professional details are shown on the ad.</p>
                            @elseif($item->transaction === 'rent')
                                <p class="field-note">Confirm you have the right to rent out the property. Describe it accurately and do not discriminate against applicants.</p>
                            @else
                                <p class="field-note">Only advertise a property you have the right to sell. Do not include your private contact or address details in the ad.</p>
                            @endif
                            <label>Your authority<select name="authorization_capacity" required><option value="">Choose authority</option><option value="owner" @selected(old('authorization_capacity') === 'owner')>I own this property</option><option value="authorized-agent" @selected(old('authorization_capacity') === 'authorized-agent')>I have the owner's authorization</option></select></label>
                            @foreach(['advertising_consent' => 'I have current authority to advertise this property and consent to publication.', 'public_copy_confirmed' => 'I confirm that the public description and photos contain no private or unauthorized information.', 'advertiser_eligibility' => 'I am eligible to advertise in this capacity and the advertisement is accurate and lawful.'] as $key => $label)
                                <label class="checkbox-line"><input type="checkbox" name="{{ $key }}" value="1" @checked(old($key) === '1') required> {{ $label }}</label>
                            @endforeach
                            @if(\App\Support\DirectMessaging::enabled())
                                <p class="field-note">To let verified members contact you about this listing, allow member messages in <a class="text-link" href="/account/settings#direct-messaging-preferences">Messaging preferences</a>.</p>
                            @endif
                            <x-posting-terms />
                            <x-turnstile action="property-submit" />
                            <button class="button button-primary">Submit advertisement</button>
                        </form>
                    @else
                    <form method="post" action="{{ \App\Support\LocationScope::detailUrl($path.'/submit') }}" class="form-stack property-attestation">
                        @csrf
                        @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
                        <input type="hidden" name="version" value="{{ $item->contentVersion() }}">
                        <h2>Submit for private review</h2>
                        <p class="field-note">Declare your authority to submit the property. This declaration alone does not authorize public advertising.</p>
                        <label>Your capacity
                            <select name="authorization_capacity" required>
                                <option value="">Select your authority</option>
                                <option value="owner" @selected(old('authorization_capacity') === 'owner')>I am the property owner</option>
                                <option value="authorized-agent" @selected(old('authorization_capacity') === 'authorized-agent')>I am acting with the owner's authorization</option>
                            </select>
                        </label>
                        <label class="property-consent-check"><input type="checkbox" name="advertising_consent" value="1" @checked(old('advertising_consent') === '1') required> I confirm I have the owner's authority to submit this information for private review, and understand that public advertising requires separate consent verification and approval.</label>
                        <x-turnstile action="property-submit" />
                        <button class="button button-primary" type="submit">Submit for private review</button>
                    </form>
                    @endif
                @endif
                @if(in_array($item->status, ['submitted', 'reviewed'], true))
                    <details class="seller-remove-listing"><summary>Return to draft for editing</summary>
                        <form method="post" action="{{ \App\Support\LocationScope::detailUrl($path.'/withdraw-review') }}" class="form-stack mt-2">@csrf
                            @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
                            <input type="hidden" name="version" value="{{ $item->contentVersion() }}">
                            <p class="field-note">Your photos stay with the draft. Submit a new authority declaration when ready.</p>
                            <button class="button button-outline">Return to private draft</button>
                        </form>
                    </details>
                @endif
                @if($item->status === 'published' && ($publication ?? null) && !$publication->revoked_at && \App\Support\PropertyPublishing::revisionEnabled(request()->attributes->get('site')))
                    <details class="panel form-stack"><summary>Renew advertisement</summary>
                        <form method="post" action="{{ \App\Support\LocationScope::detailUrl($path.'/renew') }}" class="form-stack">@csrf
                            <input type="hidden" name="version" value="{{ $item->contentVersion() }}">
                            <label>Your authority<select name="authorization_capacity" required><option value="">Choose authority</option><option value="owner">I own this property</option><option value="authorized-agent">I have the owner's authorization</option></select></label>
                            @foreach(['advertising_consent' => 'I have current authority to advertise and consent to renewal.', 'public_copy_confirmed' => 'The description and photos contain no private or unauthorized information.', 'advertiser_eligibility' => 'I remain eligible to advertise and the information is accurate and lawful.'] as $key => $label)
                                <label class="checkbox-line"><input type="checkbox" name="{{ $key }}" value="1" required> {{ $label }}</label>
                            @endforeach
                            <p class="field-note">If manual moderation applies, the advertisement will be unavailable until approved.</p>
                            <x-posting-terms />
                            <button class="button button-primary">Renew advertisement</button>
                        </form>
                    </details>
                    <details class="panel form-stack"><summary>Edit advertisement</summary>
                        <form method="post" action="{{ \App\Support\LocationScope::detailUrl($path.'/reopen') }}" class="form-stack">@csrf
                            <input type="hidden" name="version" value="{{ $item->contentVersion() }}">
                            <label class="checkbox-line"><input type="checkbox" name="confirm_reopen" value="1" required> Take this advertisement offline for editing. I will submit it again when ready.</label>
                            <button class="button button-outline">Return to draft and edit</button>
                        </form>
                    </details>
                @endif
                @if($displayed ?? false)
                    @if($soldVersion ?? null)
                        <form class="form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl($path.'/sold') }}">@csrf
                            <input type="hidden" name="version" value="{{ $soldVersion }}">
                            <label class="checkbox-line"><input type="checkbox" name="confirm_sold" value="1" required> This property sold.</label>
                            <label class="checkbox-line"><input type="checkbox" name="show_sold" value="1"> I have authority to show the property type, community and sold date on my profile.</label>
                            <button class="button button-outline">Mark sold</button>
                        </form>
                    @elseif($item->transaction === 'rent' || ! in_array($item->seller_type, ['agent', 'brokerage'], true))
                        <form method="post" action="{{ \App\Support\LocationScope::detailUrl($path.'/complete') }}">@csrf
                            <input type="hidden" name="version" value="{{ $item->contentVersion() }}">
                            <button class="button button-outline">{{ $item->transaction === 'rent' ? 'Mark rented' : 'Mark sold' }}</button>
                        </form>
                    @endif
                @endif
                @if($soldPreference ?? null)
                    <section class="panel form-stack">
                        <h2>Sold property visibility</h2>
                        <p class="field-note">{{ $soldPreference->show_sold ? 'Allowed in your sold portfolio, subject to your profile privacy settings and current verification.' : 'Hidden from your sold portfolio.' }}</p>
                        @if($soldPreference->show_sold || $canShowSold)
                            <form method="post" action="{{ \App\Support\LocationScope::detailUrl($path.'/sold-visibility') }}" class="form-stack">@csrf
                                <input type="hidden" name="version" value="{{ hash('sha256', $soldPreference->generation) }}">
                                <input type="hidden" name="show_sold" value="{{ $soldPreference->show_sold ? 0 : 1 }}">
                                @unless($soldPreference->show_sold)
                                    <label class="checkbox-line"><input type="checkbox" name="authority_confirmed" value="1" required> I have authority to display the property type, community and reported sold date.</label>
                                @endunless
                                <button class="button button-outline">{{ $soldPreference->show_sold ? 'Hide from sold portfolio' : 'Show in sold portfolio' }}</button>
                            </form>
                        @endif
                    </section>
                @endif
                @if(in_array($item->status, ['published', 'sold', 'rented'], true))
                    <x-delete-confirmation :action="\App\Support\LocationScope::detailUrl($path.'/withdraw-publication')"
                        :id="'delete-property-ad-'.$item->id" item="advertisement" :version="$item->contentVersion()">
                        <input type="hidden" name="confirm_withdraw" value="1">
                    </x-delete-confirmation>
                @endif
                @if(in_array($item->status, ['draft', 'changes_requested', 'submitted', 'reviewed'], true))
                    <x-delete-confirmation :action="\App\Support\LocationScope::detailUrl($path)" method="DELETE"
                        :id="'delete-property-draft-'.$item->id" item="draft" :version="$item->contentVersion()" :filters="$returnFilters"/>
                @endif
            </div>
        @endif
    </div>
</x-layouts.site>
