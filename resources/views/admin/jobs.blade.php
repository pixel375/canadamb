<x-layouts.admin title="Job moderation">
    <div class="page-intro"><div><h1>Job moderation</h1></div></div>
    <x-admin-moderation-navigation/>
    <x-admin-queue-filters path="/admin/jobs" :filters="$filters" :counts="$counts" :statuses="['pending','approved','rejected','expired','withdrawn']" :status-labels="['withdrawn' => 'Deleted']" :places="$places" search-label="Search job title or description" reference-label="Job reference"/>
    @php($reportLinks = \App\Support\ContentReports::enabled())
    @php($returnFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '') + ($items->currentPage() > 1 ? ['page' => $items->currentPage()] : []))
    <p class="field-note seller-results-count">{{ $items->total() }} matching job postings</p>
    <section class="panel">
        @forelse($items as $item)
            <article class="admin-review-card form-stack">
                <div><span class="member-listing-status" data-status="{{ $item->status }}">{{ $item->status === 'withdrawn' ? 'Deleted' : ucfirst($item->status) }}</span><h3>@if($live = \App\Support\ContentReports::livePath('job', $item))<a class="text-link" href="{{ $live }}">{{ $item->title }}</a>@else{{ $item->title }}@endif</h3><p class="field-note">Job #{{ $item->id }} · Submitted {{ $item->created_at->diffForHumans() }}</p><p>{{ $item->branch->business->name }} · {{ $item->branch->location->name }}</p>
                    <p>{{ \App\Support\JobBoard::TYPES[$item->employment_type] }} · {{ \App\Support\JobBoard::WORKPLACES[$item->workplace] }} · Closes {{ $item->closing_on->format('M j, Y') }}@if($item->payLabel()) · {{ $item->payLabel() }}@endif</p>
                    @php($website = \App\Support\JobApplications::website($item->apply_url))
                    @php($email = \App\Support\JobApplications::email($item, $item->branch->business))
                    @if($website || $email || $item->application_messaging === true)
                        <div class="inline-actions">
                            @if($website)<a class="text-link" rel="noreferrer" href="{{ $website }}">Website</a>@endif
                            @if($email)<span>{{ $email }}</span>@endif
                            @if($item->application_messaging === true)<span>CanadaMB messaging</span>@endif
                        </div>
                    @endif
                </div>
                <p class="prose-text">{{ $item->description }}</p>
                @if($reportLinks)<a class="text-link" href="/admin/content-reports?type=job&amp;target_reference={{ $item->id }}">Related reports</a>@endif
                @if(in_array($item->status, ['pending', 'approved'], true))
                <form method="post" action="/admin/jobs/{{ $item->id }}" class="form-stack">@csrf
                    @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
                    <input type="hidden" name="version" value="{{ $item->reviewVersion() }}">
                    <input type="hidden" name="simple_review" value="1">
                    <div class="inline-actions">
                        @if($item->status === 'pending')<button class="button button-primary" name="action" value="approve">Approve</button>@endif
                        <button class="button button-outline" name="action" value="reject">{{ $item->status === 'approved' ? 'Remove from public view' : 'Reject' }}</button>
                    </div>
                </form>
                @else<p class="field-note">Historical record</p>@endif
            </article>
        @empty<p>No job postings match these filters.</p><a class="text-link" href="/admin/jobs">Reset job filters</a>@endforelse
        {{ $items->links() }}
    </section>
</x-layouts.admin>
