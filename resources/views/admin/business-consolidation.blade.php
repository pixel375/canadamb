<x-layouts.admin title="Consolidate business profiles">
    <div class="page-intro">
        <div><h1>Consolidate business profiles</h1><p>Keep {{ $target->name }} <span class="field-note">· #{{ $target->id }}</span></p></div>
        <a class="text-link" href="/admin/business-review?history=all&kind=profiles&reference={{ $target->id }}#profiles">Back to business</a>
    </div>
    <section class="panel form-stack">
        @if($source)
            <h2>Move locations from {{ $source->name }} <span class="field-note">· #{{ $source->id }}</span></h2>
            <ul>
                @foreach($source->locations as $branch)
                    <li>{{ $branch->address }} · {{ $branch->location->name }}</li>
                @endforeach
            </ul>
            <form method="post" class="form-stack" action="/admin/business-review/{{ $target->id }}/consolidate">
                @csrf
                <input type="hidden" name="source" value="{{ $source->id }}">
                <input type="hidden" name="source_version" value="{{ $source->profileVersion() }}">
                <input type="hidden" name="target_version" value="{{ $target->profileVersion() }}">
                <label>How did you confirm common ownership?<textarea name="evidence" required minlength="20" maxlength="1200" rows="3">{{ old('evidence') }}</textarea></label>
                <div class="inline-actions"><button class="button button-primary">Consolidate profiles</button><a class="text-link" href="/admin/business-review/{{ $target->id }}/consolidate">Cancel</a></div>
            </form>
        @else
            <form method="get" class="form-stack">
                <label>Find an imported profile<input type="search" name="q" required maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>
                <div><button class="button button-outline">Search</button></div>
            </form>
            @if(filled($filters['q'] ?? null))
                @forelse($matches as $match)
                    <a class="text-link" href="?source={{ $match->id }}">{{ $match->name }} · {{ $match->locations->pluck('location.name')->unique()->implode(', ') }} · #{{ $match->id }}</a>
                @empty
                    <p>No imported profiles found.</p>
                @endforelse
            @endif
        @endif
    </section>
</x-layouts.admin>
