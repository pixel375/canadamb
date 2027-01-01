<x-layouts.admin title="Business media review">
    <div class="container page-shell form-stack">
        <h1>{{ $batch ? 'Logo batch review' : 'Business media review' }}</h1>
        <nav class="inline-actions" aria-label="Media status">
            <a class="button button-outline" href="/admin/business-media" @if($status === 'pending' && !$batch) aria-current="page" @endif>Pending review</a>
            <a class="button button-outline" href="/admin/business-media?status=approved" @if($status === 'approved' && !$batch) aria-current="page" @endif>Approved media</a>
        </nav>
        @if($batch)
            <nav class="inline-actions" aria-label="Batch status">
                <a class="text-link" href="/admin/business-media?logo_batch={{ $batch }}" @if($status === 'pending') aria-current="page" @endif>Pending logos</a>
                <a class="text-link" href="/admin/business-media?logo_batch={{ $batch }}&amp;status=approved" @if($status === 'approved') aria-current="page" @endif>Published logos</a>
            </nav>
        @endif
        <p class="field-note">{{ $items->total() }} matching images</p>
        @if($batch && $status === 'pending' && $items->isNotEmpty())
            <form id="approve-logo-batch" method="post" action="/admin/business-media/logo-batches/{{ $batch }}/approve">
                @csrf
                <button class="button button-primary" type="submit">Approve selected logos</button>
            </form>
        @endif
        @forelse($items as $row)
            <article class="panel form-stack">
                <h2>{{ $row->name }} · {{ ucfirst($row->kind) }}</h2>
                <a href="/admin/business-media/{{ $row->id }}?size=full"><img class="business-media-preview" src="/admin/business-media/{{ $row->id }}" alt="{{ $row->name }} {{ $row->kind }}" loading="lazy"></a>
                @if($source = $provenance->get($row->id))
                    <p class="field-note"><a class="text-link" href="{{ $source['source_url'] }}" rel="noreferrer">Logo source</a> · {{ $source['rights_reference'] }}</p>
                    @if(!$batch)
                        <a class="text-link" href="/admin/business-media?logo_batch={{ $source['batch'] }}&amp;status={{ $status }}">Review logo batch</a>
                    @endif
                @endif
                @if($batch && $status === 'pending')
                    <label class="checkbox-line">
                        <input form="approve-logo-batch" type="checkbox" name="logos[{{ $row->id }}]" value="{{ \App\Support\BusinessMedia::version($row) }}">
                        Approve {{ $row->name }} logo
                    </label>
                @else
                    <form method="post" action="/admin/business-media/{{ $row->id }}" class="form-stack">
                        @csrf
                        <x-return-filter-fields :filters="$filters"/>
                        <input type="hidden" name="version" value="{{ \App\Support\BusinessMedia::version($row) }}">
                        <label>Review note<textarea name="note" required minlength="10" maxlength="1000"></textarea></label>
                        <label class="checkbox-line"><input type="checkbox" required name="confirm" value="1"> I reviewed image content, rights declaration and privacy.</label>
                        <div class="inline-actions">
                            @if($status === 'pending')
                                <button class="button button-primary" name="decision" value="approved">Approve</button>
                                <button class="button button-outline" name="decision" value="rejected">Reject</button>
                            @else
                                <button class="button button-outline" name="decision" value="withdrawn">Remove from public view</button>
                            @endif
                        </div>
                    </form>
                @endif
            </article>
        @empty
            <p>No matching media.</p>
        @endforelse
        {{ $items->links() }}
    </div>
</x-layouts.admin>
