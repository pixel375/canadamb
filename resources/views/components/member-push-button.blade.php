@if(\App\Support\OneSignalActivity::eligible(request()->attributes->get('site'), auth()->user()))
    <div class="member-push-control form-stack" data-member-push-control hidden>
        <button type="button" class="button button-outline" data-member-push-toggle aria-pressed="false"><x-icon name="bell" size="18"/> <span data-member-push-label>Turn on Notifications</span></button>
        <p class="field-note">Receive new messages and activity through OneSignal. <a href="/privacy-overview">Privacy details</a>.</p>
        <p role="status" class="field-note" data-member-push-status></p>
    </div>
@endif
