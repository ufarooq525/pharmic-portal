<?php

namespace App\Modules\Ledger\Http\Controllers\Web;

use App\Models\User;
use App\Modules\Ledger\Actions\CancelCashChallan;
use App\Modules\Ledger\Actions\MakeCashChallan;
use App\Modules\Ledger\Actions\ReceiveCashChallan;
use App\Modules\Ledger\Http\Requests\CashChallanRequest;
use App\Modules\Ledger\Models\CashChallan;
use App\Modules\Ledger\Repositories\SalesmanCash;
use App\Support\Period;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Each salesman's cash ledger and the daily challans they hand in with the cash. */
class SalesmanCashController
{
    public function __construct(private readonly SalesmanCash $cash) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        // Only the office (who can remove payments) sees everyone's cash; a salesman sees their own.
        $office = $user->can('ledger.remove');
        $summary = $this->cash->summary($office ? null : $user->id);
        $chosen = $office ? ($request->integer('salesman') ?: $summary->first()?->id) : $user->id;
        $salesman = $chosen ? User::find($chosen) : null;
        $period = Period::fromRequest($request);

        $showChallans = $request->query('view') === 'challans';
        $status = $request->query('status');
        if (! in_array($status, ['waiting', 'received'], true)) {
            $status = 'all';
        }

        return view('ledger::cash', [
            'showChallans' => $showChallans,
            'waiting' => $salesman ? $this->cash->waitingCount($salesman) : 0,
            'status' => $status,
            'office' => $office, 'summary' => $summary, 'salesman' => $salesman, 'period' => $period,
            'ledger' => $salesman && ! $showChallans ? $this->cash->ledger($salesman, $period->startOfMonth(), $period->endOfMonth()->min(today()->toImmutable())->max($period->startOfMonth())) : null,
            'challans' => $salesman && $showChallans ? $this->cash->challans($salesman, $status) : null,
            'loose' => $salesman ? round((float) $this->cash->loose($salesman, today()->toImmutable())->sum('p.amount'), 2) : 0,
        ]);
    }

    public function store(CashChallanRequest $request, MakeCashChallan $make): RedirectResponse
    {
        try {
            $challan = $make->handle($request->salesman(), $request->day(), $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['challan_date' => $e->getMessage()])->withInput();
        }

        return redirect()->route('ledger.cash', ['view' => 'challans', 'salesman' => $challan->collected_by, 'period' => $challan->challan_date->format('Y-m')])
            ->with('status', "Challan {$challan->number} made for ".fmt_rs($challan->amount, 2).'. Print it and hand it in with the cash.');
    }

    public function receive(Request $request, CashChallan $challan, ReceiveCashChallan $receive): RedirectResponse
    {
        try {
            $receive->handle($challan, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['challan' => $e->getMessage()]);
        }

        return back()->with('status', "Challan {$challan->number} received: ".fmt_rs($challan->amount, 2).' cleared from '.$challan->salesman->name.'’s cash.');
    }

    public function cancel(Request $request, CashChallan $challan, CancelCashChallan $cancel): RedirectResponse
    {
        abort_unless($request->user()->can('ledger.remove') || $challan->collected_by === $request->user()->id, 403);
        try {
            $cancel->handle($challan);
        } catch (DomainException $e) {
            return back()->withErrors(['challan' => $e->getMessage()]);
        }

        return back()->with('status', "Challan {$challan->number} cancelled. Its payments are back in hand.");
    }

    public function print(Request $request, CashChallan $challan): View
    {
        abort_unless($request->user()->can('ledger.remove') || $challan->collected_by === $request->user()->id, 403);

        return view('ledger::cash-print', [
            'challan' => $challan->load(['salesman:id,name', 'receivedBy:id,name', 'payments.customer:id,name', 'payments.distributor:id,name']),
        ]);
    }
}
