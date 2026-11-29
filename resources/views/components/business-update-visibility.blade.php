@props(['update', 'business', 'directoryEnabled'])
@if($update->status === 'approved')
    @if($business->status !== 'active')
        <p class="field-note">Hidden because the business profile is not public.</p>
    @elseif(!$update->branch->isOpen())
        <p class="field-note">Hidden because this branch is closed.</p>
    @elseif(!$directoryEnabled)
        <p class="field-note">Hidden because the business directory is disabled on this portal.</p>
    @else
        <p class="field-note">Published on this portal.</p>
        <a class="text-link" href="/businesses/{{ $business->slug }}">View public business profile</a>
    @endif
@endif
