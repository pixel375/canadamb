<x-layouts.site title="Local weather forecast">
    @php
        $localNow = now('America/Winnipeg');
        $today = $localNow->toDateString();
        $nowHour = $localNow->format('H:00');
        $first = $days[0] ?? null;
        $todayForecast = collect($days)->firstWhere('date', $today);
        $heroDay = $todayForecast ?? $first;
        $heroCondition = $current['condition'] ?? $heroDay['condition'] ?? null;
        $heroIcon = $heroCondition ? \App\Support\WeatherPresentation::icon($heroCondition, $current['is_day'] ?? null) : null;
        $nextDay = collect($days)->first(fn ($day) => $day['date'] > $today || collect($day['hours'])->contains(fn ($hour) => $hour['time'] >= $nowHour));
        $minimum = $days ? min(array_column($days, 'low')) : 0;
        $maximum = $days ? max(array_column($days, 'high')) : 0;
        $span = max(1, $maximum - $minimum);
    @endphp
    <div class="container page-shell weather-page">
        <header class="weather-page-heading">
            <div><h1>{{ $place ? $place.' forecast' : 'Local weather forecast' }}</h1><p><x-icon name="pin" size="16"/> Manitoba · Local time</p></div>
            @if(request()->attributes->get('site')->isNetwork() && auth()->check() && \App\Support\MemberWeather::available())
                <a class="button button-outline weather-location-link" href="/account/settings#weather-location-heading"><x-icon name="settings" size="17"/> Change weather location</a>
            @endif
        </header>
        @if($days)
            <section class="weather-hero weather-hero--{{ $heroIcon }}" aria-label="{{ $current ? 'Current conditions' : 'Daily outlook' }}">
                <div class="weather-hero-main">
                    <div>
                        <p class="weather-hero-label">{{ $current ? 'Current conditions' : ($heroDay['date'] === $today ? 'Today’s outlook' : \Illuminate\Support\Carbon::parse($heroDay['date'], 'America/Winnipeg')->format('l').' outlook') }}</p>
                        <div class="weather-hero-temperature">{{ $current['temperature_c'] ?? $heroDay['high'] }}<span>°C</span>@unless($current)<small>High</small>@endunless</div>
                        <h2>{{ $heroCondition }}</h2>
                        @if($todayForecast)<p class="weather-hero-range">High {{ $todayForecast['high'] }}° · Low {{ $todayForecast['low'] }}°</p>
                        @elseif(!$current)<p class="weather-hero-range">Low {{ $heroDay['low'] }}°</p>@endif
                        @if($current)<p class="weather-observed">Updated {{ \Illuminate\Support\Carbon::createFromTimestamp($current['observed_at'], 'America/Winnipeg')->format('g:i a') }}</p>@endif
                    </div>
                    <x-weather-symbol :condition="$heroCondition" :daylight="$current['is_day'] ?? null" class="weather-hero-icon"/>
                </div>
                <dl class="weather-hero-metrics">
                    @if($current && $current['feels_like'] !== null)<div><dt>Feels like</dt><dd>{{ $current['feels_like'] }}°C</dd></div>@endif
                    @if($current && $current['wind'] !== null)<div><dt>Wind</dt><dd>{{ $current['wind'] }} <small>km/h</small></dd></div>
                    @elseif(!$current && $heroDay['wind'] !== null)<div><dt>Max wind</dt><dd>{{ $heroDay['wind'] }} <small>km/h</small></dd></div>@endif
                    @if($current && $current['humidity'] !== null)<div><dt>Humidity</dt><dd>{{ $current['humidity'] }}%</dd></div>@endif
                    @if((!$current || $todayForecast) && $heroDay['rain'] !== null)<div><dt>{{ $current ? 'Rain today' : 'Rain chance' }}</dt><dd>{{ $heroDay['rain'] }}%</dd></div>@endif
                    @if((!$current || $todayForecast) && $heroDay['snow'] !== null)<div><dt>{{ $current ? 'Snow today' : 'Snow chance' }}</dt><dd>{{ $heroDay['snow'] }}%</dd></div>@endif
                </dl>
            </section>
            <section class="weather-section" aria-label="Daily forecast">
                <h2>{{ count($days) }}-day forecast</h2>
                <div class="panel weather-forecast-days">
                    @foreach($days as $day)
                        <article class="weather-forecast-day">
                            <div class="weather-day-date"><strong>{{ $day['date'] === $today ? 'Today' : \Illuminate\Support\Carbon::parse($day['date'], 'America/Winnipeg')->format('l') }}</strong><time datetime="{{ $day['date'] }}">{{ \Illuminate\Support\Carbon::parse($day['date'], 'America/Winnipeg')->format('M j') }}</time></div>
                            <div class="weather-day-condition"><x-weather-symbol :condition="$day['condition']"/><span>{{ $day['condition'] }}</span></div>
                            <div class="weather-day-range">
                                <span class="weather-low">{{ $day['low'] }}°</span>
                                <span class="weather-range-track" aria-hidden="true"><span style="left:{{ round(100 * ($day['low'] - $minimum) / $span) }}%; width:{{ max(2, round(100 * ($day['high'] - $day['low']) / $span)) }}%"></span></span>
                                <strong>{{ $day['high'] }}°</strong>
                            </div>
                            <div class="weather-day-metrics">
                                @if($day['wind'] !== null)<span>Wind {{ $day['wind'] }} km/h</span>@endif
                                @if($day['rain'] !== null)<span>Rain {{ $day['rain'] }}%</span>@endif
                                @if($day['snow'] !== null)<span>Snow {{ $day['snow'] }}%</span>@endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
            <section class="weather-section" aria-label="Hourly forecast">
                <h2>Hourly forecast</h2>
                @foreach($days as $day)
                    @php
                        $earlier = $day['date'] === $today ? array_values(array_filter($day['hours'], fn ($hour) => $hour['time'] < $nowHour)) : [];
                        $upcoming = $day['date'] === $today ? array_values(array_filter($day['hours'], fn ($hour) => $hour['time'] >= $nowHour)) : $day['hours'];
                        $dayLabel = \Illuminate\Support\Carbon::parse($day['date'], 'America/Winnipeg')->format('l, M j');
                    @endphp
                    <details class="panel weather-hour-day" @if(($nextDay && $nextDay['date'] === $day['date']) || (!$nextDay && $loop->first)) open @endif>
                        <summary class="weather-hour-heading"><span>{{ $day['date'] === $today ? 'Today · '.$dayLabel : $dayLabel }}</span><x-icon name="chevron-down" size="18"/></summary>
                        @if($upcoming)
                            <x-weather-hour-strip :hours="$upcoming" :label="$dayLabel.' hourly temperatures'"/>
                        @elseif(!$earlier)
                            <p class="field-note weather-hour-empty">Hourly conditions unavailable for this day.</p>
                        @endif
                        @if($earlier)
                            <details class="weather-earlier"><summary>Earlier today ({{ count($earlier) }} hours)</summary><x-weather-hour-strip :hours="$earlier" label="Earlier today"/></details>
                        @endif
                    </details>
                @endforeach
            </section>
        @else
            <section class="panel weather-unavailable"><x-weather-symbol condition="Unavailable"/><h2>Forecast unavailable</h2><p>Weather data is temporarily unavailable.</p><a class="text-link" href="{{ request()->url() }}">Try again</a></section>
        @endif
        <p class="weather-disclaimer">Weather data by <a href="https://www.weatherapi.com/" rel="noreferrer">WeatherAPI.com</a>. Forecasts may be inaccurate or incomplete. Consult <a href="https://weather.gc.ca/" rel="noreferrer">official weather forecasts and warnings</a> for safety-critical decisions.</p>
    </div>
</x-layouts.site>
