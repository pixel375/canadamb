<x-layouts.site title="Terms of Service agreement">
    <div class="container page-shell auth-shell">
        <div class="page-intro"><div><h1>Terms of Service agreement</h1><p>One agreement covers all sites in the CanadaMB network.</p></div></div>
        <div class="panel form-stack">
            <p><a class="text-link" href="{{ \App\Support\LaunchTerms::PATH }}">Read the current Terms of Service</a> · <a class="text-link" href="/privacy-overview">Account privacy</a></p>
            @if($accepted)
                <p>Already accepted. You can post on participating sites.</p>
            @else
                <p>Agree once before posting. You can still read, get support or manage account privacy without agreeing.</p>
                <form method="post" action="/account/terms" class="form-stack">
                    @csrf
                    <input type="hidden" name="terms_version" value="{{ \App\Support\LaunchTerms::VERSION }}">
                    @if($returnTo)
                        <input type="hidden" name="continue" value="{{ $returnTo }}">
                    @endif
                    <label class="checkbox-line"><input type="checkbox" name="terms_accepted" value="1" required> <span>I am 18 or older and agree to the Terms of Service.</span></label>
                    <div><button class="button button-primary">Agree and continue</button></div>
                </form>
            @endif
            <a class="text-link" href="{{ $returnTo ?? '/account/settings' }}">{{ $returnTo ? 'Back to previous page' : 'Back to account settings' }}</a>
        </div>
    </div>
</x-layouts.site>
