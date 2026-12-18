@props(['path', 'filters'])
@php($chips = \App\Support\BrowseFilterChips::chips($path, $filters, request()->attributes->get('site')))
@if($chips)
    <nav class="inline-actions browse-filter-chips mb-3" aria-label="Remove search filters">
        @foreach($chips as $chip)
            <a class="button button-outline" href="{{ $chip['url'] }}" aria-label="Remove {{ $chip['label'] }}">{{ $chip['label'] }} <span aria-hidden="true">×</span></a>
        @endforeach
    </nav>
@endif
