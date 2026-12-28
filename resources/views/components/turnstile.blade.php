@props(['action'])

@php
    $turnstile = app(\App\Support\Turnstile::class);
    $ownerTest = $action === \App\Support\Turnstile::TEST_ACTION;
    $siteKey = $ownerTest || $turnstile->active($action) ? $turnstile->siteKey() : null;
    $ready = $siteKey !== null && ($ownerTest ? $turnstile->credentialProfile($siteKey) !== null : $turnstile->ready());
@endphp

@if($ready)
    <div data-turnstile data-turnstile-sitekey="{{ $siteKey }}" data-turnstile-action="{{ $action }}">
        <input data-turnstile-response type="hidden" name="{{ \App\Support\Turnstile::FIELD }}" autocomplete="off">
        <div data-turnstile-widget></div>
        <p data-turnstile-status class="field-note" role="status" aria-live="polite"></p>
        <noscript><p class="field-note">Enable JavaScript to complete verification and submit this form.</p></noscript>
    </div>
@elseif($siteKey !== null)
    <p class="field-note" role="status">{{ \App\Support\Turnstile::UNAVAILABLE_MESSAGE }}</p>
@endif
