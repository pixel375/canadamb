@props(['path', 'filters', 'pending', 'resolved'])
<nav class="message-filter-tabs report-status-tabs" aria-label="Report status">
    @foreach(['all' => 'All reports', 'pending' => $pending.' awaiting review', 'resolved' => $resolved.' completed'] as $status => $label)
        @php($params = array_filter(array_replace($filters, ['status' => $status === 'all' ? null : $status]), fn ($value) => filled($value)))
        <a href="{{ \App\Support\LocationScope::detailUrl($path, $params) }}" @if(($filters['status'] ?? 'all') === $status) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
