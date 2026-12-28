@php
    $replyEmail = old('email', request()->user()?->email);
    $note = old('message');
    $topicError = $errors->has('topic') ? ' contact-topic-error' : '';
@endphp
<x-layouts.site title="Contact us">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><h1>Contact us</h1><p>Send a message to {{ $portal }} support.</p></div></div>
        <section class="panel form-stack" id="send-message">
            @if(session('contact_status'))<p class="notice" role="status">{{ session('contact_status') }}</p>@endif
            @error('contact')<p class="notice notice-error" role="alert">{{ $message }}</p>@enderror
            @unless($formAvailable)<p class="field-note">The online form is currently unavailable. {{ $email ? 'You can use the direct email link.' : 'Contact the administrator coordinating your prelaunch testing.' }}</p>@endunless
            <form class="form-stack" method="post" action="/contact" data-contact-form>
                @csrf
                <label>Topic
                    <select name="topic" required aria-describedby="contact-topic-guidance{{ $topicError }}" @error('topic') aria-invalid="true" @enderror>
                        @foreach($topics as $key => [$label, $guidance])
                            <option value="{{ $key }}" @selected($key === $selected) data-guidance="{{ $guidance }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                @error('topic')<p class="field-error" id="contact-topic-error">{{ $message }}</p>@enderror
                <p class="field-note" id="contact-topic-guidance" data-contact-guidance aria-live="polite">{{ $topics[$selected][1] }}</p>
                <label>Reply email
                    <input name="email" type="email" autocomplete="email" maxlength="254" required
                        value="{{ is_string($replyEmail) ? $replyEmail : '' }}" @error('email') aria-invalid="true" aria-describedby="contact-email-error" @enderror>
                </label>
                @error('email')<p class="field-error" id="contact-email-error">{{ $message }}</p>@enderror
                <label><span id="contact-message-label">Message</span>
                    <textarea name="message" aria-labelledby="contact-message-label" rows="6" maxlength="3000" required aria-describedby="contact-message-help @error('message') contact-message-error @enderror" @error('message') aria-invalid="true" @enderror>{{ is_string($note) ? $note : '' }}</textarea>
                </label>
                @error('message')<p class="field-error" id="contact-message-error">{{ $message }}</p>@enderror
                <p class="field-note" id="contact-message-help">Keep passwords, verification codes, payment information and sensitive documents out of your message.</p>
                <div hidden aria-hidden="true"><label>Leave this field empty<input name="contact_confirmation" tabindex="-1" autocomplete="off"></label></div>
                @error('contact_confirmation')<p class="notice notice-error" role="alert">The form could not be sent. Try again or use the direct email link.</p>@enderror
                @if($formAvailable)<x-turnstile action="contact" />@endif
                <div><button class="button button-primary" type="submit" @disabled(!$formAvailable)>Send message</button></div>
            </form>
            @if($email)
                <p class="field-note">You can also email <a class="text-link" href="mailto:{{ $email }}?subject={{ rawurlencode($portal.' — '.$topics[$selected][0]) }}" data-contact-email data-address="{{ $email }}" data-portal="{{ $portal }}">{{ $email }}</a>.</p>
            @endif
        </section>
    </div>
</x-layouts.site>
