<x-layouts.admin title="Network overview">
    @php
        $reviewable = array_sum(array_column($queues, 'count'));
        $restricted = array_sum(array_column($queues, 'restricted'));
    @endphp
    <div class="page-intro admin-dashboard-heading"><h1>Moderation inbox</h1><div class="inline-actions"><a href="/admin/members" class="button button-outline">Members</a>@can('manage-theme')<a href="/admin/publication-policy" class="button button-outline">Moderation policy</a>@endcan</div></div>
    <section class="panel admin-dashboard-network" aria-label="Content management"><h2>Manage content</h2><div class="admin-dashboard-shortcuts">
        @foreach(\App\Support\AdminNavigation::contentLinks() as [$href, $label, $icon])<a href="{{ $href }}"><x-icon :name="$icon" size="19"/>{{ $label }}</a>@endforeach
    </div></section>
    <section class="panel admin-inbox" id="admin-queues" aria-label="Moderation queues" tabindex="-1" data-section-link-target>
        <div class="admin-inbox-header"><div><h2>Pending reviews</h2><p>{{ number_format($reviewable) }} ready to review · {{ number_format($queueTotal) }} outstanding</p></div>
            <form method="get" action="/admin" class="admin-inbox-filter">
                <label for="admin-review-type" class="sr-only">Filter moderation type</label>
                <select id="admin-review-type" name="review_type" data-quick-filter>
                    <option value="">All types ({{ $reviewable }})</option>
                    @foreach($queues as $queue)@if($queue['count'] || $selected === $queue['key'])<option value="{{ $queue['key'] }}" @selected($selected === $queue['key'])>{{ $queue['label'] }} ({{ $queue['count'] }})</option>@endif @endforeach
                </select>
                <noscript><button class="button button-outline" type="submit">Filter</button></noscript>
            </form>
        </div>
        @if($errors->any())<div class="notice" role="alert">{{ $errors->first() }}</div>@endif
        <div class="admin-inbox-list">
            @forelse($inbox as $row)
                <article class="admin-inbox-row" id="review-{{ $row['kind'] }}-{{ $row['id'] }}">
                    <div class="admin-inbox-row-heading">
                        <span class="admin-inbox-icon"><x-icon :name="$row['icon']" size="20"/></span>
                        <div class="admin-inbox-copy">
                            <p>{{ $row['label'] }} · #{{ $row['id'] }}</p>
                            <h3>@if($row['live'])<a href="{{ $row['live'] }}" target="_blank" rel="noopener noreferrer">{{ $row['title'] }}</a>@else{{ $row['title'] }}@endif</h3>
                            @if($row['kind'] === 'content-reports' && $row['item'])<p>{{ \App\Models\User::whereKey($row['item']->reporter_id)->value('name') ?? 'Former member' }} reported this · {{ \App\Support\ContentReports::REASONS[$row['item']->reason] }}</p>
                            @elseif($row['kind'] === 'open-listing-reports' && $row['item'])<p>{{ \App\Models\User::whereKey($row['item']->reporter_id)->value('name') ?? 'Former member' }} reported this · {{ $row['item']->reason }}</p>
                            @elseif($row['reporter'])<p>{{ $row['reporter'] }} reported this · Incorrect ownership</p>@endif
                        </div>
                        @if(!$row['item'])
                            <a class="button button-outline admin-inbox-action" href="{{ $row['url'] }}">Review</a>
                        @endif
                    </div>
                    @if($row['item'])
                        <details class="admin-inbox-detail" @if($errors->any() && old('inbox_record') === $row['kind'].'-'.$row['id']) open @endif>
                            <summary><span>{{ $row['live'] ? 'Review report' : (in_array($row['kind'], ['content-reports','open-listing-reports'], true) ? 'Review report' : 'Review submission') }}</span><x-icon name="chevron-down" size="17"/></summary>
                            @include('admin.inbox-record', ['row' => $row])
                        </details>
                    @endif
                </article>
            @empty
                <p class="admin-inbox-empty"><x-icon name="check" size="20"/> No reviewable items match this filter.</p>
            @endforelse
        </div>
        {{ $inbox->links() }}
        @if($restricted)
            <details class="admin-inbox-secondary"><summary>Awaiting another reviewer or prerequisite ({{ $restricted }})</summary>
                @foreach($queues as $queue)@if($queue['restricted'])<div class="admin-inbox-restricted"><span>{{ $queue['label'] }}</span><span>{{ $queue['count'] }} reviewable · {{ $queue['restricted'] }} awaiting other review</span></div>@endif @endforeach
            </details>
        @endif
        <details class="admin-inbox-secondary"><summary>Browse records and completed reviews</summary>
            <div class="admin-inbox-history">
                @foreach($queues as $queue)<a href="{{ $queue['url'] }}">{{ $queue['label'] }}</a>@endforeach
            </div>
        </details>
    </section>
    <section class="panel admin-dashboard-network" id="admin-operating-mode" tabindex="-1" data-section-link-target>
        <div class="admin-dashboard-mode"><div><h2>Network status</h2><span><x-icon name="shield" size="16"/> {{ $prelaunch ? 'Private prelaunch' : 'Prelaunch mode disabled' }} · Configuration</span></div><div class="inline-actions"><a class="text-link" href="/admin/readiness">Launch readiness</a><a class="text-link" href="/admin/communities/new">Add a community</a></div></div>
        <dl class="admin-dashboard-stats">
            @foreach(['Configured portals' => $sites, 'Active in configuration' => $active, 'Supported places' => $locations, 'Accounts' => $accounts, 'Published configuration version' => $version] as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ number_format($value) }}</dd></div>
            @endforeach
        </dl>
    </section>
    @can('manage-theme')
        <section class="panel admin-dashboard-network" id="admin-settings" tabindex="-1" data-section-link-target><h2>Settings &amp; experience</h2>
            <div class="admin-dashboard-shortcuts">
                @foreach([['/admin/settings','Global settings','settings'],['/admin/theme','Theme & appearance','moon'],['/admin/local-context','Local time & weather','clock'],['/admin/publication-policy','Moderation policy','shield']] as [$href,$label,$icon])
                    <a href="{{ $href }}"><x-icon :name="$icon" size="19"/>{{ $label }}</a>
                @endforeach
            </div>
        </section>
    @endcan
    <details class="panel admin-dashboard-activity" id="admin-activity" tabindex="-1" data-section-link-target>
        <summary><h2>Recent administration activity</h2><x-icon name="chevron-down" size="18"/></summary>
        @forelse($recentAudit as $entry)<div class="item-row"><div><strong>{{ $entry->action }}</strong><p>{{ $entry->name ?? 'System' }}</p></div><time>{{ \Illuminate\Support\Carbon::parse($entry->created_at)->timezone('America/Winnipeg')->format('M j · g:i a') }}</time></div>@empty<p>No audited changes yet.</p>@endforelse
        <a class="text-link" href="/admin/audit">Audit log</a>
    </details>
</x-layouts.admin>
