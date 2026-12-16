<?php

namespace App\Modules\Ledger\Http\Controllers\Web;

use App\Modules\Catalog\Models\Product;
use App\Modules\Ledger\Actions\ClearTestData;
use App\Modules\Ledger\Actions\SetOpeningBalances;
use App\Modules\Ledger\Http\Requests\ClearTestDataRequest;
use App\Modules\Ledger\Http\Requests\UploadOpeningsRequest;
use App\Modules\Ledger\Support\Account;
use App\Modules\Sales\Actions\SetStartingStock;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Models\StockMovement;
use App\Support\Csv;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Opening balances": the go-live figures, each from a CSV template filled in Excel.
 * What every distributor and direct customer owed on day one, and each product's starting stock.
 */
class OpeningsController
{
    public function index(): View
    {
        $accounts = Account::all(null);
        $stock = StockMovement::where('type', StockMovementType::Opening)
            ->selectRaw('COUNT(DISTINCT product_id) AS products, SUM(units) AS units, MIN(moved_on) AS first_on, MAX(moved_on) AS last_on')->first();

        return view('ledger::openings', [
            'accountCount' => $accounts->count(),
            'withBalance' => $accounts->filter(fn (Account $a) => abs($a->openingBalance()) > 0.004)->count(),
            'balanceTotal' => $accounts->sum(fn (Account $a) => $a->openingBalance()),
            'productCount' => Product::count(),
            'stock' => $stock,
            'testData' => [
                'imports' => DB::table('imports')->count(),
                'invoices' => DB::table('invoices')->count(),
                'payments' => DB::table('payments')->count(),
                'customers' => DB::table('customers')->count(),
            ],
        ]);
    }

    public function balancesTemplate(): StreamedResponse
    {
        return Csv::download('opening-balances.csv', ['account', 'name', 'type', 'opening_balance'],
            Account::all(null)->map(fn (Account $a) => [$a->key(), $a->name(), $a->isDirectCustomer() ? 'Direct customer' : 'Distributor', $this->amount($a->openingBalance())]));
    }

    public function stockTemplate(): StreamedResponse
    {
        $current = StockMovement::where('type', StockMovementType::Opening)->groupBy('product_id')->selectRaw('product_id, SUM(units) AS units')->pluck('units', 'product_id');

        return Csv::download('starting-stock.csv', ['product', 'product_name', 'units'],
            Product::orderBy('name')->get(['id', 'code', 'name'])->map(fn ($p) => [$p->code, $p->name, isset($current[$p->id]) ? $this->amount((float) $current[$p->id]) : '']));
    }

    public function balances(UploadOpeningsRequest $request, SetOpeningBalances $set): RedirectResponse
    {
        try {
            $r = $set->handle($request->file('file'));
        } catch (DomainException $e) {
            return back()->withErrors(['balances' => $e->getMessage()]);
        }

        return back()->with('status', $r['changed']
            ? 'Opening balances saved: '.$r['changed'].' '.str('account')->plural($r['changed']).' changed. The file’s balances total '.fmt_rs($r['total']).'.'
            : 'Nothing changed: every balance in the file was already the same.');
    }

    public function stock(UploadOpeningsRequest $request, SetStartingStock $set): RedirectResponse
    {
        try {
            $r = $set->handle($request->file('file'), $request->startsOn());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['stock' => $e->getMessage()]);
        }

        return back()->with('status', $r['changed']
            ? 'Starting stock saved from '.$request->startsOn()->format('j M Y').': '.$r['changed'].' '.str('product')->plural($r['changed']).' changed, '.fmt_num($r['units']).' units in the file.'
            : 'Nothing changed: every product in the file already had that starting stock on that date.');
    }

    public function clear(ClearTestDataRequest $request, ClearTestData $clear): RedirectResponse
    {
        $removed = $clear->handle();

        return back()->with('status', 'Test data cleared: '.($removed['imports'] ?? 0).' imports, '.($removed['invoices'] ?? 0).' invoices and credit notes, '
            .($removed['payments'] ?? 0).' payments and '.($removed['stock_movements'] ?? 0).' stock entries removed. Opening balances are back to zero. Upload the real opening balances and starting stock next.');
    }

    /** Plain number for Excel: no thousands separator, blank for zero. */
    private function amount(float $v): string
    {
        return abs($v) < 0.004 ? '' : rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
