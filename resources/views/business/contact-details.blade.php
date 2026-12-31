@php
    $hours = \App\Support\BusinessHours::display($contact['hours']);
    $phone = trim($contact['phone'] ?? '');
    $phoneDigits = preg_replace('/[^0-9]/', '', $phone);
    $dialable = preg_match('/^\+?[0-9().\s-]+$/D', $phone) && strlen($phoneDigits) >= 7 && strlen($phoneDigits) <= 15;
@endphp
<div class="business-contact-row">
    <x-icon name="clock" size="20"/>
    <div class="business-hours">
        <h3>Hours</h3>
        @if($hours['days'])
            <dl>
                @foreach($hours['days'] as $day => $intervals)
                    <div><dt>{{ $day }}</dt><dd>{{ implode(' · ', $intervals) }}</dd></div>
                @endforeach
            </dl>
        @endif
        @foreach($hours['notes'] as $note)<p class="whitespace-pre-line">{{ $note }}</p>@endforeach
        @if(!$hours['days'] && !$hours['notes'])<p class="field-note">Unavailable</p>@endif
    </div>
</div>
@if(filled($contact['website']))<a class="button button-primary" href="{{ $contact['website'] }}" rel="nofollow ugc">Visit website</a>@endif
@if($dialable)
    <a class="button button-outline" href="tel:{{ str_starts_with($phone, '+') ? '+' : '' }}{{ $phoneDigits }}">Call {{ $phone }}</a>
@elseif($phone !== '')
    <p>{{ $phone }}</p>
@endif
@if(filled($contact['public_email']))<a class="button button-outline" href="mailto:{{ $contact['public_email'] }}">Email business</a>@endif
