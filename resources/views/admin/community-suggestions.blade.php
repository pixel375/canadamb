<x-layouts.admin title="Custom communities">
    <div class="page-intro"><div><h1>Custom communities</h1><p>Most used first</p></div><a class="text-link" href="/admin/communities">Community websites</a></div>
    @forelse($suggestions as $suggestion)
        <article class="panel item-row">
            <div><h2>{{ $suggestion->name }}</h2><small class="field-note">{{ $suggestion->request_count }} {{ \Illuminate\Support\Str::plural('member', $suggestion->request_count) }}</small></div>
            <form method="post" action="/admin/community-suggestions/{{ $suggestion->id }}">@csrf
                <input type="hidden" name="action" value="add">
                <button class="button button-primary">Add to list</button>
            </form>
        </article>
    @empty
        <div class="panel"><p>No unlisted custom communities.</p></div>
    @endforelse
    {{ $suggestions->links() }}
</x-layouts.admin>
