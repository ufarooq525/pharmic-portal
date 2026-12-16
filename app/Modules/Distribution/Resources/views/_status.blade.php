@can($permission)
    <x-status-action :url="$statusUrl" :name="$model->name" :active="$model->ledger_active"
        effect="All records stay on file and transactions remain available. You can restore this account here." />
@endcan
