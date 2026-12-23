<x-layouts.admin title="Network overview">
    <div class="page-intro"><div><p class="section-label">Network administration</p><h1>Network overview</h1></div><div class="inline-actions"><a href="/admin/members" class="button button-outline">Find members</a><a href="/admin/communities/new" class="button button-primary"><x-icon name="plus" size="16"/> Add a community</a></div></div>
    <x-section-links label="Administration overview sections" :links="array_filter(['admin-operating-mode' => 'Operating mode', 'admin-settings' => auth()->user()->can('manage-theme') ? 'Settings' : null, 'admin-queues' => 'Moderation queues', 'admin-activity' => 'Recent activity'])"/>
    <section class="admin-overview-section" id="admin-queues" tabindex="-1" data-section-link-target><div class="section-heading"><div><h2>Moderation queues</h2><details class="field-note"><summary>About queue counts</summary>All outstanding items are counted. Reviews that require an independent reviewer or a related record to be approved first are marked separately.</details></div><span class="discussion-count">{{ number_format($queueTotal) }} pending actions</span></div>
        <nav class="inline-actions mb-4" aria-label="Moderation queue filter">
            <a class="button button-outline" href="/admin" @unless($attentionOnly) aria-current="page" @endunless>All queues</a>
            <a class="button button-outline" href="/admin?queue=attention" @if($attentionOnly) aria-current="page" @endif>Needs attention ({{ $attentionCount }})</a>
        </nav>
        @if(collect($queues)->contains(fn ($queue) => ! empty($queue['reviews'])))
            <div class="panel form-stack mb-4">
                <h3>Pending reviews</h3>
                @foreach($queues as $queue)
                    @if(! empty($queue['reviews']))
                        <div class="form-stack">
                            <strong>{{ $queue['label'] }} ({{ $queue['count'] }})</strong>
                            @foreach($queue['reviews'] as $review)
                                <a class="text-link" href="{{ $review['url'] }}">{{ $review['title'] }}</a>
                            @endforeach
                            @if($queue['count'] > count($queue['reviews']))<a class="text-link" href="{{ $queue['url'] }}">View all {{ $queue['label'] }}</a>@endif
                        </div>
                    @endif
                @endforeach
            </div>
        @endif
        <div class="admin-queue-grid">
            @forelse($queues as $queue)
                <a class="panel admin-queue-card" href="{{ $queue['url'] }}"><span class="account-shortcut-icon"><x-icon :name="$queue['icon']" size="20"/></span><div><strong>{{ $queue['total'] }}</strong><small>{{ $queue['label'] }}</small>@if($queue['restricted'])<span class="queue-conflict">{{ $queue['count'] }} reviewable · {{ $queue['restricted'] }} require a separate reviewer or related approval</span>@endif</div></a>
            @empty<div class="panel"><h3>No queues need attention</h3><p>There are no outstanding items.</p></div>@endforelse
        </div>
    </section>
    <section class="panel admin-readiness" id="admin-operating-mode" tabindex="-1" data-section-link-target>
        <div><span class="section-label">Operating mode</span><h2>{{ $prelaunch ? 'Private prelaunch' : 'Prelaunch mode disabled' }}</h2><p>{{ $prelaunch ? 'Application configuration indicates prelaunch mode is enabled. External access and infrastructure require separate verification.' : 'Review production access controls and launch readiness separately.' }}</p></div>
        <a class="button button-outline" href="/admin/readiness">Launch readiness</a><span class="admin-mode-icon"><x-icon name="shield" size="28"/></span>
    </section>
    <div class="stat-grid admin-overview-stats">
        @foreach(['Configured portals' => $sites, 'Active in configuration' => $active, 'Supported places' => $locations, 'Accounts' => $accounts, 'Published configuration version' => $version] as $label => $value)
            <div class="panel"><strong>{{ number_format($value) }}</strong><small>{{ $label }}</small></div>
        @endforeach
    </div>
    @can('manage-theme')
        <section class="admin-overview-section" id="admin-settings" tabindex="-1" data-section-link-target><div class="section-heading"><div><h2>Settings &amp; experience</h2></div></div>
            <div class="admin-settings-grid">
                @foreach([['/admin/settings','Global settings','Modules, installation and registration','settings'],['/admin/theme','Theme & appearance','Light and dark palettes, previews and rollback','moon'],['/admin/local-context','Local time & weather','Clock format and weather credentials','clock'],['/admin/publication-policy','Moderation policy','Manual review or optional auto approval','shield']] as [$href,$label,$description,$icon])
                    <a class="panel admin-settings-card" href="{{ $href }}"><x-icon :name="$icon" size="22"/><h3>{{ $label }}</h3><p>{{ $description }}</p></a>
                @endforeach
            </div>
        </section>
    @endcan
    <section class="panel admin-overview-section" id="admin-activity" tabindex="-1" data-section-link-target><div class="section-heading"><h2>Recent administration activity</h2><a class="text-link" href="/admin/audit">Audit log</a></div>
        @forelse($recentAudit as $entry)<div class="item-row"><div><strong>{{ $entry->action }}</strong><p>{{ $entry->name ?? 'System' }}</p></div><time>{{ \Illuminate\Support\Carbon::parse($entry->created_at)->timezone('America/Winnipeg')->format('M j · g:i a') }}</time></div>@empty<p>No audited changes yet.</p>@endforelse
    </section>
</x-layouts.admin>
