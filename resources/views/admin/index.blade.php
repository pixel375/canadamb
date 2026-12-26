<x-layouts.admin title="Moderation inbox">
    @php
        $reviewable = array_sum(array_column($queues, 'count'));
        $restricted = array_sum(array_column($queues, 'restricted'));
    @endphp
    <div class="page-intro admin-dashboard-heading"><h1>Moderation inbox</h1></div>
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
    </section>
    <details class="panel admin-dashboard-activity" id="admin-activity" tabindex="-1" data-section-link-target>
        <summary><h2>Recent administration activity</h2><x-icon name="chevron-down" size="18"/></summary>
        @forelse($recentAudit as $entry)<div class="item-row"><div><strong>{{ $entry->action }}</strong><p>{{ $entry->name ?? 'System' }}</p></div><time>{{ \Illuminate\Support\Carbon::parse($entry->created_at)->timezone('America/Winnipeg')->format('M j · g:i a') }}</time></div>@empty<p>No audited changes yet.</p>@endforelse
        <a class="text-link" href="/admin/audit">Audit log</a>
    </details>
</x-layouts.admin>
