<x-layouts.admin title="OG Images">
    <div class="page-intro">
        <div>
            <h1>OG Images</h1>
            <p>{{ $managed->name }} · {{ $managed->domain->host }}</p>
        </div>
    </div>

    <nav class="discussion-category-nav" aria-label="Website to manage">
        @foreach($sites as $portal)
            <a class="discussion-filter-chip" href="{{ route('admin.og-images.site', ['site' => $portal]) }}"
                @if($portal->is($managed)) aria-current="page" @endif>{{ $portal->name }}</a>
        @endforeach
    </nav>

    <p class="field-note mb-4" id="og-image-guidance">
        Recommended: 1200 × 630 pixels — approximately 1.91:1 aspect ratio.
        Use JPEG, PNG or WebP up to 5 MB.
    </p>
    @if(session('status'))
        <p class="notice mb-4" role="status">{{ session('status') }}</p>
    @endif
    @if($errors->any())
        <p class="notice mb-4" role="alert">{{ $errors->first() }}</p>
    @endif

    <div class="admin-portal-grid">
        @foreach($sections as $section => $label)
            @php
                $hasImage = $configured[$section];
                $usesImage = $hasImage || $configured['main'];
                $previewSlot = $hasImage ? $section : 'main';
            @endphp
            <section class="panel form-stack" aria-labelledby="og-{{ $section }}">
                <h2 id="og-{{ $section }}">{{ $label }}</h2>
                <div>
                    <img src="{{ route('admin.og-images.preview', ['site' => $managed, 'section' => $previewSlot]) }}"
                        alt="{{ $label }} sharing preview for {{ $managed->name }}" loading="lazy"
                        @if($usesImage) width="1200" height="630" style="display:block;width:100%;height:auto"
                        @else width="64" height="64" @endif>
                    <p class="field-note">{{ $hasImage ? 'Section image' : ($usesImage ? 'Uses the Main fallback' : 'Uses the website logo') }}</p>
                </div>
                <form method="post" enctype="multipart/form-data" class="form-stack"
                    action="{{ route('admin.og-images.update', ['site' => $managed]) }}">
                    @csrf
                    <input type="hidden" name="section" value="{{ $section }}">
                    <input type="hidden" name="slot_version" value="{{ \App\Support\OgFallbackImages::slotVersion($managed, $section) }}">
                    <label>{{ $hasImage ? 'Choose a replacement' : 'Choose an image' }}
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required aria-describedby="og-image-guidance">
                    </label>
                    <div class="inline-actions">
                        <button type="submit" class="button button-primary" name="operation" value="save">{{ $hasImage ? 'Replace image' : 'Save image' }}</button>
                        @if(\App\Support\OgFallbackImages::storedPath($managed, $section) !== null)
                            <button type="submit" class="button button-outline" name="operation" value="remove" formnovalidate>Remove image</button>
                        @endif
                    </div>
                </form>
            </section>
        @endforeach
    </div>
</x-layouts.admin>
