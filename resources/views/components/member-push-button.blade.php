@if(\App\Support\OneSignalActivity::eligible(request()->attributes->get('site'), auth()->user()))
    <span class="member-push-control" data-member-push-control aria-busy="true">
        <button type="button" class="member-push-toggle" role="switch" data-member-push-toggle data-push-state="checking" aria-checked="false" aria-label="Notifications" title="Checking notifications" disabled><x-icon name="bell" size="18"/><span class="member-push-track" aria-hidden="true"><span></span></span><span class="sr-only" data-member-push-label>Turn on Notifications</span></button>
    </span>
@endif
