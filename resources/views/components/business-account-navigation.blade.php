@props(['current' => 'profiles'])
<nav class="section-links business-account-navigation" aria-label="Business account navigation">
    <a href="{{ \App\Support\LocationScope::detailUrl('/account/businesses') }}" @if($current === 'profiles') aria-current="page" @endif>My businesses</a>
    @if(\App\Support\BusinessAccess::enabled())
        <a href="{{ \App\Support\LocationScope::detailUrl('/account/business-access') }}" @if($current === 'access') aria-current="page" @endif>Invitations and ownership transfers</a>
    @endif
    @if(\App\Support\BusinessDisputes::enabled())
        <a href="{{ \App\Support\LocationScope::detailUrl('/account/business-disputes') }}" @if($current === 'disputes') aria-current="page" @endif>My ownership disputes</a>
    @endif
</nav>
