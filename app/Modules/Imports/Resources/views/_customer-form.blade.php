{{-- Correct a customer's name, code and area as read from the file. Used in the review page's edit drawer and in the customer drawer. --}}
@php($id ??= 'cust')
<form method="post" action="{{ route('imports.customer.update', [$import, $customer['index']]) }}" class="grid gap-3 sm:grid-cols-3">
    @csrf @method('put')
    @foreach ([['name', 'Name', true], ['code', 'Code', false], ['area', 'Area', false]] as [$name, $label, $required])
        <div class="flex flex-col gap-1.5">
            <label for="{{ $id }}-{{ $name }}" class="label">{{ $label }}</label>
            <input id="{{ $id }}-{{ $name }}" name="{{ $name }}" type="text" value="{{ old($name, $customer[$name]) }}" maxlength="{{ $name === 'code' ? 30 : 255 }}" @if ($required) required @endif class="field">
        </div>
    @endforeach
    <div class="col-span-full flex items-end gap-2">
        <button class="btn btn-primary">Save</button>
        <button type="button" class="btn" data-drawer-close>Cancel</button>
    </div>
</form>
