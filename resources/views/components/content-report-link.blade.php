@props(['type', 'target', 'compact' => false, 'reportsEnabled' => null])
@if(auth()->check() && auth()->user()->hasVerifiedEmail() && ($reportsEnabled ?? \App\Support\ContentReports::enabled()))
    <a class="{{ $compact ? 'compact-icon' : 'text-link' }}" @if($compact) title="Report" aria-label="Report {{ $type === 'reply' ? 'reply' : 'content' }}" @endif href="{{ \App\Support\LocationScope::detailUrl('/account/report/'.$type.'/'.$target) }}">@if($compact)<x-icon name="flag" size="19"/>@else Report {{ match($type) { 'reply' => 'reply', 'profile' => 'member', 'message' => 'message', default => 'content' } }}@endif</a>
@endif
