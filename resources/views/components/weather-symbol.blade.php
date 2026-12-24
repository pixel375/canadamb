@props(['condition', 'daylight' => null])
@php($symbol = \App\Support\WeatherPresentation::icon($condition, $daylight))
<span {{ $attributes->class(['weather-symbol', 'weather-symbol--'.$symbol]) }} aria-hidden="true">
    <span class="weather-symbol-orb"></span><span class="weather-symbol-cloud"></span><span class="weather-symbol-precip"></span>
</span>
