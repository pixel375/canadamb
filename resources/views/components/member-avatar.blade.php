@props(['member' => null])
<span {{ $attributes->class(['member-avatar']) }} aria-hidden="true">
    <span class="member-avatar-initial">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($member?->name ?? 'M', 0, 1)) }}</span>
    @if($member && \App\Support\MemberAvatars::visible($member))
        <img src="/users/{{ $member->id }}/avatar" alt="" loading="lazy" decoding="async" data-member-avatar-image>
    @endif
</span>
