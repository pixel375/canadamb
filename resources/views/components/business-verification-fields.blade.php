@props(['newProfile' => false])
<fieldset class="form-stack">
    <legend>Business verification</legend>
    <label>Contact person<input name="contact_name" required maxlength="180" value="{{ old('contact_name') }}"></label>
    <label>Position or relationship to the business<input name="contact_role" required maxlength="120" value="{{ old('contact_role') }}"></label>
    @if($newProfile)
        <label>Private business email<input type="email" name="business_email" required maxlength="254" value="{{ old('business_email') }}"></label>
        <label>How can we confirm your authority?<textarea data-character-count name="authority_evidence" required minlength="30" maxlength="2400" rows="3">{{ old('authority_evidence') }}</textarea><small class="field-note" data-character-feedback></small></label>
    @endif
    <label class="checkbox-line"><input type="checkbox" name="authority_declaration" value="1" required @checked(old('authority_declaration'))> I am authorized to manage this business profile.</label>
    <p class="field-note">Verification details are private. Your login email stays the same.</p>
</fieldset>
