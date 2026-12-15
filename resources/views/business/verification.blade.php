<x-layouts.site :title="'Business verification | '.$item->name">
    <div class="container page-shell">
        <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id) }}">Back to business</a>
        <section class="panel form-stack">
            <h1>Business verification</h1>
            <h2>{{ $item->name }}</h2>
            @if($current)
                <div class="inline-actions"><span class="member-listing-status">Verified</span><p>Current business authority verified.</p></div>
            @elseif($pending)
                <div class="inline-actions"><span class="member-listing-status" data-status="pending">Pending</span><p>Waiting for independent review.</p></div>
                <p class="field-note">Questions? Contact support@canadamb.ca. Your login email and business management access are unchanged.</p>
                <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/verification/withdraw') }}" class="form-stack">@csrf
                    <input type="hidden" name="verification_version" value="{{ \App\Support\BusinessVerification::version($pending) }}">
                    <button class="button button-outline">Withdraw application</button>
                </form>
            @else
                <p class="field-note">No current verification or pending application.</p>
            @endif
            @if(!$current && (!$pending || $pending->profile_version !== $item->profileVersion()) && \App\Support\BusinessVerification::renewalEnabled())
                @if($pending)<p>Business details have changed. Submit a new application to replace the outdated request.</p>@endif
                <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/verification') }}" class="form-stack">@csrf
                    <input type="hidden" name="profile_version" value="{{ $item->profileVersion() }}">
                    <x-business-verification-fields :new-profile="true"/>
                    <button class="button button-primary">Request verification</button>
                </form>
            @endif
        </section>
    </div>
</x-layouts.site>
