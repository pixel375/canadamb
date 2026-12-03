<x-layouts.admin title="Requested communities">
    <div class="page-intro"><div><h1>Requested communities</h1><p>Most requested first · distinct verified members</p></div><a class="text-link" href="/admin/communities">Community websites</a></div>
    @forelse($suggestions as $suggestion)
        <article class="panel form-stack">
            <div class="inline-actions"><h2>{{ $suggestion->name }}</h2><span class="field-note">{{ $suggestion->request_count }} requests</span></div>
            <details><summary>Review</summary>
                <form method="post" action="/admin/community-suggestions/{{ $suggestion->id }}" class="form-stack">
                    @csrf
                    <label>Action<select name="action" required><option value="">Choose an action</option><option value="add">Add verified community</option><option value="link">Link to existing community</option><option value="reject">Reject request</option></select></label>
                    <label>Existing community<select name="location_id"><option value="">Select when linking</option>@foreach($locations as $location)<option value="{{ $location->id }}">{{ $location->name }} ({{ $location->slug }})</option>@endforeach</select></label>
                    <label>Review evidence<textarea name="review_note" required minlength="12" maxlength="1000" rows="2"></textarea></label>
                    <label class="checkbox-line"><input type="checkbox" name="confirm" value="1" required> Confirm review and Manitoba location verification</label>
                    <div><button class="button button-primary">Submit review</button></div>
                </form>
            </details>
        </article>
    @empty
        <div class="panel"><p>No pending community requests.</p></div>
    @endforelse
    {{ $suggestions->links() }}
</x-layouts.admin>
