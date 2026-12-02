<x-layouts.site :title="$item->title">
    <div class="container page-shell narrow">
        <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/notifications') }}">Notifications</a>
        <article class="panel form-stack"><h1>{{ $item->title }}</h1><p class="field-note">{{ \Illuminate\Support\Carbon::parse($item->created_at)->diffForHumans() }}</p><p class="preserve-lines">{{ $item->body }}</p></article>
    </div>
</x-layouts.site>
