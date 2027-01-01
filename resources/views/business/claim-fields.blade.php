@if(\App\Support\BusinessVerification::enabled())<x-business-verification-fields/>@endif
<label>Business contact email<input type="email" name="contact_email" required maxlength="254" value="{{ old('contact_email') }}"></label>
<label>Comment<textarea data-character-count name="evidence" required minlength="30" maxlength="2400" rows="4">{{ old('evidence') }}</textarea><small class="field-note" data-character-feedback></small></label>
<x-turnstile action="business-claim" />
