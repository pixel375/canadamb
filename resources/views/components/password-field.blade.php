@props(['name', 'label', 'autocomplete' => 'current-password', 'minimum' => null, 'maximum' => null, 'fieldId' => null, 'describedBy' => null])
@php($fieldId = $fieldId ?? 'password-field-'.$name)
<div class="password-field">
    <label for="{{ $fieldId }}">{{ $label }}</label>
    <div class="password-input-wrap">
        <input id="{{ $fieldId }}" name="{{ $name }}" type="password" required autocomplete="{{ $autocomplete }}" @if($describedBy) aria-describedby="{{ $describedBy }}" @endif @if($minimum) minlength="{{ $minimum }}" @endif @if($maximum) maxlength="{{ $maximum }}" @endif>
        <button type="button" class="button button-outline password-visibility" data-password-toggle data-password-label="{{ \Illuminate\Support\Str::lower($label) }}" aria-controls="{{ $fieldId }}" aria-label="Show {{ \Illuminate\Support\Str::lower($label) }}" hidden>Show</button>
    </div>
    @error($name)<small class="field-note" role="alert">{{ $message }}</small>@enderror
</div>
