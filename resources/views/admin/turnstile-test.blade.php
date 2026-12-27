<x-layouts.site title="Test Turnstile">
    <div class="container page-shell">
        <div class="page-intro">
            <div><h1>Test Turnstile</h1><p>{{ $host }}</p></div>
        </div>
        @if($configured)
            <form method="post" action="{{ route('admin.turnstile.test', absolute: false) }}" class="panel form-stack">
                @csrf
                <p>Submit a verification challenge for this website. A successful test is valid for 24 hours.</p>
                <x-turnstile :action="\App\Support\Turnstile::TEST_ACTION"/>
                <div><button type="submit" class="button button-primary">Run verification test</button></div>
            </form>
        @else
            <p class="notice">Save a Turnstile site key in Global settings and configure the secret in protected hosting settings to test verification.</p>
        @endif
        <p class="mt-4"><a href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/admin/settings#turnstile') }}">Return to Global settings</a></p>
    </div>
</x-layouts.site>
