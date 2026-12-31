<?php

namespace App\Modules\Distribution\Http\Controllers\Web;

use App\Modules\Catalog\Repositories\ProductRepository;
use App\Modules\Distribution\Actions\AssignCustomerGroup;
use App\Modules\Distribution\Actions\AssignCustomerRep;
use App\Modules\Distribution\Actions\RenameImportedCustomer;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Actions\SetAccountStatus;
use App\Modules\Distribution\Actions\UndoCustomerAssignment;
use App\Modules\Distribution\Enums\CustomerFilter;
use App\Modules\Distribution\Http\Requests\AccountStatusRequest;
use App\Modules\Distribution\Http\Requests\AssignRepsRequest;
use App\Modules\Distribution\Http\Requests\AssignRepsToManyRequest;
use App\Modules\Distribution\Http\Requests\RenameImportedCustomerRequest;
use App\Modules\Distribution\Http\Requests\SaveDirectCustomerRequest;
use App\Modules\Distribution\Http\Requests\UndoAssignmentRequest;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Repositories\CustomerRepository;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Ledger\Repositories\AccountDirectory;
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
 * The two registers share controls but their customer queries, counts and exports stay separate.
 * "All customers" lists both, so one medical rep's direct and distributor sales show customer by customer.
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
    public function export(Request $request, AccountDirectory $directory): StreamedResponse
    {
        [$period, $filter, $base, $filters, $direct, $directId, $all] = $this->query($request);
        $customers = $this->customers->list($base, $filter, $period, productId: $filters['product'], repId: $filters['rep'], all: true)->items();
        // As on the page: direct customers' current balance, for users who can see the ledger.
        $canLedger = $direct && $request->user()->can('ledger.view');
        $balances = $canLedger ? $directory->customerBalances($directId, array_map(fn (Customer $c) => $c->id, $customers)) : [];
        $balance = fn (Customer $c) => (float) ($balances[$c->id] ?? 0);
        $rows = collect($customers)->map(fn (Customer $c) => [
            $c->name, $c->code, $c->area, $direct ? $c->phone : ($c->distributor_id === $directId ? 'Direct' : $c->distributor->name),
            ...($canLedger ? [abs($balance($c)), $balance($c) < 0 ? 'Paid in advance' : ($balance($c) > 0 ? 'Outstanding' : 'Settled')] : []),
            $c->medicalReps->first()?->name ?? 'Not assigned',
            (float) $c->month_units, (float) $c->month_bonus, (float) $c->month_value,
            ...($direct ? [] : [(float) $c->month_discount, round($c->month_value - $c->month_discount, 2)]),
            (float) $c->month_sales_tax, (float) $c->month_wht, $c->last_seen->format('M Y'),
        ])->all();

        return CsvDownload::make(($direct ? 'direct-customers-' : ($all ? 'all-customers-' : 'distributor-customers-')).$period->format('Y-m').'.csv',
            ['Customer', 'Code', 'Area', $direct ? 'Phone' : ($all ? 'Bought from' : 'Distributor'), ...($canLedger ? ['Current balance', 'Balance status'] : []), 'Default medical rep', 'Units', 'Bonus', ...($direct ? ['Sales at trade price'] : ['Gross sales', 'Discount (10%)', 'Net sales']), 'Sales tax', 'WHT', $direct ? 'Last recorded month' : 'Last bought'], $rows);
    }

    /** @return array{0: CarbonImmutable, 1: CustomerFilter, 2: Builder, 3: array{distributor: ?int, product: ?int, rep: ?int}, 4: bool, 5: int, 6: bool} */
    private function query(Request $request): array
    {
        $directId = Distributor::direct()->id;
        $all = $request->routeIs('customers.all.index') || $request->query('register') === 'all';
        $direct = ! $all && $this->customers->isDirectRegister($request, $directId);
        abort_if($direct && ! $request->user()->canSeeDistributor($directId), 403);
        $filters = [
            'distributor' => $direct || $all ? null : ($request->integer('distributor') ?: null),
            'product' => $request->integer('product') ?: null,
            'rep' => $request->integer('rep') ?: null,
        ];
        $period = Period::fromRequest($request);
        $base = $this->customers->base($request->user()->visibleDistributorIds(), $filters['distributor'], trim((string) $request->query('q')), $filters['rep'], $period);
        // All customers keeps both; the user's distributor scope still applies through base().
        if (! $all) {
            $base->where('distributor_id', $direct ? '=' : '!=', $directId);
        }
        if ($request->integer('focus')) {
            $base->whereKey($request->integer('focus'));
        }
        // A product filter narrows the list to the customers who bought that product in the month.
        if ($filters['product']) {
            $base->whereHas('saleLines', fn ($q) => $q->where('product_id', $filters['product'])->whereDate('period', $period)->when($filters['rep'], fn ($lines, $id) => $lines->creditedTo($id)));
        }

        $filter = CustomerFilter::tryFrom((string) $request->query('status')) ?? CustomerFilter::All;
        if ($direct && ! in_array($filter, [CustomerFilter::All, CustomerFilter::NeedsRep, CustomerFilter::New], true)) {
            $filter = CustomerFilter::All;
        }

        return [$period, $filter, $base, $filters, $direct, $directId, $all];
    }

    public function index(Request $request, AccountDirectory $directory): View
    {
        [$period, $filter, $base, $filters, $direct, $directId, $all] = $this->query($request);
        $canAddDirect = $direct && $request->user()->can('customers.add');
        $canLedger = $direct && $request->user()->can('ledger.view');
        $statuses = CustomerFilter::options();
        if ($direct) {
            $statuses = array_intersect_key($statuses, array_flip(['all', 'needs_rep', 'new']));
        }

        return view('distribution::customers', [
            'period' => $period,
            'customers' => $customers = $this->customers->list($base, $filter, $period, productId: $filters['product'], repId: $filters['rep'], all: $request->boolean('print'), byArea: $request->query('sort') === 'area'),
            'direct' => $direct,
            'all' => $all,
            'canSeeDirect' => $request->user()->canSeeDistributor($directId),
            'canRename' => ! $direct && $request->user()->can('imports.upload'),
            'canLedger' => $canLedger,
            'lastInvoices' => $direct && $request->user()->can('invoices.view')
                ? $this->customers->lastInvoices($directId, $customers->getCollection()->modelKeys()) : [],
            'balances' => $canLedger ? $directory->customerBalances($directId, $customers->getCollection()->modelKeys()) : [],
            'matchingIds' => $request->user()->can('customers.assign') && $customers->hasPages() ? $this->customers->matchingIds($base, $filter, $period) : [],
            'sort' => $request->query('sort') === 'area' ? 'area' : 'name',
            'totals' => $this->customers->totals($base, $filter, $period, $filters['product'], $filters['rep']),
            'filters' => $filters,
            'products' => $this->products->all(['id', 'name'], orderBy: 'name'),
            'repOptions' => $this->reps->all(['id', 'name'], orderBy: 'name'),
            'status' => $filter->value,
            'statuses' => $statuses,
            'counts' => $this->customers->counts($base, $period),
            'distributors' => $this->distributors->visible($request->user()->visibleDistributorIds(), ['id', 'name']),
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

        return redirect()->route('customers.direct.index', ['q' => $customer->name])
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

    public function renameImported(RenameImportedCustomerRequest $request, Customer $customer, RenameImportedCustomer $rename): RedirectResponse
    {
        try {
            $rename->handle($customer, $request->validated('display_name'));
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['display_name' => $e->getMessage()]);
        }

        return back()->with('status', 'Customer name saved. The original file and customer code are unchanged.');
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
