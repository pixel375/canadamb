@props(['path', 'label', 'recipient', 'expanded' => false, 'inline' => false, 'documents' => false, 'defaultMessage' => ''])
@if($recipient)
    @unless($inline)<section class="panel form-stack"><h2>{{ $label }}</h2>@endunless
    <details @if($expanded || $errors->hasAny(['body', 'submission', 'document'])) open @endif>
        <summary @class(['button button-outline' => $inline])>{{ $inline ? $label : 'Send a message' }}</summary>
        <form class="form-stack mt-2" method="post" action="{{ \App\Support\LocationScope::detailUrl($path) }}" @if($documents) enctype="multipart/form-data" @endif>@csrf
            <input type="hidden" name="submission" value="{{ \App\Support\MessageSubmission::issue(auth()->id(), \App\Support\MessageSubmission::inquiryScope($path, (int) $recipient)) }}">
            <label>Your message<textarea data-character-count name="body" rows="4" @unless($documents) required @endunless maxlength="2000">{{ old('body', $defaultMessage) }}</textarea><small class="field-note" data-character-feedback></small></label>
            @if($documents)<label>Document (optional)<input type="file" name="document" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.rtf,.csv,.txt"></label>@endif
            <p class="field-note">Do not send sensitive or financial information.</p>
            <button class="button button-primary">{{ $inline ? 'Send application' : 'Send message' }}</button>
        </form>
    </details>
    @unless($inline)</section>@endunless
@endif
