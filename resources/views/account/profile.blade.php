<x-layouts.site :title="$member->name.' | Member profile'">
    <div class="container page-shell">
        <div class="page-intro member-profile-heading">
            <div class="member-profile-identity"><span class="member-profile-avatar">@if($hasAvatar)<img src="/users/{{ $member->id }}/avatar" alt="" width="68" height="68" decoding="async">@else<x-icon name="person" size="30"/>@endif</span><div><p class="section-label">CanadaMB member</p><h1>{{ $member->name }}</h1>
                <p>Member since <time datetime="{{ $member->created_at->toDateString() }}">{{ $member->created_at->format('F Y') }}</time></p>
                @if($signupLocation)<p><x-icon name="pin" size="16"/> {{ $signupLocation }}, Manitoba <small class="field-note">Signup community</small></p>@endif
                @if($biography)<p class="prose-text">{{ $biography }}</p>@endif
            </div></div>
            @if(!$isOwn && auth()->user()?->hasVerifiedEmail() && \App\Support\DirectMessaging::enabled())
            <div class="inline-actions mb-3">
                @if(\App\Support\DirectMessaging::allows(auth()->user(), $member, 'member'))<a class="button button-primary" href="{{ \App\Support\LocationScope::detailUrl('/account/messages/member/'.$member->id.'/member') }}">Message member</a>@endif
                @if(\App\Support\DirectMessaging::allows(auth()->user(), $member, 'official'))<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/messages/member/'.$member->id.'/official') }}">Start official conversation</a>@endif
            </div>
        @endif
        @if($isOwn)<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/settings') }}">Edit my profile</a>@else<x-content-report-link type="profile" :target="$member->id"/>@endif
        </div>
        @if($isOwn)
            @unless($member->hasVerifiedEmail())
                <section class="panel account-verification-notice"><x-icon name="shield" size="24"/><div><h2>Verify your email to get started</h2><p>{{ config('network.prelaunch') ? 'During prelaunch, your testing administrator verifies your account.' : 'Complete email verification to post listings, join discussions and send messages.' }}</p><a class="button button-primary" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/email/verify') }}">Check verification</a></div></section>
            @endunless
            <x-account-shortcuts/>
            <details class="panel account-private-details">
                <summary>Private account details</summary>
                <p class="mt-2">{{ $member->email }} (private)</p>
                <a class="text-link mt-2" href="{{ \App\Support\LocationScope::detailUrl('/account/settings') }}">Manage account settings</a>
            </details>
        @endif
        @php($profileSections = array_filter([
            'member-agent-heading' => $agentCard ? 'Agent credentials' : null,
            'member-properties-heading' => $activeProperties && $activeProperties->isNotEmpty() ? 'Browse properties' : null,
            'member-sold-heading' => $soldProperties && $soldProperties->isNotEmpty() ? 'Sold portfolio' : null,
            'member-businesses-heading' => $businesses && $businesses->isNotEmpty() ? 'Business profiles' : null,
            'member-listings-heading' => $marketEnabled ? 'Browse listings' : null,
            'member-discussions-heading' => $discussions && $discussions->isNotEmpty() ? 'Browse discussions' : null,
        ]))
        @if(count($profileSections) > 1)                <p class="field-note">{{ $listings->total() }} matching {{ \Illuminate\Support\Str::plural('listing', $listings->total()) }}</p>
            @endif
            @if($listings->isNotEmpty())
                <div class="listing-grid">
                    @foreach($listings as $item)<x-listing-card :item="$item"/>@endforeach
                </div>
            @else
                <div class="panel"><p>{{ $listingCount ? 'No public listings match these filters.' : 'No publicly visible listings from this member in this community.' }}</p></div>
            @endif
            {{ $listings->fragment('member-listings')->links() }}
        </section>
        @endif
        @if($discussions && $discussions->isNotEmpty())
            <section class="homepage-section" aria-labelledby="member-discussions-heading">
                <div class="section-heading"><h2 id="member-discussions-heading" tabindex="-1" data-section-link-target>Discussion posts</h2></div>
                <div class="panel">
                    @foreach($discussions as $thread)<article class="item-row"><div><h3><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/community/'.$thread->id) }}">{{ $thread->title }}</a></h3><p>{{ $thread->location->name }} · {{ $thread->created_at->format('M j, Y') }}</p></div></article>@endforeach
                    {{ $discussions->fragment('member-discussions-heading')->links() }}
                </div>
            </section>
        @endif
    </div>
</x-layouts.site>
