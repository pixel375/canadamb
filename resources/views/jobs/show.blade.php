@php
    $type = match ($item->employment_type) {
        'full-time' => 'FULL_TIME', 'part-time' => 'PART_TIME', 'contract' => 'CONTRACTOR',
        'temporary', 'seasonal' => 'TEMPORARY', 'internship' => 'INTERN', default => 'OTHER',
    };
    $jobData = [
        '@context' => 'https://schema.org', '@type' => 'JobPosting', 'title' => $item->title,
        'description' => $item->description, 'url' => $canonical, 'datePosted' => $item->published_at->copy()->timezone('America/Winnipeg')->toDateString(),
        'validThrough' => \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $item->closing_on->toDateString(), 'America/Winnipeg')->endOfDay()->toAtomString(),
        'employmentType' => $type,
        'hiringOrganization' => ['@type' => 'Organization', 'name' => $item->branch->business->name],
        'jobLocation' => ['@type' => 'Place', 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $item->branch->location->name, 'addressRegion' => 'MB', 'addressCountry' => 'CA']],
    ];
    if ($item->pay_unit) {
        $jobData['baseSalary'] = ['@type' => 'MonetaryAmount', 'currency' => 'CAD', 'value' => [
            '@type' => 'QuantitativeValue', 'minValue' => $item->pay_min / 100, 'maxValue' => $item->pay_max / 100, 'unitText' => strtoupper($item->pay_unit),
        ]];
    }
@endphp
<x-layouts.site :seo-title-override="$item->title.' in '.$item->branch->location->name.' MB | CanadaMB Jobs'" :title="$item->title.' | Jobs in '.$item->branch->location->name" :description="\Illuminate\Support\Str::limit($item->description, 155)" :canonical="$canonical" :structured-data="$jobData">
    <div class="container page-shell">
        <x-browse-return :url="$browseReturn"/>
        <a href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/jobs', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}" class="text-link mb-4">Job board</a>
        <header class="panel public-business-hero">
            <span class="public-business-avatar"><x-icon name="briefcase" size="38"/></span>
            <div class="public-business-heading">
                <p class="section-label">{{ $item->branch->business->name }}</p>
                <h1>{{ $item->title }}</h1>
                <p>{{ $item->branch->location->name }} · Posted {{ $item->published_at->diffForHumans() }}</p>
                <p class="detail-deadline">Applications close <time datetime="{{ $item->closing_on->toDateString() }}">{{ $item->closing_on->format('M j, Y') }}</time></p>
                <div class="detail-quick-actions inline-actions">
                    @if($applicationWebsite || $applicationEmail || $applicationRecipient)<a class="button button-primary" href="#job-apply">Apply now</a>@endif
                    <x-content-share :url="$canonical"/>
                </div>
            </div>
        </header>
                <div class="public-profile-layout">
            <div class="public-profile-main">
                <section class="panel">
                    <h2 id="job-overview" tabindex="-1" data-section-link-target>Job overview</h2>
                    <dl class="job-detail-facts">
                        <div><dt>Employment type</dt><dd>{{ \App\Support\JobBoard::TYPES[$item->employment_type] }}</dd></div>
                        <div><dt>Workplace</dt><dd>{{ \App\Support\JobBoard::WORKPLACES[$item->workplace] }}</dd></div>
                        <div><dt>Pay</dt><dd>{{ $item->payLabel() ?? 'Not specified' }}</dd></div>
                        <div><dt>Location</dt><dd>{{ $item->branch->location->name }}, Manitoba</dd></div>
                    </dl>
                    <h2 class="listing-detail-subhead" id="job-description" tabindex="-1" data-section-link-target>Job description</h2><p class="prose-text">{{ $item->description }}</p>
                </section>
                @if($related->isNotEmpty())
                    <section class="panel"><h2 id="job-related" tabindex="-1" data-section-link-target>More jobs from this employer</h2>
                        @foreach($related as $other)<x-job-result :item="$other" :show-description="false" :browse-context="$browseContext"/>@endforeach
                    </section>
                @endif
            </div>
            <aside class="public-profile-aside">
                <section class="panel form-stack">
                    <h2 id="job-apply" tabindex="-1" data-section-link-target>Apply for this job</h2><x-content-report-link type="job" :target="$item->id"/>
                    @if($applicationWebsite)
                        <a href="{{ $applicationWebsite }}" rel="nofollow ugc noreferrer" class="button button-primary">Apply on the employer’s site</a>
                    @endif
                    @if($applicationEmail)
                        <a href="mailto:{{ str_replace('%40', '@', rawurlencode($applicationEmail)) }}" class="button button-outline">Apply by email</a>
                    @endif
                    @if($applicationRecipient)
                        @guest
                            <a href="{{ \App\Support\AccountReturn::signIn(request()) }}" class="button button-outline">Sign in to apply by message</a>
                        @else
                            @if(auth()->user()->hasVerifiedEmail())
                                <x-inquiry-form :path="'/jobs/'.$item->id.'/message'" :recipient="$applicationRecipient" label="Apply with CanadaMB messaging" :documents="$applicationDocuments" :inline="true"/>
                            @else
                                <a href="/account/verify-email" class="button button-outline">Verify your email to apply by message</a>
                            @endif
                        @endguest
                    @endif
                    @unless($applicationWebsite || $applicationEmail || $applicationRecipient)<p class="field-note">Applications are currently unavailable.</p>@endunless
                    <p class="field-note">Do not pay application fees or share sensitive information before verifying the employer.</p><a class="text-link" href="/contact?topic=business">Raise a concern about this job</a>
                    @auth
                        <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/jobs/'.$item->id.'/save', $browseContext) }}">@csrf @if($saved) @method('DELETE') @endif
                            <input type="hidden" name="return_to" value="job">
                            <button class="button button-outline seller-action" aria-pressed="{{ $saved ? 'true' : 'false' }}"><x-icon :name="$saved ? 'check' : 'tag'" size="17"/> {{ $saved ? 'Remove saved job' : 'Save job' }}</button>
                        </form>
                        @if($saved)<p class="field-note">Saved to your account. <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/saved-jobs') }}">View saved jobs</a></p>@endif
                    @endauth
                </section>
                @if($inquiryRecipient !== null)
                    <x-inquiry-form :path="'/jobs/'.$item->id.'/message'" :recipient="$inquiryRecipient" label="Ask about this job"/>
                @endif
                <section class="panel form-stack">
                    <h2 id="job-employer" tabindex="-1" data-section-link-target>About the employer</h2>
                    <p><strong>{{ $item->branch->business->name }}</strong></p><p>{{ $item->branch->location->name }}</p>
                    @if(app(\App\Support\BusinessDirectory::class)->enabled(request()->attributes->get('site')))
                        <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$item->branch->business->slug) }}">View business profile</a>
                    @endif
                </section>
            </aside>
        </div>
    </div>
</x-layouts.site>
