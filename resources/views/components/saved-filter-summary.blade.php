@props(['filters', 'kind', 'categories' => [], 'groups' => [], 'places' => []])
@php
    $labels = [
        'q' => 'Keywords', 'location' => 'Location', 'employer' => 'Employer', 'type' => 'Employment type',
        'workplace' => 'Workplace', 'pay_unit' => 'Pay period', 'minimum_pay' => 'Minimum pay',
        'category' => 'Category', 'group' => 'Category group', 'condition' => 'Condition',
        'min_price' => 'Minimum price', 'max_price' => 'Maximum price', 'radius' => 'Distance',
    ] + array_map(fn ($field) => $field['label'], \App\Support\MarketplaceDetailFilters::FIELDS);
    if ($kind === 'marketplace') {
        $labels += ['negotiable' => 'Negotiable price'];
    }
    if ($kind === 'properties') {
        $labels += ['transaction' => 'Listing type', 'property_type' => 'Property type', 'bedrooms' => 'Minimum bedrooms', 'bathrooms' => 'Minimum bathrooms', 'min_floor_area' => 'Minimum sq ft', 'min_acreage' => 'Minimum acres', 'year_min' => 'Built in or after', 'available_by' => 'Available by', 'pets' => 'Pets', 'sort' => 'Sort'];
    }
    $displayFilters = array_filter(array_intersect_key($filters, $labels), fn ($value) => $value !== null && $value !== '');
@endphp
@if(count($displayFilters))
    <ul class="field-note saved-filter-summary" aria-label="Saved filters">
        @foreach($labels as $key => $label)
            @if(array_key_exists($key, $displayFilters))
                @php
                    $value = $displayFilters[$key];
                    $display = match($key) {
                        'type' => \App\Support\JobBoard::TYPES[$value] ?? $value,
                        'workplace' => \App\Support\JobBoard::WORKPLACES[$value] ?? $value,
                        'pay_unit' => ['hour' => 'Hourly', 'year' => 'Annual'][$value] ?? $value,
                        'transaction' => ['sale' => 'For sale', 'rent' => 'For rent'][$value] ?? $value,
                        'property_type' => \App\Models\PropertyListing::TYPES[$value] ?? $value,
                        'pets' => $value === 'allowed' ? 'Pet-friendly rentals' : $value,
                        'sort' => ['price_asc' => 'Lowest price', 'price_desc' => 'Highest price', 'largest' => 'Largest floor area'][$value] ?? $value,
                        'category' => $categories[$value] ?? $value,
                        'group' => $groups[$value]['name'] ?? $value,
                        'condition' => \App\Support\Marketplace::CONDITIONS[$value] ?? $value,
                        'negotiable' => $value === 'yes' ? 'Yes' : $value,
                        'radius' => $value.' km (straight-line)',
                        'location' => $places[$value] ?? $value,
                        'min_price', 'max_price', 'minimum_pay' => '$'.number_format((float) $value, 2),
                        default => $value,
                    };
                @endphp
                <li><strong>{{ $label }}:</strong> {{ $display }}</li>
            @endif
        @endforeach
    </ul>
@else
    <p class="field-note">{{ match($kind) { 'jobs' => 'All open jobs on this portal', 'properties' => 'All public properties on this portal', default => 'All public listings on this portal' } }}</p>
@endif
