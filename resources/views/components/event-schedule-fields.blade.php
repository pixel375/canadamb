@props(['item' => null])
@if(\App\Support\EventSchedule::available())
    <fieldset class="form-stack" data-event-schedule>
        <legend>Event dates (Manitoba time)</legend>
        <div class="form-grid">
            <label>Start date<input type="date" name="starts_on" data-validation-alias="starts_at" required value="{{ old('starts_on', $item?->localStart()->toDateString()) }}"></label>
            <label>Start time (optional)<input type="time" name="start_time" value="{{ old('start_time', $item && !$item->isDateOnly() ? $item->localStart()->format('H:i') : '') }}"></label>
            <label>Last date (optional)<input type="date" name="ends_on" data-validation-alias="ends_at" value="{{ old('ends_on', $item ? substr($item->endInput() ?? '', 0, 10) : '') }}"></label>
            <label>End time (optional)<input type="time" name="end_time" data-validation-alias="ends_at" value="{{ old('end_time', $item && !$item->isDateOnly() ? $item->localEnd()?->format('H:i') : '') }}"></label>
        </div>
        <p class="field-note" data-event-schedule-hint>All-day or unknown time? Leave both times blank. For a timed event, enter an end time if you choose a last date. Leave the last date blank for a same-day end time.</p>
    </fieldset>
@else
    <div class="form-grid" data-event-schedule>
        <label>Starts (Manitoba time)<input type="datetime-local" name="starts_at" required value="{{ old('starts_at', $item?->startInput()) }}"></label>
        <label>Ends (optional, Manitoba time)<input type="datetime-local" name="ends_at" value="{{ old('ends_at', $item?->endInput()) }}"></label>
    </div>
@endif
