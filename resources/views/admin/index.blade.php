<x-layouts.admin title="Network overview">
    @php
        $pendingQueues = array_values(array_filter($queues, fn ($queue) => $queue['total'] > 0));
        $emptyQueues = array_values(array_filter($queues, fn ($queue) => $queue['total'] === 0));
        $reviewable = array_sum(array_column($pendingQueues, 'count'));
        $restricted = array_sum(array_column($pendingQueues, 'restricted'));
    @endphp
    <div class="page-intro admin-dashboard-heading"><h1>Network overview</h1><div class="inline-actions"><a href="/admin/members" class="button button-outline">Find members</a><a href="/admin/communities/new" class="button button-primary"><x-icon name="plus" size="16"/> Add a community</a></div></div>
    <section class="panel admin-dashboard-queues" id="admin-queues" tabindex="-1" data-section-link-target>
        <header class="admin-dashboard-queue-heading"><h2>Moderation queues</h2><nav class="admin-dashboard-filter" aria-label="Moderation queue filter">
            <a href="/admin" @unless($attentionOnly) aria-current="page" @endunless>All queues</a>
            <a href="/admin?queue=attention" @if($attentionOnly) aria-current="page" @endif>Needs attention ({{ $attentionCount }})</a>
        </nav></header>
        <dl class="admin-queue-totals">
            <div><dt>Pending actions</dt><dd>{{ number_format($queueTotal) }}</dd></div>
            <div><dt>Reviewable</dt><dd>{{ number_format($reviewable) }}</dd></div>
            <div><dt>Awaiting other review</dt><dd>{{ number_format($restricted) }}</dd></div>
        </dl>
        @if($pendingQueues)
            <h3 class="admin-dashboard-subtitle">Pending reviews</h3>
            <div class="admin-dashboard-review-list">
                @foreach($pendingQueues as $queue)
                    <article class="admin-queue-card admin-dashboard-review">
                        <div class="admin-dashboard-review-head">
                            <span class="account-shortcut-icon"><x-icon :name="$queue['icon']" size="20"/></span>
                            <div><a class="admin-dashboard-queue-link" href="{{ $queue['url'] }}">{{ $queue['label'] }}</a>
                                @if($queue['restricted'])<span class="queue-conflict">{{ $queue['count'] }} reviewable · {{ $queue['restricted'] }} awaiting other review</span>@endif
                            </div>
                            <strong>{{ $queue['total'] }}</strong>
                        </div>
                        @if(! empty($queue['reviews']))
                            <ul class="admin-dashboard-review-links">
                                @foreach($queue['reviews'] as $review)<li><a class="text-link" href="{{ $review['url'] }}">{{ $review['title'] }}</a></li>@endforeach
                                @if($queue['count'] > count($queue['reviews']))<li><a class="text-link" href="{{ $queue['url'] }}">View all {{ $queue['label'] }}</a></li>@endif
                            </ul>
                        @endif
                    </article>
                @endforeach
            </div>
        @else
            <div class="admin-dashboard-empty"><x-icon name="check" size="24"/><div><h3>No queues need attention</h3><p>No outstanding items.</p></div></div>
        @endif
        @if($emptyQueues)
            <details class="admin-empty-queues"><summary><span>Empty queues ({{ count($emptyQueues) }})</span><x-icon name="chevron-down" size="17"/></summary>
                <div class="admin-empty-queue-list">
                    @foreach($emptyQueues as $queue)<a class="admin-queue-card admin-empty-queue" href="{{ $queue['url'] }}"><x-icon :name="$queue['icon']" size="18"/><span>{{ $queue['label'] }}</span><strong>0</strong></a>@endforeach
                </div>
            </details>
        @endif
        <p class="field-note admin-queue-note">Some reviews require an independent reviewer or approval of a related record first.</p>
    </section>
    <section class="panel admin-dashboard-network" id="admin-operating-mode" tabindex="-1" data-section-link-target>
        <div class="admin-dashboard-mode"><div><h2>Network status</h2><span><x-icon name="shield" size="16"/> {{ $prelaunch ? 'Private prelaunch' : 'Prelaunch mode disabled' }} · Configuration</span></div><a class="text-link" href="/admin/readiness">Launch readiness</a></div>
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
