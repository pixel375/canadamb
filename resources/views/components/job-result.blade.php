@props(['item', 'removable' => false, 'showDescription' => false, 'returnFilters' => [], 'distanceOrigin' => null, 'browseContext' => []])
@php($distance = \App\Support\CommunityRadius::label($distanceOrigin, $item->branch->location))
<article class="item-row"><div>
    <p class="section-label">{{ $item->branch->business->name }} · {{ $item->branch->location->name }}@if($distance) · {{ $distance }}@endif</p>
    <h2><a class="discovery-title-link" href="{{ \App\Support\LocationScope::detailUrl('/jobs/'.$item->id, $browseContext) }}">{{ $item->title }}</a></h2>
    <p>{{ \App\Support\JobBoard::TYPES[$item->employment_type] }} · {{ \App\Support\JobBoard::WORKPLACES[$item->workplace] }}@if($item->payLabel()) · {{ $item->payLabel() }} CAD @endif</p>
    @if($showDescription)
        <p class="job-result-description">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish(strip_tags($item->description ?? '')), 200) }}</p>
    @endif
    @if($item->closing_on)<p class="field-note">Apply by {{ $item->closing_on->format('M j, Y') }}</p>@endif
</div>
@if($removable)<form action="{{ \App\Support\LocationScope::detailUrl('/jobs/'.$item->id.'/save') }}" method="post">@csrf @method('DELETE')@foreach($returnFilters as $key => $value)@if(filled($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach<button class="button button-outline">Remove saved job</button></form>@endif
</article>
