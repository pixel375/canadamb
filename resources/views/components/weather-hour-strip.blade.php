@props(['hours', 'label'])
@if(count($hours))
    <div class="weather-hour-list" role="region" aria-label="{{ $label }}" tabindex="0">
        @foreach($hours as $hour)
            <article class="weather-hour">
                <time datetime="{{ $hour['time'] }}">{{ \Illuminate\Support\Carbon::parse($hour['time'], 'America/Winnipeg')->format('g a') }}</time>
                <x-weather-symbol :condition="$hour['condition']" :daylight="$hour['is_day'] ?? null"/>
                <strong>{{ $hour['temperature'] }}°C</strong>
                <span class="weather-hour-condition">{{ $hour['condition'] }}</span>
                <div class="weather-hour-metrics">
                    @if($hour['feels_like'] !== null)<span>Feels like {{ $hour['feels_like'] }}°C</span>@endif
                    @if($hour['wind'] !== null)<span>Wind {{ $hour['wind'] }} km/h</span>@endif
                    @if($hour['rain'] !== null)<span>Rain {{ $hour['rain'] }}%</span>@endif
                    @if($hour['snow'] !== null)<span>Snow {{ $hour['snow'] }}%</span>@endif
                </div>
            </article>
        @endforeach
    </div>
@endif
