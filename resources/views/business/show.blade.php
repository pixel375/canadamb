@php
    $reportsEnabled = auth()->check() && auth()->user()->hasVerifiedEmail() && \App\Support\ContentReports::enabled();
    // A multi-community profile identifies an organization, not one storefront.
    $structured = ['@context' => 'https://schema.org', '@type' => $multiCommunity ? 'Organization' : 'LocalBusiness', 'name' => $business->name, 'url' => $canonical];
    if (!$multiCommunity) {
        $structured['address'] = ['@type' => 'PostalAddress', 'streetAddress' => $branches->first()->address, 'addressLocality' => $branches->first()->location->name, 'addressRegion' => 'MB', 'addressCountry' => 'CA'];
    }
@endphp
<x-layouts.site :title="$business->name.' | '.($branches->pluck('location.name')->unique()->count() === 1 ? $branches->first()->location->name : 'Manitoba').' business directory'" :description="\Illuminate\Support\Str::limit($business->description ?? ($business->name.' business profile and contact information.'), 155)" :canonical="$canonical" :structured-data="$structured">
    <div class="container page-shell">
        @if($searchReturn)
            <a class="button button-outline mb-4" href="{{ $searchReturn }}">Back to search results</a>
        @endif
        <a class="text-link mb-4" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/businesses', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}"><x-icon name="building" size="16"/> Business directory</a>
        @php($profileMedia = \App\Support\BusinessMedia::approved($business->id))
        @if($cover = $profileMedia->firstWhere('kind', 'cover'))<img class="business-profile-cover" src="/businesses/{{ $business->slug }}/media/{{ $cover->id }}?size=full" alt="{{ $business->name }} cover">@endif
        <header class="panel public-business-hero">
            <span class="public-business-avatar">@if($logo = $profileMedia->firstWhere('kind', 'logo'))<img src="/businesses/{{ $business->slug }}/media/{{ $logo->id }}" alt="">@else<x-icon name="building" size="40"/>@endif</span>
            <div class="public-business-heading">
                <p class="section-label">{{ \App\Support\BusinessDirectory::CATEGORIES[$business->category] }}</p>
                <h1>{{ $business->name }}</h1>
                <p>{{ $branches->pluck('location.name')->unique()->implode(' · ') }}</p>
                @if($claimed)<p class="field-note"><x-icon name="check" size="16"/> Owner-managed profile</p>@endif
                <div class="detail-quick-actions inline-actions">
                    <a class="button button-primary" href="#business-contact">Contact business</a>
                    @if($openJobs->isNotEmpty())<a class="button button-outline" href="#business-jobs">View jobs ({{ $openJobs->count() }})</a>@endif
                    <x-content-share :url="$canonical"/>
                </div>
            </div>
            @if($managesProfile)<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$business->id) }}">Manage profile</a>@endif
        </header>
        <x-section-links label="Business profile sections" :links="array_filter(['business-about' => 'About', 'business-photos' => ($profileMedia->where('kind', 'gallery')->isNotEmpty() ? 'View photos' : null), 'business-jobs' => ($openJobs->isNotEmpty() ? 'Job opportunities' : null), 'business-updates' => ($updates->isNotEmpty() ? 'Latest updates' : null)])"/>
        <div class="public-profile-layout">
            <div class="public-profile-main">
                <section class="panel">
                    <h2 id="business-about" tabindex="-1" data-section-link-target>About this business</h2>
                    @if($business->description)<p class="prose-text">{{ $business->description }}</p>@else<p class="field-note">No description has been provided.</p>@endif
                </section>
                @if($profileMedia->where('kind', 'gallery')->isNotEmpty())<section class="panel"><h2 id="business-photos" tabindex="-1" data-section-link-target>Photos</h2><x-property-gallery viewer-label="Business photo viewer" :photos="$profileMedia->where('kind', 'gallery')->values()" :title="$business->name" :base="'/businesses/'.$business->slug.'/media'"/></section>@endif
                @if($openJobs->isNotEmpty())
                    <section class="panel"><h2 id="business-jobs" tabindex="-1" data-section-link-target>Current job opportunities</h2>
                        @foreach($openJobs as $item)<x-job-result :item="$item" :show-description="true"/>@endforeach
                    </section>
                @endif
                @if($updates->isNotEmpty())
                    <section class="panel">
                        <h2 id="business-updates" tabindex="-1" data-section-link-target>Business updates</h2>
                        @foreach($updates as $update)<article class="item-row"><div><p class="section-label">{{ ucfirst($update->type) }} · {{ $update->branch->location->name }} · {{ $update->published_at->format('M j, Y') }}</p><h3>{{ $update->title }}</h3><p class="prose-text">{{ $update->body }}</p><x-content-report-link type="business-update" :target="$update->id" :reports-enabled="$reportsEnabled"/></div></article>@endforeach
                        {{ $updates->links() }}
                    </section>
                @endif
            </div>
            <aside class="public-profile-aside">
                <section class="panel form-stack">
                    <h2 id="business-contact" tabindex="-1" data-section-link-target>Contact and locations</h2><x-content-report-link type="business" :target="$business->id" :reports-enabled="$reportsEnabled"/>
                    @if($multiCommunity && !request()->attributes->get('site')->isNetwork())<p class="field-note">Showing only branches in this community.</p>@endif
                    @foreach($branches as $branch)<div class="business-contact-row"><x-icon name="pin" size="20"/><div><h3>{{ $branch->location->name }}</h3><p>{{ $branch->address }}</p>@if($source = $sources->get($branch->source_id))<p class="field-note">Source: <a rel="nofollow ugc" href="{{ $source->url }}">{{ $source->name }}</a> · {{ $source->license }}. Imported {{ $branch->imported_at ? \Illuminate\Support\Carbon::parse($branch->imported_at)->format('M Y') : 'previously' }}; confirm current details with the business.</p>@endif</div></div>@endforeach
                    @if($business->hours)<div class="business-contact-row"><x-icon name="clock" size="20"/><div><h3>Business-wide hours and service area</h3><p class="whitespace-pre-line">{{ $business->hours }}</p></div></div>@endif
                    @if($business->website)<a class="button button-primary" href="{{ $business->website }}" rel="nofollow ugc">Visit website <x-icon name="arrow" size="16"/></a>@endif
                    @if($business->phone)
                        @php($phoneDigits = preg_replace('/[^0-9]/', '', $business->phone))
                        @if(preg_match('/^\+?[0-9().\s-]+$/D', $business->phone) && strlen($phoneDigits) >= 7 && strlen($phoneDigits) <= 15)
                            <a class="button button-outline" href="tel:{{ str_starts_with($business->phone, '+') ? '+' : '' }}{{ $phoneDigits }}">Call {{ $business->phone }}</a>
                        @else<div><strong>Phone</strong><p>{{ $business->phone }}</p></div>@endif
                    @endif
                    @if($business->public_email)<a class="button button-outline" href="mailto:{{ $business->public_email }}">Email business</a>@endif
                </section>
                @php($inquiryRecipient = $claimed && !$managesProfile && auth()->check() && auth()->user()->hasVerifiedEmail() ? \App\Support\BusinessInquirySettings::recipient($business, false) : null)
                @if($inquiryRecipient !== null)
                    <x-inquiry-form :path="'/businesses/'.$business->id.'/message'" :recipient="$inquiryRecipient" label="Message business"/>
                @endif
                @if($claimed && \App\Support\BusinessDisputes::enabled())
                    <section class="panel form-stack"><h2>Ownership concerns</h2><p class="field-note">If you believe this profile has been claimed incorrectly, request private independent review.</p>
                        @auth<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$business->slug.'/dispute') }}">Raise an ownership dispute</a>@else<a class="text-link" href="{{ request()->attributes->get('site')->isNetwork() ? '/login' : '/auth/start' }}">Sign in to request review</a>@endauth
                    </section>
                @endif
                @if(!$claimed)
                    <section class="panel form-stack">
                        <h2>Own this business?</h2><p class="field-note">Request verified management access to update this profile.</p>
                        @auth
                            <details @if($errors->any()) open @endif><summary>Request ownership</summary>
                                <form class="form-stack mt-3" method="post" action="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$business->slug.'/claim') }}">
                                    @csrf
                                    @if(\App\Support\BusinessVerification::enabled())<x-business-verification-fields/>@endif
                                    <label>Business contact email<input type="email" name="contact_email" required maxlength="254" value="{{ old('contact_email') }}"></label>
                                    <label>How can we verify ownership?<textarea data-character-count name="evidence" required minlength="30" maxlength="2400" rows="4">{{ old('evidence') }}</textarea><small class="field-note" data-character-feedback></small><small class="field-note">Describe evidence you can share with reviewers. Keep private documents and passwords out of this form.</small></label>
                                    <button class="button button-primary">Request a claim</button>
                                </form>
                            </details>
                        @else<a href="{{ request()->attributes->get('site')->isNetwork() ? '/login' : '/auth/start' }}" class="text-link">Sign in to claim this listing <x-icon name="arrow" size="16"/></a>@endauth
                    </section>
                @endif
            </aside>
        </div>
    </div>
</x-layouts.site>
