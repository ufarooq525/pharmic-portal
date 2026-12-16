@can($permission)
    <form class="no-print" method="post" action="{{ $statusUrl }}" data-ajax
          data-confirm="{{ $model->ledger_active ? 'Mark '.$model->name.' inactive? All records stay on file and transactions remain available.' : 'Reactivate '.$model->name.'?' }}">
        @csrf
        @method('PATCH')
        <input type="hidden" name="active" value="{{ $model->ledger_active ? 0 : 1 }}">
        <button class="link-btn text-[13px] {{ $model->ledger_active ? 'text-warn' : 'text-softfg' }}">{{ $model->ledger_active ? 'Mark inactive' : 'Reactivate' }}</button>
    </form>
@endcan
