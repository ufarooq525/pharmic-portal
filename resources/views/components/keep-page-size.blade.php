{{-- Inside a GET filter or search form: keeps the rows-per-page the user picked for the lists on the page. --}}
@foreach (request()->query() as $key => $value)
    @if (is_string($value) && ($key === 'per_page' || str_ends_with($key, '_per_page')))
        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
    @endif
@endforeach
