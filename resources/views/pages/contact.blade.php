<?php
    $topics = ['general' => 'General feedback', 'safety' => 'Safety concern', 'community' => 'Discussion or event concern', 'business' => 'Business or job concern', 'news' => 'News correction', 'privacy' => 'Privacy or account request', 'copyright' => 'Copyright complaint', 'appeal' => 'Moderation appeal', 'accessibility' => 'Accessibility concern'];
    $requested = request()->query('topic');
    $selected = is_string($requested) && isset($topics[$requested]) ? $requested : 'general';
?>
@php($site = request()->attributes->get('site'))
<x-layouts.site title="Contact us">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><h1>Contact us</h1><p>{{ $site->name }} feedback and support.</p></div></div>
        <section class="panel form-stack">
            <form method="get" action="/contact" class="form-stack"><label>What can we help with?<select name="topic" data-quick-filter>@foreach($topics as $key => $label)<option value="{{ $key }}" @selected($key === $selected)>{{ $label }}</option>@endforeach</select></label><noscript><div><button class="button button-outline">Choose topic</button></div></noscript></form>
            @if($email)
                <h2>{{ $topics[$selected] }}</h2>
                @if($selected === 'appeal')
                    <p>Include the decision or page reference and why you want it reconsidered.</p>
                @elseif($selected === 'copyright')
                    <p>Identify the work, the exact CanadaMB page and your authority to report it. Include a way to reply.</p>
                @elseif($selected === 'privacy')
                    <p>Tell us whether this is an access, correction, deletion or other privacy request. Do not email sensitive proof of identity; we will explain any verification needed.</p>
                @else
                    <p>Include the relevant page address or record reference, a brief description and any useful non-sensitive context.</p>
                @endif
                <p class="field-note">CanadaMB aims to send an initial response within five business days.</p>
                <a class="button button-primary" href="mailto:{{ $email }}?subject={{ rawurlencode('CanadaMB: '.$topics[$selected]) }}">Open email app</a>
                <p class="field-note">{{ $email }}</p>
            @else
                <p class="notice">A public contact address is not configured yet. Contact the administrator coordinating your prelaunch testing.</p>
            @endif
            <p>Never include passwords, verification codes, payment information or unnecessary identity documents.</p>
        </section>
        <section class="panel form-stack mt-4" id="send-message" aria-labelledby="contact-message-heading">
            <h2 id="contact-message-heading">Send a message</h2>
            @if(session('contact_status'))<p class="notice" role="status">{{ session('contact_status') }}</p>@endif
            @if($formAvailable)
                <form class="form-stack" method="post" action="/contact">
                    @csrf
                    <label>Reply email
                        <input name="email" type="email" autocomplete="email" maxlength="254" required
                            value="{{ is_string(old('email')) ? old('email') : '' }}" @error('email') aria-invalid="true" aria-describedby="contact-email-error" @enderror>
                    </label>
                    @error('email')<p class="field-error" id="contact-email-error">{{ $message }}</p>@enderror
                    <label>Message
                        <textarea name="message" rows="6" maxlength="3000" required @error('message') aria-invalid="true" aria-describedby="contact-message-error" @enderror>{{ is_string(old('message')) ? old('message') : '' }}</textarea>
                    </label>
                    @error('message')<p class="field-error" id="contact-message-error">{{ $message }}</p>@enderror
                    <x-turnstile action="contact" />
                    <div><button class="button button-primary" type="submit">Send message</button></div>
                </form>
            @else
                @if(is_string(old('message')))<p class="notice">Your message is still here so you can copy it.</p><textarea aria-label="Your message" readonly>{{ old('message') }}</textarea>@endif
                <p>The online form is currently unavailable. {{ $email ? 'You can use the email link above.' : 'Contact the administrator coordinating your prelaunch testing.' }}</p>
            @endif
        </section>
        <section class="panel form-stack mt-4"><h2>Other ways to get help</h2><p>For a Marketplace concern, report the listing directly. For unwanted private messages, block the member from the conversation options.</p><div class="inline-actions"><a class="text-link" href="/safety">Safety guidance</a><a class="text-link" href="/privacy-overview">Account privacy</a></div></section>
    </div>
</x-layouts.site>
