<x-layouts.admin title="Site announcements">
    <div class="page-intro"><div><h1>Site announcements</h1></div></div>
    <form method="post" action="/admin/announcements" class="panel form-stack">
        @csrf
        <input type="hidden" name="configuration_version" value="{{ $version }}">
        <label>Label<input name="label" maxlength="24" required value="{{ old('label', 'Announcement') }}" placeholder="Announcement, Update, Notice"></label>
        <label>Title (optional)<input name="title" maxlength="100" value="{{ old('title') }}"></label>
        <label>Message<textarea name="body" maxlength="500" required rows="3">{{ old('body') }}</textarea></label>
        <label>Display through (optional, Manitoba date)<input type="date" name="expires_on" min="{{ today('America/Winnipeg')->toDateString() }}" value="{{ old('expires_on') }}"></label>
        <label>Display on homepage of<select name="audience"><option value="all" @selected(old('audience', 'all') === 'all')>All websites</option><option value="selected" @selected(old('audience') === 'selected')>Selected websites</option></select></label>
        <fieldset><legend>Selected websites</legend>
            @foreach($sites as $site)<label class="checkbox-row"><input type="checkbox" name="site_ids[]" value="{{ $site->id }}" @checked(in_array((string) $site->id, (array) old('site_ids', []), true))> {{ $site->name }}</label>@endforeach
        </fieldset>
        <button class="button button-primary">Publish</button>
    </form>
    <section class="panel form-stack"><h2>Announcements</h2>
        @forelse($announcements as $announcement)
            <div class="item-row">
                <div><span class="section-label">{{ $announcement['label'] }}</span><strong>{{ $announcement['title'] }}</strong><p>{{ $announcement['body'] }}</p><small>{{ $announcement['all_sites'] ? 'All websites' : $sites->whereIn('id', $announcement['site_ids'])->pluck('name')->implode(', ') }}@if($announcement['expires_on'] ?? null) · {{ \App\Support\SiteAnnouncements::current($announcement) ? 'Through' : 'Expired' }} {{ $announcement['expires_on'] }}@endif</small></div>
                <form method="post" action="/admin/announcements/{{ $announcement['id'] }}/remove">@csrf<input type="hidden" name="configuration_version" value="{{ $version }}"><button class="button button-outline">Remove</button></form>
            </div>
        @empty
            <p>No announcements.</p>
        @endforelse
    </section>
</x-layouts.admin>
