@props(['path', 'filters', 'defaultLabel' => 'Newest first'])
@if(isset($filters['radius']))
    @php
        $nearest = ($filters['sort'] ?? null) === 'nearest';
        $params = array_diff_key($filters, ['sort' => true, 'page' => true]);
        if (!$nearest) {
            $params['sort'] = 'nearest';
        }
    @endphp
    <p class="field-note">@if($nearest)Nearest first · @endif<a class="text-link" href="{{ $path.'?'.http_build_query(\App\Support\LocationScope::preserveAll($params)) }}">{{ $nearest ? $defaultLabel : 'Nearest first' }}</a></p>
@endif
