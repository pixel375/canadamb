@props(['label', 'links' => []])
<nav class="section-links" aria-label="{{ $label }}">
    @foreach($links as $target => $name)
        <a href="#{{ $target }}">{{ $name }}</a>
    @endforeach
</nav>
