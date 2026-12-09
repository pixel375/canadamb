<p class="field-note">By posting, you agree to the <a class="text-link" href="{{ \App\Support\LaunchTerms::PATH }}">Terms of Service</a>.
    @if(auth()->check() && !\App\Support\LaunchTerms::accepted(auth()->id()))
        <a class="text-link" href="/account/terms">Accept the terms before posting</a>.
    @endif
</p>
