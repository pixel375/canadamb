@props(['place' => null, 'settings' => [], 'accountWeather' => false])
@php($target = \App\Support\LocalWeather::configured($settings) ? ($accountWeather ? '/local-weather/account' : (\App\Support\LocalWeather::supported($place) ? '/local-weather/'.$place->id : null)) : null)
@if(($settings['local_clock_enabled'] ?? true) || $target)
    <div class="local-context" aria-label="Manitoba local information">
        @if($settings['local_clock_enabled'] ?? true)
            <span class="local-context-date" data-manitoba-date>{{ now('America/Winnipeg')->format('D, M j') }}</span>
            <time data-manitoba-clock data-clock-format="{{ $settings['clock_format'] ?? '12' }}" datetime="{{ now()->toIso8601String() }}">{{ now('America/Winnipeg')->format(($settings['clock_format'] ?? '12') === '24' ? 'H:i' : 'g:i a') }}</time>
        @endif
        @if($target && ! request()->is('local-weather/*/forecast'))
            <span class="local-weather" data-local-weather="{{ $target }}"><a class="weather-forecast-link" href="{{ $target }}/forecast"><strong data-weather-value>Local forecast</strong><span class="sr-only"> · View full forecast</span> <span aria-hidden="true">›</span></a><a class="weather-credit" href="https://www.weatherapi.com/" rel="noreferrer">WeatherAPI.com</a></span>
        @endif
    </div>
@endif
