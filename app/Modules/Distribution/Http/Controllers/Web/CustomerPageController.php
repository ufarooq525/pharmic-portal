<?php

namespace App\Modules\Distribution\Http\Controllers\Web;

use App\Modules\Catalog\Repositories\ProductRepository;
use App\Modules\Distribution\Actions\AssignCustomerGroup;
use App\Modules\Distribution\Actions\AssignCustomerRep;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Actions\SetAccountStatus;
use App\Modules\Distribution\Actions\UndoCustomerAssignment;
use App\Modules\Distribution\Enums\CustomerFilter;
use App\Modules\Distribution\Http\Requests\AccountStatusRequest;
use App\Modules\Distribution\Http\Requests\AssignRepsRequest;
use App\Modules\Distribution\Http\Requests\AssignRepsToManyRequest;
use App\Modules\Distribution\Http\Requests\SaveDirectCustomerRequest;
use App\Modules\Distribution\Http\Requests\UndoAssignmentRequest;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Repositories\CustomerRepository;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Support\Http\CsvDownload;
use App\Support\Period;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The customer register. Customers come from the distributors' monthly files and are never
 * deleted: one that stops buying shows as "no purchase", and after three empty months as inactive.
 */
class CustomerPageController
{
    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly DistributorRepository $distributors,
        private readonly MedicalRepRepository $reps,
        private readonly ProductRepository $products,
    ) {}

    /** The list as a CSV that opens in Excel: every customer matching the filters, with the month's figures. */
    public function export(Request $request): StreamedResponse
    {
        [$period, $filter, $base, $filters] = $this->query($request);
        $rows = collect($this->customers->list($base, $filter, $period, productId: $filters['product'], all: true)->items())->map(fn (Customer $c) => [
            $c->name, $c->code, $c->area, $c->distributor->name, $c->medicalReps->first()?->name ?? 'Not assigned',
            (float) $c->month_units, (float) $c->month_bonus, (float) $c->month_value, (float) $c->month_sales_tax, (float) $c->month_wht, $c->last_seen->format('M Y'),
        ])->all();

        return CsvDownload::make('distributor-customers-'.$period->format('Y-m').'.csv',
            ['Customer', 'Code', 'Area', 'Distributor', 'Medical rep', 'Units', 'Bonus', 'Sales at trade price', 'Sales tax', 'WHT', 'Last bought'], $rows);
    }

    /** @return array{0: CarbonImmutable, 1: CustomerFilter, 2: Builder, 3: array{distributor: ?int, product: ?int, rep: ?int}} */
    private function query(Request $request): array
    {
        $filters = [
            'distributor' => $request->integer('distributor') ?: null,
            'product' => $request->integer('product') ?: null,
            'rep' => $request->integer('rep') ?: null,
        ];
        $period = Period::fromRequest($request);
        $base = $this->customers->base($request->user()->visibleDistributorIds(), $filters['distributor'], trim((string) $request->query('q')), $filters['rep']);
        if ($request->integer('focus')) {
            $base->whereKey($request->integer('focus'));
        }
        // A product filter narrows the list to the customers who bought that product in the month.
        if ($filters['product']) {
            $base->whereHas('saleLines', fn ($q) => $q->where('product_id', $filters['product'])->whereDate('period', $period));
        }

        return [$period, CustomerFilter::tryFrom((string) $request->query('status')) ?? CustomerFilter::All, $base, $filters];
    }

    public function index(Request $request): View
    {
        [$period, $filter, $base, $filters] = $this->query($request);

        $directId = Distributor::direct()->id;
        $canAddDirect = $request->user()->can('customers.add') && $request->user()->canSeeDistributor($directId);

        return view('distribution::customers', [
            'period' => $period,
            'customers' => $customers = $this->customers->list($base, $filter, $period, productId: $filters['product'], all: $request->boolean('print'), byArea: $request->query('sort') === 'area'),
            'matchingIds' => $request->user()->can('customers.assign') && $customers->hasPages() ? $this->customers->matchingIds($base, $filter, $period) : [],
            'sort' => $request->query('sort') === 'area' ? 'area' : 'name',
            'totals' => $this->customers->totals($base, $filter, $period, $filters['product']),
            'filters' => $filters,
            'products' => $this->products->all(['id', 'name'], orderBy: 'name'),
            'repOptions' => $this->reps->all(['id', 'name'], orderBy: 'name'),
            'status' => $filter->value,
            'statuses' => CustomerFilter::options(),
            'counts' => $this->customers->counts($base, $period),
            'distributors' => $this->distributors->visible($request->user()->visibleDistributorIds(), ['id', 'name'], withDirect: true),
            'reps' => $this->reps->withTerritory(activeOnly: true),
            'distributorId' => $filters['distributor'],
            'search' => trim((string) $request->query('q')),
            'canAssign' => $request->user()->can('customers.assign'),
            'canAddDirect' => $canAddDirect,
            'addingDirect' => $request->query('add') === 'direct',
            'editingDirect' => $canAddDirect && ($id = $request->integer('edit_direct')) ? Customer::whereKey($id)->whereHas('distributor', fn ($q) => $q->where('is_direct', true))->with('medicalReps:id')->first() : null,
            'directId' => $directId,
        ]);
    }

    /** Adds one of the company's own customers; next stop is usually their first invoice. */
    public function storeDirect(SaveDirectCustomerRequest $request, SaveDirectCustomer $save): RedirectResponse
    {
        try {
            $customer = $save->handle($request->safe()->only(['name', 'area', 'code', 'phone']), $request->repId(), opening: $request->opening());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['name' => $e->getMessage()]);
        }

        return redirect()->route('customers.index', ['distributor' => $customer->distributor_id, 'q' => $customer->name])
            ->with('status', "{$customer->name} is added as a direct customer. Invoice them from Invoices → Bill to → Direct customers.");
    }

    public function updateDirect(SaveDirectCustomerRequest $request, Customer $customer, SaveDirectCustomer $save): RedirectResponse
    {
        try {
            $save->handle($request->safe()->only(['name', 'area', 'code', 'phone']), $request->repId(), $customer, $request->opening());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['name' => $e->getMessage()]);
        }

        return back()->with('status', "{$customer->fresh()->name} is saved.");
    }

    public function status(AccountStatusRequest $request, Customer $customer, SetAccountStatus $change): RedirectResponse
    {
        $change->handle($customer, $request->boolean('active'));

        return back()->with('status', $customer->name.($customer->ledger_active ? ' reactivated.' : ' marked inactive. All records kept.'));
    }

    public function assignReps(AssignRepsRequest $request, Customer $customer, AssignCustomerRep $assign): RedirectResponse
    {
        abort_unless($request->user()->canSeeDistributor($customer->distributor_id), 403);
        $assign->handle($customer, $request->repId());

        return back()->with('status', $request->repId() ? "{$customer->name} is now linked to its rep." : "{$customer->name} no longer has a rep.");
    }

    /** Assigns the chosen rep to every ticked customer the user may see. */
    public function assignRepsToMany(AssignRepsToManyRequest $request, AssignCustomerGroup $assign): RedirectResponse
    {
        $rep = $request->repId();
        $previous = $assign->handle($request->user(), $request->validated('customers'), $rep);
        $n = count($previous);
        if (! $n) {
            return back()->with('status', 'These customers already have this rep.');
        }

        $token = (string) Str::uuid();
        $request->session()->put('assignment_undo', [
            'token' => $token, 'user' => $request->user()->id, 'expires' => now()->addSeconds(15)->timestamp,
            'previous' => $previous, 'rep' => $rep,
        ]);

        return back()->with('undo_token', $token)
            ->with('status', 'Rep assigned to '.$n.' '.str('customer')->plural($n).'.');
    }

    public function undoAssignment(UndoAssignmentRequest $request, UndoCustomerAssignment $undo): RedirectResponse
    {
        $snapshot = $request->session()->get('assignment_undo');
        if (! $snapshot || $snapshot['user'] !== $request->user()->id
            || ! hash_equals($snapshot['token'], $request->validated('token'))
            || now()->timestamp >= $snapshot['expires']) {
            return back()->withErrors(['undo' => 'Undo has expired. Check the current assignments.']);
        }

        $request->session()->forget('assignment_undo');
        try {
            $undo->handle($request->user(), $snapshot['previous'], $snapshot['rep']);
        } catch (DomainException $e) {
            return back()->withErrors(['undo' => $e->getMessage()]);
        }

        return back()->with('status', 'Previous rep assignments restored.');
    }
}
