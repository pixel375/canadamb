<x-layouts.site title="Notifications">
    <div class="container page-shell narrow notification-feed">
        @php($emailPreferences = \App\Support\MemberEmailPreferences::available())
        @php($hasSettings = $broadcastEnabled || $pushEnabled || $preferencesEnabled || $emailPreferences)
        <div class="notification-top @if($hasSettings) has-settings @endif">
            <div class="page-intro activity-heading"><h1>Notifications</h1><div class="activity-heading-actions"><x-member-push-button/></div></div>
            @if($hasSettings)
            <details class="notification-settings" @if($errors->any()) open @endif><summary class="compact-icon" aria-label="Notification preferences" title="Notification preferences"><x-icon name="settings" size="24"/></summary>
                @if($broadcastEnabled)
            <section class="panel form-stack">
                <h2 id="announcement-preferences" tabindex="-1" data-section-link-target>Member announcements</h2>
                
                <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/notifications/announcement-consent') }}" class="form-stack">@csrf
                    <input type="hidden" name="version" value="{{ \App\Support\BroadcastConsent::version($broadcastOptedIn) }}">
                    <label>Announcements in your notifications<select name="opted_in"><option value="0" @selected(!$broadcastOptedIn)>Do not receive announcements</option><option value="1" @selected($broadcastOptedIn)>Receive announcements</option></select></label>
                    <button class="button button-primary" aria-label="Save announcement preference">Save</button>
                </form>
            </section>
        @endif
        @if($pushEnabled)
            <section class="panel form-stack" @unless(config('onesignal.member_delivery')) data-push-devices @endunless data-public-key="{{ $pushKey ?? '' }}" data-delivery-enabled="{{ $pushDelivery ? '1' : '0' }}" data-private-test="{{ $privatePushTest ? '1' : '0' }}">
                <h2 id="device-notifications" tabindex="-1" data-section-link-target>Device notifications</h2>
                @unless(config('onesignal.member_delivery'))
                @unless($pushDelivery)<p class="field-note">{{ $privatePushTest ? 'Private test only.' : 'Delivery unavailable.' }}</p>@endunless
                <form hidden data-push-token>@csrf</form>
                <div class="form-grid" hidden data-push-controls>
                    @if($pushKey)<button type="button" class="button button-primary" data-push-register aria-label="Register this device">Enable on this device</button>@endif
                    <button type="button" class="button button-outline" data-push-unsubscribe aria-label="Unsubscribe this browser">Disable on this device</button>
                </div>
                <p role="status" data-push-status>{{ $pushKey ? 'Checking browser support…' : 'Registration unavailable on this portal.' }}</p>
                @endunless
                @forelse($pushDevices as $device)
                    <div class="item-row"><div><strong>{{ $device->site_name }}</strong><p>Registered {{ \Illuminate\Support\Carbon::parse($device->created_at)->diffForHumans() }}</p></div>
                        @if(!config('onesignal.member_delivery') && $privatePushTest && !str_starts_with($device->endpoint_hash, \App\Support\OneSignalActivity::PREFIX) && (int) $device->site_id === (int) request()->attributes->get('site')->id)
                            <form method="post" action="/account/notifications/devices/{{ $device->id }}/test">@csrf<button class="button button-outline">Send one test notification</button></form>
                        @endif
                        <form method="post" action="/account/notifications/devices/{{ $device->id }}">@csrf @method('DELETE')<button class="button button-outline">Remove</button></form>
                    </div>
                @empty<p>No registered devices.</p>@endforelse
                
            </section>
        @endif
        @if($preferencesEnabled)
            <section class="panel form-stack"><h2 id="discussion-alerts" tabindex="-1" data-section-link-target>Discussion alerts</h2>
                <form class="form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/notifications/preferences') }}">@csrf
                    <input type="hidden" name="version" value="{{ \App\Support\NotificationPreferences::version($preferences) }}">
                    <label>Discussion replies and event comments<select name="discussion_replies"><option value="1" @selected($preferences['discussion_replies'])>Notify me</option><option value="0" @selected(!$preferences['discussion_replies'])>Pause new notifications</option></select></label>
                    @if($jobSearchesEnabled)<label>Job alerts<select name="job_summary"><option value="1" @selected($preferences['job_summary'])>Show summary</option><option value="0" @selected(!$preferences['job_summary'])>Hide summary</option></select></label>@else<input type="hidden" name="job_summary" value="{{ $preferences['job_summary'] ? '1' : '0' }}">@endif
                    
                    <button class="button button-primary" aria-label="Save notification preferences">Save</button>
                </form>
            </section>
        @endif

                @if($emailPreferences)<div class="panel"><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/settings', [], '#email-notifications-heading') }}">Email preferences</a></div>@endif
            </details>
            @endif
        </div>
        <p class="field-note activity-push-status" role="status" data-member-push-status></p>
        <nav class="notification-feed-filter" aria-label="Notifications filter">
            @foreach(['all' => 'All', 'unread' => 'Unread'] as $mode => $label)
                <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/notifications', array_filter(array_replace(array_diff_key($feedFilters, ['source' => true, 'submission_view' => true, 'announcement_view' => true]), ['view' => $mode === 'unread' ? 'unread' : null]))) }}" @if($view === $mode) aria-current="page" @endif>{{ $label }}@if($mode === 'unread' && $counts['notifications']) ({{ $counts['notifications'] }})@endif</a>
            @endforeach
        </nav>
        @php($readParams = $feedFilters + (($feed?->currentPage() ?? 1) > 1 ? ['page' => $feed->currentPage()] : []))
        <div class="panel activity-panel notification-list">
            @forelse($items as $notice)
                @php($isOwner = $notice->source === 'owner')
                @php($isAnnouncement = $notice->source === 'announcement')
                @php($reportNotice = $isOwner ? \App\Support\ReportNotices::details($notice) : null)
                @php($target = $isOwner ? ($ownerDestinations[$notice->id] ?? \App\Support\OwnerNotifications::destination($notice->kind, (int) $notice->target_id)) : ($isAnnouncement ? '/account/notifications/announcements/'.$notice->id : '/community/'.$notice->thread_id.'/replies/'.$notice->target_id))
                @php($action = $isOwner ? '/account/notifications/updates/'.$notice->id.'/open' : ($isAnnouncement ? '/account/notifications/announcements/'.$notice->id.'/read' : '/account/community-notifications/'.$notice->id.'/open'))
                <article class="item-row notification-feed-item @if(!$notice->read_at) is-unread @endif">
                    @if($notice->read_at)
                        <a class="notification-feed-row" href="{{ \App\Support\OwnerNotifications::scopedDestination($target) }}">
                    @else
                        <form class="notification-feed-open" method="post" action="{{ \App\Support\LocationScope::detailUrl($action) }}">@csrf
                            @if($isAnnouncement)<input type="hidden" name="open" value="1">@endif
                            <button class="notification-feed-row" type="submit">
                    @endif
                        <span class="notification-feed-icon"><x-icon :name="$isAnnouncement ? 'bell' : ($isOwner ? 'check' : 'messages')" size="20"/></span>
                        <span class="notification-feed-copy">
                            <strong>{{ $reportNotice['text'] ?? ($isOwner ? \App\Support\OwnerNotifications::description($notice->kind, $notice->decision) : $notice->title) }}</strong>
                            @if(!$isOwner && !$isAnnouncement)<span>{{ $notice->actor_name }} {{ in_array($notice->target_id, $directReplies, true) ? 'replied to your comment.' : (in_array((int) $notice->thread_id, $eventThreads, true) ? 'commented on this event.' : 'posted a reply in this discussion.') }}</span>@endif
                            @if($isAnnouncement)<span>{{ \Illuminate\Support\Str::limit($notice->body, 160) }}</span>@endif
                            <small>{{ \Illuminate\Support\Carbon::parse($notice->created_at)->diffForHumans() }}</small>
                        </span>
                        @if(!$notice->read_at)<span class="notification-unread-dot" aria-label="Unread"></span>@endif
                    @if($notice->read_at)</a>@else</button></form>@endif
                    @if($reportNotice && $reportNotice['target'] !== $reportNotice['management'])<a class="text-link" href="{{ $reportNotice['management'] }}">{{ $reportNotice['ownership'] ? 'Review ownership report' : 'Manage reported content' }}</a>@endif
                    @if(!$notice->read_at)
                        <form class="notification-mark-read" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/notifications/read-selected') }}">
                            @csrf
                            @foreach($readParams as $key => $value)
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endforeach
                            <input type="hidden" name="notices[]" value="{{ $notice->source }}:{{ $notice->id }}">
                            <button class="compact-icon" type="submit" aria-label="Mark notification as read" title="Mark as read"><x-icon name="check" size="20"/></button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="notification-empty">{{ $source ? ($view === 'unread' ? 'No unread notifications of this type.' : 'No notifications of this type.') : ($view === 'unread' ? 'No unread notifications.' : 'No notifications yet.') }}</p>
                @if($view === 'unread')
                    <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/notifications', array_diff_key($feedFilters, ['view' => true, 'submission_view' => true, 'announcement_view' => true])) }}">View all notifications</a>
                @elseif($source)
                    <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/notifications') }}">View all notifications</a>
                @endif
            @endforelse
        </div>
        @if($feed){{ $feed->links() }}@endif
        @if($jobSearchesEnabled)
            <p class="field-note">{{ $jobAlertsEnabled ? ($matchingSearches ? $matchingSearches.' saved searches have new matches.' : 'No saved searches have new matches on this portal.') : 'Job alert summaries are hidden by your preferences.' }}</p>
        @endif
    </div>
</x-layouts.site>
