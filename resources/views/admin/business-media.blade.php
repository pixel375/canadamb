<x-layouts.admin title="Business media review">
    <div class="container page-shell form-stack"><h1>Business media review</h1><a class="text-link" href="/admin/business-review">Business review</a>
        <nav class="inline-actions" aria-label="Media status"><a class="button button-outline" href="/admin/business-media" @if($status === 'pending') aria-current="page" @endif>Pending review</a><a class="button button-outline" href="/admin/business-media?status=approved" @if($status === 'approved') aria-current="page" @endif>Approved media</a></nav>
        <p class="field-note">{{ $items->total() }} matching images</p>
        @forelse($items as $row)<article class="panel form-stack"><h2>{{ $row->name }} · {{ ucfirst($row->kind) }}</h2>
            <a href="/admin/business-media/{{ $row->id }}?size=full"><img class="business-media-preview" src="/admin/business-media/{{ $row->id }}" alt="Submitted image"></a>
            <form method="post" action="/admin/business-media/{{ $row->id }}" class="form-stack">@csrf<x-return-filter-fields :filters="$filters"/><input type="hidden" name="version" value="{{ \App\Support\BusinessMedia::version($row) }}">
                <label>Review note<textarea name="note" required minlength="10" maxlength="1000"></textarea></label>
                <label class="checkbox-line"><input type="checkbox" required name="confirm" value="1"> I reviewed image content, rights declaration and privacy.</label>
                <div class="inline-actions">@if($status === 'pending')<button class="button button-primary" name="decision" value="approved">Approve</button><button class="button button-outline" name="decision" value="rejected">Reject</button>@else<button class="button button-outline" name="decision" value="withdrawn">Remove from public view</button>@endif</div>
            </form></article>@empty<p>No matching media.</p>@endforelse{{ $items->links() }}
    </div>
</x-layouts.admin>
