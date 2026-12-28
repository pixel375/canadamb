@props(['thread' => null])

<fieldset class="discussion-photo-editor">
    <legend>Photos (optional)</legend>
    @if($thread && $thread->photos->isNotEmpty())
        @php($keep = array_map('strval', old('manage_photos') ? array_filter((array) old('keep_photos', []), 'is_scalar') : $thread->photos->modelKeys()))
        <input type="hidden" name="manage_photos" value="1">
        <div class="listing-photo-preview" data-existing-photo-grid>
            @foreach($thread->photos as $photo)
                <figure data-existing-photo data-saved-photo-position="{{ $photo->position }}">
                    <img src="/account/discussions/{{ $thread->id }}/photos/{{ $photo->id }}/thumbnail" alt="Existing photo {{ $loop->iteration }}" loading="lazy">
                    <figcaption data-existing-caption>Photo {{ $loop->iteration }}</figcaption>
                    <label class="checkbox-line"><input type="checkbox" name="keep_photos[]" value="{{ $photo->id }}" @checked(in_array((string) $photo->id, $keep, true))> Keep photo {{ $loop->iteration }}</label>
                </figure>
            @endforeach
        </div>
    @endif
    <label for="discussion-photos">Add photos</label>
    <input id="discussion-photos" type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp"
        data-listing-photos data-photo-simple data-photo-limit="{{ \App\Support\DiscussionPhotos::LIMIT }}" aria-describedby="discussion-photo-feedback">
    <input type="hidden" name="new_photos_selected" value="0" data-new-photos-selected>
    <p id="discussion-photo-feedback" class="field-note" data-photo-feedback role="status"></p>
    @if(old('new_photos_selected') === '1')
        <p class="field-note" data-photo-recovery>Choose your new photos again before submitting.</p>
    @endif
    <div class="listing-photo-preview" data-photo-preview hidden></div>
</fieldset>
