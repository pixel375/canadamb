@if(\App\Support\OneSignalActivity::eligible(request()->attributes->get('site'), auth()->user()))
    <span class="member-push-control" data-member-push-control hidden>
        <button type="button" class="compact-icon discussion-follow-toggle member-push-toggle" data-member-push-toggle aria-pressed="false" aria-label="Turn on Notifications" title="Turn on Notifications"><x-icon name="bell" size="24"/><span class="sr-only" data-member-push-label>Turn on Notifications</span></button>
    </span>
@endif
