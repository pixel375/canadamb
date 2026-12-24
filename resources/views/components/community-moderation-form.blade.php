@props(['path', 'approved' => false, 'threadControls' => false, 'pinned' => false, 'locked' => false, 'version' => null, 'returnFilters' => []])
<form method="post" action="{{ $path }}" class="form-stack">@csrf
    @if($version)<input type="hidden" name="version" value="{{ $version }}">@endif
    @foreach($returnFilters as $key => $value)@if($value !== null && $value !== '')<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endif @endforeach
    <input type="hidden" name="simple_review" value="1">
    <div class="inline-actions">
        @if(!$approved)
            <button class="button button-primary" name="action" value="approve">Approve</button>
        @endif
        <button class="button button-outline" name="action" value="reject">{{ $approved ? 'Remove from public view' : 'Reject' }}</button>
    </div>
</form>
