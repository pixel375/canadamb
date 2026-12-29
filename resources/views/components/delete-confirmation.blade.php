@props(['action', 'id', 'item', 'version' => null, 'filters' => [], 'method' => 'POST', 'label' => null, 'message' => null])

<button type="button" class="button button-outline" aria-haspopup="dialog"
    aria-label="{{ $label ?? 'Delete '.$item }}" command="show-modal" commandfor="{{ $id }}" data-delete-dialog="{{ $id }}">Delete</button>
<dialog class="panel form-stack delete-confirmation" id="{{ $id }}" aria-labelledby="{{ $id }}-heading"
    @if($message) aria-describedby="{{ $id }}-message" @endif>
    <h2 id="{{ $id }}-heading">Delete {{ $item }}?</h2>
    @if($message)<p id="{{ $id }}-message">{{ $message }}</p>@endif
    <div class="inline-actions">
        <form method="dialog"><button class="button button-outline" autofocus>Cancel</button></form>
        <form method="post" action="{{ $action }}">
            @csrf
            @if($method !== 'POST')@method($method)@endif
            @if($version !== null)<input type="hidden" name="version" value="{{ $version }}">@endif
            <x-return-filter-fields :filters="$filters"/>
            {{ $slot }}
            <button type="submit" class="button button-outline delete-confirm-button">Delete</button>
        </form>
    </div>
</dialog>
