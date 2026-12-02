@if(config('network.recurring_events'))
    <fieldset class="form-stack" data-event-repeat>
        <legend>Repeat event (optional)</legend>
        <label>Frequency<select name="repeat"><option value="none">One time</option><option value="weekly" @selected(old('repeat') === 'weekly')>Every week</option><option value="biweekly" @selected(old('repeat') === 'biweekly')>Every two weeks</option></select></label>
        <label>Total events, including the first<select name="occurrences">@for($i = 2; $i <= 8; $i++)<option value="{{ $i }}" @selected((int) old('occurrences', 2) === $i)>{{ $i }}</option>@endfor</select></label>
        <p class="field-note">Each date keeps the same local time and is reviewed separately.</p>
    </fieldset>
@endif
