<nav class="tabs" aria-label="Invoice register">
    <a class="tab" href="{{ route('invoices.index', $q) }}" @unless ($dummy) aria-current="page" @endunless>Invoices</a>
    <a class="tab" href="{{ route('invoices.dummy.index', $q) }}" @if ($dummy) aria-current="page" @endif>Dummy Invoices</a>
</nav>
