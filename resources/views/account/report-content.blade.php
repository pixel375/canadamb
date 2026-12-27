<x-layouts.site title="Report content">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl($publicPath) }}">Back</a><h1>Report {{ strtolower(\App\Support\ContentReports::TYPES[$type]) }}</h1></div></div>
        <section class="panel form-stack"><h2>{{ \App\Support\ContentReports::label($item) }}</h2>@if(!in_array($type, ['message-photo', 'message-document'], true))<p class="prose-text">{{ \Illuminate\Support\Str::limit(\App\Support\ContentReports::summary($item), 250) }}</p>@endif
            @if($reported)<p>You have already reported this content. Thank you for reporting. Moderators will review it shortly.</p>@else
            @if(\App\Support\ContentReports::privateType($type))<p>Only the reported message or attachment is shared with moderators, not your conversation.</p>@endif
            <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/report/'.$type.'/'.$target) }}" class="form-stack">@csrf
                @if($generation !== null)
                    <input type="hidden" name="generation" value="{{ $generation }}">
                @endif
                <label>Reason<select name="reason" required><option value="">Choose a reason</option>@foreach(\App\Support\ContentReports::REASONS as $key => $label)<option value="{{ $key }}" @selected(old('reason') === $key)>{{ $label }}</option>@endforeach</select></label>
                <label>Details (optional)<textarea name="explanation" minlength="10" maxlength="1000" data-character-count>{{ old('explanation') }}</textarea><small class="field-note" data-character-feedback></small></label>
                <x-turnstile action="content-report" />
                <button class="button button-primary">Submit report</button>
            </form>@endif
        </section>
    </div>
</x-layouts.site>
