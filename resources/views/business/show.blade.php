@php
    $inquiryRecipient = $claimed && !$managesProfile && auth()->check() && auth()->user()->hasVerifiedEmail() ? \App\Support\BusinessInquirySettings::recipient($business, false) : null;
    $claimLocation = filter_var(request()->query('claim_location'), FILTER_VALIDATE_INT);
    $claimLocation = $branches->contains('id', $claimLocation) ? $claimLocation : null;
    $accessInquiry = $inquiryRecipient && request()->boolean('request_access') && \App\Support\BusinessAccess::enabled();
    $reportsEnabled = auth()->check() && auth()->user()->hasVerifiedEmail() && \App\Support\ContentReports::enabled();
    $category = \App\Support\BusinessDirectory::CATEGORIES[$business->category];
    $seoPlace = $multiCommunity ? 'Manitoba' : $branches->first()->location->name.' MB';
    $description = \Illuminate\Support\Str::squish(strip_tags($business->description ?? ''));
    $seoDescription = \Illuminate\Support\Str::limit($description !== '' ? $description : $business->name.' is listed under '.$category.' in '.$seoPlace.' in the CanadaMB business directory.', 155);
    $locationDetails = $branches->mapWithKeys(fn ($branch) => [$branch->id => $branch->publicDetails($business)]);
    $sharedContact = $locationDetails->uniqueStrict()->count() === 1;
    $contact = $sharedContact ? $locationDetails->first() : $business->only(\App\Models\BusinessLocation::DETAIL_FIELDS);
    $otherSources = $sources->reject(fn ($source) => \App\Support\BusinessDirectory::centralAttribution($source));
    $phone = trim($contact['phone'] ?? '');
    $phoneDigits = preg_replace('/[^0-9]/', '', $phone);
    $dialable = preg_match('/^\+?[0-9().\s-]+$/D', $phone) && strlen($phoneDigits) >= 7 && strlen($phoneDigits) <= 15;
    $profileMedia = \App\Support\BusinessMedia::approved($business->id);
    $cover = $profileMedia->firstWhere('kind', 'cover');
    $logo = $profileMedia->firstWhere('kind', 'logo');
    $sharePhoto = $cover ?? $logo;
    $shareImage = $sharePhoto ? $canonical.'/media/'.$sharePhoto->id.'?size=full' : null;

    $addresses = $branches->filter(fn ($branch) => filled($branch->address))->map(fn ($branch) => [
        '@type' => 'PostalAddress', 'streetAddress' => $branch->address, 'addressLocality' => $branch->location->name, 'addressRegion' => 'MB', 'addressCountry' => 'CA',
    ])->values();
    $singleStorefront = $business->openLocations->count() === 1 && $addresses->isNotEmpty();
    $structured = array_filter([
        '@context' => 'https://schema.org',
        '@type' => $singleStorefront ? 'LocalBusiness' : 'Organization',
        'name' => $business->name,
        'url' => $canonical,
        'description' => $seoDescription,
        'keywords' => $category,
        'telephone' => $dialable ? $phone : null,
        'email' => $contact['public_email'],
        'image' => $shareImage,
        'address' => $singleStorefront ? $addresses->first() : null,
        'location' => !$singleStorefront && $addresses->isNotEmpty() ? $addresses->all() : null,
    ]);
@endphp
<x-layouts.site :seo-title-override="$business->name.' in '.$seoPlace.' | CanadaMB Businesses'" :title="$business->name.' | '.($branches->pluck('location.name')->unique()->count() === 1 ? $branches->first()->location->name : 'Manitoba').' business directory'" :description="$seoDescription" :canonical="$canonical" :structured-data="$structured" share-kind="businesses" :share-id="$business->id" :share-alt="$business->name">
    <div class="container page-shell">
        @if($searchReturn)
            <a class="text-link mb-4" href="{{ $searchReturn }}">Back to search results</a>
        @else
            <a class="text-link mb-4" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/businesses', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}"><x-icon name="building" size="16"/> Business directory</a>
        @endif
        @if($cover)<img class="business-profile-cover" src="/businesses/{{ $business->slug }}/media/{{ $cover->id }}?size=full" alt="{{ $business->name }} cover">@endif
        <header class="panel public-business-hero">
            <span class="public-business-avatar">@if($logo)<img src="/businesses/{{ $business->slug }}/media/{{ $logo->id }}" alt="">@else<x-icon name="building" size="40"/>@endif</span>
            <div class="public-business-heading">
                <p class="section-label">{{ $category }}</p>
                <h1 class="verified-business-name">{{ $business->name }} @if($verifiedOwner)<span class="business-verified" role="img" aria-label="Verified business ownership" title="Verified business ownership"><x-icon name="check" size="20"/></span>@endif</h1>
                <p>{{ $branches->pluck('location.name')->unique()->implode(' · ') }}</p>
                <div class="detail-quick-actions inline-actions">
                    <x-content-share :url="$canonical"/>
                </div>
            </div>
            @if($managesProfile)<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id) }}">Manage profile</a>@endif
        </header>
        @if($claimable)
            <section class="panel form-stack business-claim-panel" aria-labelledby="claim-business-heading">
                <h2 id="claim-business-heading">Own this business?</h2>
                @if($pendingClaim)
                    <p>Your claim is awaiting review.</p>
                    <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses') }}">My businesses</a>
                @else
                    @if($canClaim)
                        <details @if($errors->any() || $claimLocation) open @endif>
                            <summary class="button button-primary">Claim business for free</summary>
                            <form class="form-stack mt-3" method="post" action="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$business->slug.'/claim') }}">
                                @csrf
                                @if($branches->count() > 1)
                                    <fieldset class="form-stack">
                                        <legend>Locations you own</legend>
                                        @foreach($branches as $branch)
                                            <label class="checkbox-line"><input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}"
                                                @checked(in_array((string) $branch->id, array_map('strval', (array) old('branch_ids', $claimLocation ? [$claimLocation] : [])), true))>
                                                {{ $branch->address }} · {{ $branch->location->name }}</label>
                                        @endforeach
                                    </fieldset>
                                @else
                                    <input type="hidden" name="branch_ids[]" value="{{ $branches->first()->id }}">
                                @endif
                                @if(\App\Support\BusinessVerification::enabled())<x-business-verification-fields/>@endif
                                <label>Business contact email<input type="email" name="contact_email" required maxlength="254" value="{{ old('contact_email') }}"></label>
                                <label>Comment<textarea data-character-count name="evidence" required minlength="30" maxlength="2400" rows="4">{{ old('evidence') }}</textarea><small class="field-note" data-character-feedback></small></label>
                                <x-turnstile action="business-claim" />
                                <button class="button button-primary">Claim business</button>
                            </form>
                        </details>
                    @elseif(auth()->check())
                        <a class="button button-primary" href="{{ request()->attributes->get('site')->isNetwork() ? '/email/verify' : '/account/verify-email' }}">Verify your email to claim this listing</a>
                    @else
                        <a class="button button-primary" href="{{ \App\Support\AccountReturn::signIn(request()) }}">Sign in to claim this listing</a>
                    @endif
                @endif
            </section>
        @endif
        <div class="public-profile-layout">
            <div class="public-profile-main">
                @if(filled($business->description))
                    <section class="panel"><h2 id="business-about" tabindex="-1" data-section-link-target>About this business</h2><p class="prose-text">{{ $business->description }}</p></section>
                @endif
                @if($profileMedia->where('kind', 'gallery')->isNotEmpty())<section class="panel"><h2 id="business-photos" tabindex="-1" data-section-link-target>Photos</h2><x-property-gallery viewer-label="Business photo viewer" :photos="$profileMedia->where('kind', 'gallery')->values()" :title="$business->name" :base="'/businesses/'.$business->slug.'/media'"/></section>@endif
                @if($openJobs->isNotEmpty())
                    <section class="panel"><h2 id="business-jobs" tabindex="-1" data-section-link-target>Current job opportunities</h2>
                        @foreach($openJobs as $item)<x-job-result :item="$item" :show-description="true"/>@endforeach
                    </section>
                @endif
                @if($updates->isNotEmpty())
                    <section class="business-feed">
                        <h2 id="business-updates" tabindex="-1" data-section-link-target>Business updates</h2>
                        @foreach($updates as $update)<article id="business-update-{{ $update->id }}" class="panel business-feed-post"><div><p class="section-label">{{ ucfirst($update->type) }} · {{ $update->branch->location->name }} · {{ $update->published_at->format('M j, Y') }}</p><h3>{{ $update->title }}</h3><p class="prose-text">{{ $update->body }}</p><x-content-report-link type="business-update" :target="$update->id" :reports-enabled="$reportsEnabled"/></div></article>@endforeach
                        {{ $updates->links() }}
                    </section>
                @endif
            </div>
            <aside class="public-profile-aside">
                <section class="panel form-stack">
                    <h2 id="business-contact" tabindex="-1" data-section-link-target>Contact</h2>
                    @if($multiCommunity && !request()->attributes->get('site')->isNetwork())<p class="field-note">Showing only branches in this community.</p>@endif
                    @foreach($branches as $branch)
                        <div @class(['business-branch-contact form-stack' => !$sharedContact])>
                            <div class="business-contact-row">
                                <x-icon name="pin" size="20"/>
                                <div>
                                    @if($branches->count() > 1 || blank($branch->address))<h3>{{ $branch->location->name }}</h3>@endif
                                    @if(filled($branch->address))<p>{{ $branch->address }}</p>@endif
                                </div>
                            </div>
                            @unless($sharedContact)
                                @include('business.contact-details', ['contact' => $locationDetails[$branch->id]])
                            @endunless
                        </div>
                    @endforeach
                    @if($sharedContact)@include('business.contact-details', ['contact' => $contact])@endif
                </section>
                @if($inquiryRecipient !== null)
                    <div id="business-message"><x-inquiry-form :path="'/businesses/'.$business->id.'/message'" :recipient="$inquiryRecipient" :label="$accessInquiry ? 'Request access' : 'Message business'" :expanded="true"
                        :default-message="$accessInquiry ? 'I’d like to request access to help manage this business profile.' : ''"/></div>
                @endif
                @if($reportsEnabled || ($claimed && \App\Support\BusinessDisputes::enabled()))
                    <details class="business-report"><summary>Report business</summary>
                        @if($reportsEnabled)<div class="business-report-option"><x-content-report-link type="business" :target="$business->id" :reports-enabled="$reportsEnabled"/></div>@endif
                        @if($claimed && \App\Support\BusinessDisputes::enabled())<div class="business-report-option">@auth<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$business->slug.'/dispute') }}">Report incorrect ownership</a>@else<a class="text-link" href="{{ \App\Support\AccountReturn::signIn(request()) }}">Sign in to report ownership</a>@endauth</div>@endif
                    </details>
                @endif
            </aside>
        </div>
        @if($sources->isNotEmpty())
            <p class="field-note business-attribution"><a href="/policies#business-data-sources">Directory data sources</a></p>
            @if($otherSources->isNotEmpty())
                <ul class="field-note">
                    @foreach($otherSources as $source)
                        <li><a href="{{ $source->url }}" rel="nofollow ugc">{{ $source->name }}</a> · {{ $source->license }}</li>
                    @endforeach
                </ul>
            @endif
        @endif
    </div>
</x-layouts.site>
