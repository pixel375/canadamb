<x-layouts.admin title="Move to Manitoba guide">
    <div class="page-intro">
        <h1>Move to Manitoba guide</h1>
        @if(config('network.prelaunch'))
            <a class="button button-outline" href="{{ $page['path'] }}">View page</a>
        @endif
    </div>

    <nav class="discussion-category-nav" aria-label="Choose a guide page to edit">
        @foreach($pages as $key => $guidePage)
            <a class="discussion-filter-chip" href="/admin/newcomers?page={{ $key }}" @if($key === $section) aria-current="page" @endif>{{ $guidePage['nav'] }}</a>
        @endforeach
    </nav>

    @if(session('status'))
        <p class="notice mb-4" role="status">{{ session('status') }}</p>
    @endif
    @if($errors->any())
        <p class="notice mb-4" role="alert">{{ $errors->first() }}</p>
    @endif

    <form class="panel form-stack" method="post" action="/admin/newcomers/{{ $section }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="configuration_version" value="{{ $version }}">
        <h2>{{ $page['title'] }}</h2>
        <p>Use plain text. Saving updates this guide on both websites.</p>
        @php($intro = old('intro'))
        <label>Introduction
            <textarea name="intro" rows="3" maxlength="600" required>{{ !$errors->has('configuration_version') && is_string($intro) ? $intro : $page['intro'] }}</textarea>
        </label>
        @foreach($page['sections'] as $key => $topic)
            @php($text = old('sections.'.$key))
            <label>{{ $topic['heading'] }}
                <textarea name="sections[{{ $key }}]" rows="4" maxlength="1500" required>{{ !$errors->has('configuration_version') && is_string($text) ? $text : $topic['text'] }}</textarea>
            </label>
        @endforeach
        <div><button type="submit" class="button button-primary">Save page</button></div>
    </form>
</x-layouts.admin>
