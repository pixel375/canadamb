@props(['path', 'label', 'recipient'])
@if($recipient)
<section class="panel form-stack">
    <h2>{{ $label }}</h2>
    <details @if($errors->has('body') || $errors->has('submission')) open @endif><summary>Send a private inquiry</summary>
        <form class="form-stack mt-2" method="post" action="{{ \App\Support\LocationScope::detailUrl($path) }}">@csrf
            <input type="hidden" name="submission" value="{{ \App\Support\MessageSubmission::issue(auth()->id(), \App\Support\MessageSubmission::inquiryScope($path, (int) $recipient)) }}">
            <label>Your message<textarea data-character-count name="body" rows="4" required maxlength="2000">{{ old('body') }}</textarea><small class="field-note" data-character-feedback></small></label>
            <p class="field-note">Sent to the current business owner’s personal account. Do not include sensitive documents, payment details or identity numbers. This is not a job application.</p>
            <button class="button button-primary">Send inquiry</button>
        </form>
    </details>
</section>
@endif
