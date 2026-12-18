@can('manage-network')
    @php
        $links = array_filter(['/admin/moderation' => 'Marketplace', '/admin/community' => 'Community', '/admin/jobs' => 'Jobs',
            '/admin/properties' => config('network.property_drafts') ? 'Properties' : null,
            '/admin/business-review' => 'Businesses', '/admin/content-reports' => \App\Support\ContentReports::enabled() ? 'Reports' : null]);
    @endphp
    <nav class="review-filter-chips admin-review-navigation" aria-label="Moderation queues">
        @foreach($links as $path => $label)
            <a class="discussion-filter-chip" href="{{ $path }}" @if(request()->is(ltrim($path, '/'))) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
@endcan
