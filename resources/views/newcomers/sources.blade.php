<section class="panel form-stack" aria-labelledby="official-resources">
    <h2 id="official-resources">Official resources</h2>
    @foreach($sources as $source)
        <div><a class="text-link" href="{{ $source['url'] }}" rel="noreferrer">{{ $source['title'] }}</a><p class="field-note">{{ $source['authority'] }}</p></div>
    @endforeach
</section>
