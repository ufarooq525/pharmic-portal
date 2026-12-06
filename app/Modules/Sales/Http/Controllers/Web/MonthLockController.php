<?php

namespace App\Modules\Sales\Http\Controllers\Web;

use App\Modules\Sales\Actions\CloseMonth;
use App\Modules\Sales\Actions\ReopenMonth;
use App\Modules\Sales\Http\Requests\MonthLockRequest;
use DomainException;
use Illuminate\Http\RedirectResponse;

class MonthLockController
{
    public function close(MonthLockRequest $request, CloseMonth $close): RedirectResponse
    {
        try {
            $close->handle($request->month(), $request->user(), $request->validated('note'));
        } catch (DomainException $e) {
            return back()->withErrors(['month' => $e->getMessage()]);
        }

        return back()->with('status', $request->month()->format('F Y').' is closed. Its imports, stock, invoices, payments and payroll are locked; payroll is kept as it stands now.');
    }

    public function reopen(MonthLockRequest $request, ReopenMonth $reopen): RedirectResponse
    {
        try {
            $reopen->handle($request->month(), $request->validated('reason'));
        } catch (DomainException $e) {
            return back()->withErrors(['month' => $e->getMessage()]);
        }

        return back()->with('status', $request->month()->format('F Y').' is open again. Close it once the changes are done.');
    }
}
