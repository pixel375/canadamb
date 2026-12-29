<x-layouts.admin title="Moderation policy">
    <div class="page-intro"><div><h1>Moderation policy</h1></div></div><x-admin-moderation-navigation/>
    <details class="panel admin-inbox-secondary"><summary>How approval rules work</summary><p>Automatic approval is not a spam or safety check. Existing pending content is not automatically approved. Automatic job publication still requires independently verified business ownership and authorized employer access. Business claims, agent applications, news and payments keep their separate eligibility requirements. Real estate still requires publication authority. Calendar events and linked discussions have independent policies. Reporting and removal remain available.</p><p>Communities can require stricter rules. <a class="text-link" href="/admin/communities">Manage communities</a>.</p></details>
    <form class="panel form-stack" method="post" action="/admin/publication-policy">@csrf
        <input type="hidden" name="configuration_version" value="{{ \App\Support\NetworkSettings::stateVersion($state) }}">
        @foreach(\App\Support\PublicationPolicy::TYPES as $type => $label)
            <div class="admin-policy-row"><label for="policy-{{ $type }}">{{ $label }}</label><select id="policy-{{ $type }}" name="policy[{{ $type }}]">@foreach(\App\Support\PublicationPolicy::MODES as $key => $mode)<option value="{{ $key }}" @selected(\App\Support\PublicationPolicy::mode($draft, $type) === $key)>{{ $mode }}</option>@endforeach</select></div>
        @endforeach
        <label class="checkbox-line"><input type="checkbox" name="confirm_policy" value="1" required> I understand the moderation implications of these settings.</label>
        <button class="button button-primary">Save moderation policy</button>
    </form>
</x-layouts.admin>
