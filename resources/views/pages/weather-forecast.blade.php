<x-layouts.site title="Local weather forecast">
    <div class="container page-shell">
        <div class="page-intro"><div><p class="section-label">Local weather</p><h1>{{ $place ? $place.' forecast' : 'Local weather forecast' }}</h1><p>Daily and hourly conditions · Manitoba local time</p></div><div class="inline-actions">
            @if(request()->attributes->get('site')->isNetwork() && auth()->check() && \App\Support\MemberWeather::available())
                <a class="button button-outline" href="/account/settings#weather-location-heading">Change weather location</a>
            @endif
            <a class="button button-outline" href="/">Home</a>
        </div></div>
        @if($days)
            <section aria-label="Daily forecast" class="form-stack">
                <h2>Upcoming days</h2>
                <div class="weather-forecast-days">
                    @foreach($days as $day)
                        <article class="panel form-stack weather-forecast-day">
                            <h3><time datetime="{{ $day['date'] }}">{{ \Illuminate\Support\Carbon::parse($day['date'], 'America/Winnipeg')->format('D, M j') }}</time></h3>
                            <p><strong>{{ $day['high'] }}°C</strong> high · {{ $day['low'] }}°C low</p>
                            <p>{{ $day['condition'] }}</p>
                            @if($day['wind'] !== null)<p>Wind up to {{ $day['wind'] }} km/h</p>@endif
                            @if($day['rain'] !== null || $day['snow'] !== null)<p>@if($day['rain'] !== null) Rain {{ $day['rain'] }}% @endif @if($day['snow'] !== null) · Snow {{ $day['snow'] }}% @endif</p>@endif
                        </article>
                    @endforeach
                </div>
            </section>
            <section class="form-stack mt-4" aria-label="Hourly forecast">
                <h2>Hourly forecast</h2>
                @foreach($days as $day)
                    <details class="panel" @if($loop->first) open @endif>
                        <summary class="weather-hour-heading">{{ \Illuminate\Support\Carbon::parse($day['date'], 'America/Winnipeg')->format('l, M j') }}</summary>
                        @if($day['hours'])
                            <div class="weather-hour-list mt-4">
                                @foreach($day['hours'] as $hour)
                                    <div class="weather-hour">
                                        <p>{{ $hour['time'] }}</p>
                                        <p><strong>{{ $hour['temperature'] }}°C</strong> · {{ $hour['condition'] }}</p>
                                        @if($hour['feels_like'] !== null)<p>Feels like {{ $hour['feels_like'] }}°C</p>@endif
                                        @if($hour['wind'] !== null)<p>Wind {{ $hour['wind'] }} km/h</p>@endif
                                        @if($hour['rain'] !== null)<p>Rain {{ $hour['rain'] }}%</p>@endif
                                        @if($hour['snow'] !== null)<p>Snow {{ $hour['snow'] }}%</p>@endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="field-note">Hourly conditions unavailable for this day.</p>
                        @endif
                    </details>
                @endforeach
            </section>
        @else
            <p class="notice">Weather forecast is temporarily unavailable for this community. Please try again later.</p>
        @endif
        <p class="weather-disclaimer mt-4">Weather data by <a href="https://www.weatherapi.com/" rel="noreferrer">WeatherAPI.com</a>. Forecasts may be inaccurate or incomplete and are for general information only. Do not rely on them for safety-critical decisions; consult <a href="https://weather.gc.ca/" rel="noreferrer">official weather forecasts and warnings</a>.</p>
    </div>
</x-layouts.site>
