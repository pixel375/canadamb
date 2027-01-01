@props(['business', 'logo' => null, 'lazy' => false])
<span class="business-logo-initials" aria-hidden="true">{{ \App\Support\BusinessMedia::initials($business->name) }}</span>
@if($logo)
    <img data-business-logo-image src="/businesses/{{ $business->slug }}/media/{{ $logo->id }}" alt="" @if($lazy) loading="lazy" decoding="async" @endif>
@endif
