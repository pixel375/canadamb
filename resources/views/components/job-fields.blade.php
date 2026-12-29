@props(['employer', 'item' => null])
<h2 id="job-details-heading" tabindex="-1" class="section-link-target">Job details</h2>
<label>Job title<input name="title" required maxlength="140" value="{{ old('title', $item?->title) }}"></label>
<div class="form-grid">
    <label>Job type<select name="employment_type" required><option value="">Choose a type</option>@foreach(\App\Support\JobBoard::TYPES as $id => $label)<option value="{{ $id }}" @selected(old('employment_type', $item?->employment_type) === $id)>{{ $label }}</option>@endforeach</select></label>
    <label>Workplace<select name="workplace" required><option value="">Choose a workplace</option>@foreach(\App\Support\JobBoard::WORKPLACES as $id => $label)<option value="{{ $id }}" @selected(old('workplace', $item?->workplace) === $id)>{{ $label }}</option>@endforeach</select></label>
    <label>Closing date<input name="closing_on" type="date" min="{{ today('America/Winnipeg')->toDateString() }}" max="{{ today('America/Winnipeg')->addYear()->toDateString() }}" required value="{{ old('closing_on', $item?->closing_on?->toDateString()) }}"></label>
</div>
<fieldset class="form-stack" data-job-pay>
    <legend id="job-pay-heading" tabindex="-1" class="section-link-target">Pay (optional)</legend>
    <p class="field-note">For fixed pay, enter the same amount in both fields.</p>
    <div class="form-grid">
    <label>Pay period<select name="pay_unit"><option value="">Undisclosed</option><option value="hour" @selected(old('pay_unit', $item?->pay_unit) === 'hour')>Hourly</option><option value="year" @selected(old('pay_unit', $item?->pay_unit) === 'year')>Annual</option></select></label>
    <label>Minimum pay<input name="pay_min" type="number" min="0" max="10000000" step="0.01" value="{{ old('pay_min', $item?->pay_min === null ? '' : $item->pay_min / 100) }}"></label>
    <label>Maximum pay<input name="pay_max" type="number" min="0" max="10000000" step="0.01" value="{{ old('pay_max', $item?->pay_max === null ? '' : $item->pay_max / 100) }}"></label>
    </div>
</fieldset>
<label>Description<textarea data-character-count name="description" required minlength="20" maxlength="6000" rows="7">{{ old('description', $item?->description) }}</textarea><small class="field-note" data-character-feedback></small></label>
@if(\App\Support\JobApplications::enabled())
    @php
        $methods = old('application_options') ? (array) old('application_methods', []) : array_keys(array_filter([
            'messaging' => $item?->application_messaging === true,
            'email' => filled($item?->application_email),
            'website' => filled($item?->apply_url),
        ]));
        $canMessage = \App\Support\JobApplications::recipient($employer) !== null;
    @endphp
    <fieldset class="form-stack" data-job-application-methods>
        <legend id="job-application-heading" tabindex="-1" class="section-link-target">Application methods</legend>
        <input type="hidden" name="application_options" value="1">
        <label class="checkbox-line"><input type="checkbox" name="application_methods[]" value="messaging" @checked(in_array('messaging', $methods, true)) @disabled(!$canMessage && !in_array('messaging', $methods, true))> CanadaMB messaging</label>
        @unless($canMessage)<p class="field-note">Requires the business owner to accept job inquiries.</p>@endunless
        <label class="checkbox-line"><input type="checkbox" name="application_methods[]" value="email" @checked(in_array('email', $methods, true))> Email</label>
        <label data-job-application-field="email">Recruitment email<input type="email" name="application_email" maxlength="254" autocomplete="off" value="{{ old('application_email', $item?->application_email) }}"></label>
        <label class="checkbox-line"><input type="checkbox" name="application_methods[]" value="website" @checked(in_array('website', $methods, true))> Website</label>
        <label data-job-application-field="website">Application website<input type="url" name="apply_url" pattern="[Hh][Tt][Tt][Pp][Ss]://.+" maxlength="1024" value="{{ old('apply_url', $item?->apply_url) }}"></label>
    </fieldset>
@else
    <h2 id="job-application-heading" tabindex="-1" class="section-link-target">Application</h2>
    <label>Application website<input type="url" name="apply_url" pattern="[Hh][Tt][Tt][Pp][Ss]://.+" required maxlength="1024" value="{{ old('apply_url', $item?->apply_url) }}"></label>
@endif
