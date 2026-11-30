<x-layouts.admin title="Business media review">
    <div class="container page-shell form-stack"><h1>Business media review</h1><a class="text-link" href="/admin/business-review">Business review</a>
        @forelse($items as $row)<article class="panel form-stack"><h2>{{ $row->name }} · {{ ucfirst($row->kind) }}</h2>
            <a href="/admin/business-media/{{ $row->id }}?size=full"><img class="business-media-preview" src="/admin/business-media/{{ $row->id }}" alt="Submitted image"></a>
            <form method="post" action="/admin/business-media/{{ $row->id }}" class="form-stack">@csrf<input type="hidden" name="version" value="{{ \App\Support\BusinessMedia::version($row) }}">
                <label>Review note<textarea name="note" required minlength="10" maxlength="1000"></textarea></label>
                <label class="checkbox-line"><input type="checkbox" required name="confirm" value="1"> I reviewed image content, rights declaration and privacy.</label>
                <div class="inline-actions"><button class="button button-primary" name="decision" value="approved">Approve</button><button class="button button-outline" name="decision" value="rejected">Reject</button></div>
            </form></article>@empty<p>No media awaiting review.</p>@endforelse{{ $items->links() }}
    </div>
</x-layouts.admin>
