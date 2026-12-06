<?php

namespace App\Modules\Distribution\Http\Controllers\Web;

use App\Modules\Distribution\Actions\AssignCustomerReps;
use App\Modules\Distribution\Actions\SaveDirectCustomer;
use App\Modules\Distribution\Http\Requests\SaveDirectCustomerRequest;
use App\Modules\Distribution\Models\Distributor;
use DomainException;
use App\Modules\Distribution\Enums\CustomerFilter;
use App\Modules\Distribution\Http\Requests\AssignRepsRequest;
use App\Modules\Distribution\Http\Requests\AssignRepsToManyRequest;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Repositories\CustomerRepository;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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
    ) {}

    public function index(Request $request): View
    {
        $period = Period::fromRequest($request);
        $filter = CustomerFilter::tryFrom((string) $request->query('status')) ?? CustomerFilter::All;
        $distributorId = $request->integer('distributor') ?: null;
        $search = trim((string) $request->query('q'));
        $allowed = $request->user()->visibleDistributorIds();
        $base = $this->customers->base($allowed, $distributorId, $search);

        return view('distribution::customers', [
            'period' => $period,
            'customers' => $this->customers->list($base, $filter, $period),
            'status' => $filter->value,
            'statuses' => CustomerFilter::options(),
            'counts' => $this->customers->counts($base, $period),
            'distributors' => $this->distributors->visible($allowed, ['id', 'name'], withDirect: true),
            'reps' => $this->reps->withTerritory(activeOnly: true),
            'distributorId' => $distributorId,
            'search' => $search,
            'canAssign' => $request->user()->can('customers.assign'),
            'canAddDirect' => $request->user()->can('customers.add') && $request->user()->canSeeDistributor(Distributor::direct()->id),
            'addingDirect' => $request->query('add') === 'direct',
            'editingDirect' => ($id = $request->integer('edit_direct')) ? Customer::whereKey($id)->whereHas('distributor', fn ($q) => $q->where('is_direct', true))->with('medicalReps:id')->first() : null,
            'directId' => Distributor::direct()->id,
        ]);
    }

    /** Adds one of the company's own customers; next stop is usually their first invoice. */
    public function storeDirect(SaveDirectCustomerRequest $request, SaveDirectCustomer $save): RedirectResponse
    {
        try {
            $customer = $save->handle($request->safe()->only(['name', 'area', 'code', 'phone']), $request->repIds());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['name' => $e->getMessage()]);
        }

        return redirect()->route('customers.index', ['distributor' => $customer->distributor_id, 'q' => $customer->name])
            ->with('status', "{$customer->name} is added as a direct customer. Invoice them from Invoices → Bill to → Direct customers.");
    }

    public function updateDirect(SaveDirectCustomerRequest $request, Customer $customer, SaveDirectCustomer $save): RedirectResponse
    {
        try {
            $save->handle($request->safe()->only(['name', 'area', 'code', 'phone']), $request->repIds(), $customer);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['name' => $e->getMessage()]);
        }

        return back()->with('status', "{$customer->fresh()->name} is saved.");
    }

    public function assignReps(AssignRepsRequest $request, Customer $customer, AssignCustomerReps $assign): RedirectResponse
    {
        abort_unless($request->user()->canSeeDistributor($customer->distributor_id), 403);
        $assign->handle($customer, $request->repIds());

        return back()->with('status', $request->repIds() ? "{$customer->name} is now linked to its rep." : "{$customer->name} no longer has a rep.");
    }

    /** Assigns the chosen rep (or two, 50/50) to every ticked customer the user may see. */
    public function assignRepsToMany(AssignRepsToManyRequest $request, AssignCustomerReps $assign): RedirectResponse
    {
        $customers = Customer::whereIn('id', $request->validated('customers'))->get()
            ->filter(fn (Customer $c) => $request->user()->canSeeDistributor($c->distributor_id));
        abort_if($customers->isEmpty(), 403);

        $customers->each(fn (Customer $c) => $assign->handle($c, $request->repIds()));
        $n = $customers->count();

        return back()->with('status', "{$n} ".str('customer')->plural($n).' now '.($n === 1 ? 'has' : 'have').' '.(count($request->repIds()) === 2 ? 'these two reps (50/50).' : 'this rep.'));
    }
}
