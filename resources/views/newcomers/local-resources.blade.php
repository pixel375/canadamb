<section class="panel form-stack" aria-labelledby="newcomer-local-resources">
    <h2 id="newcomer-local-resources">Explore local opportunities</h2>
    <p>Use CanadaMB's community resources alongside official newcomer guidance. Listings and job advertisements do not guarantee immigration eligibility, sponsorship, employment or housing.</p>
    <div class="form-grid">
        @foreach($localResources as $resource)
            <article class="form-stack">
                <a class="button button-outline" data-newcomer-resource="{{ strtok($resource['url'], '?') }}" href="{{ $resource['url'] }}"><x-icon :name="$resource['icon']" size="19"/> {{ $resource['title'] }}</a>
                <p class="field-note">{{ $resource['description'] }}</p>
            </article>
        @endforeach
    </div>
    <p class="field-note">Check listings independently, avoid advance payments to unverified parties, and read our <a class="text-link" href="/safety">community safety guidance</a>.</p>
</section>
