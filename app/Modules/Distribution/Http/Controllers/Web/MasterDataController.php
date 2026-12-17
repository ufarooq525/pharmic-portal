<?php

namespace App\Modules\Distribution\Http\Controllers\Web;

use App\Modules\Distribution\Actions\SaveMedicalRep;
use App\Modules\Distribution\Actions\SetRepStatus;
use App\Modules\Distribution\Http\Requests\AccountStatusRequest;
use App\Modules\Distribution\Http\Requests\SaveMedicalRepRequest;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Distribution\Repositories\ProductAliasRepository;
use App\Modules\Distribution\Repositories\SalaryRepository;
use App\Support\Paginate;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Medical reps page and the Distributors → Name matching tab. */
class MasterDataController
{
    public function __construct(private readonly MedicalRepRepository $reps) {}

    public function reps(Request $request, SalaryRepository $salaries): View
    {
        return view('distribution::reps', [
            'reps' => $reps = $this->reps->withTerritory(),
            'rates' => $salaries->rates(CarbonImmutable::today()),
            'history' => $request->user()->can('reps.edit') && $request->integer('edit') ? $salaries->history($request->integer('edit')) : collect(),
            'repsPage' => Paginate::collection($reps, 25),
            'territories' => $this->reps->territories(),
            'linked' => $this->reps->customerCounts(),
            'canEdit' => $request->user()->can('reps.edit'),
            'editing' => $request->integer('edit') ?: null,
        ]);
    }

    public function storeRep(SaveMedicalRepRequest $request, SaveMedicalRep $save): RedirectResponse
    {
        $rep = $save->handle($request->validated());

        return redirect()->route('reps.index')->with('status', "{$rep->name} added to {$rep->territory->name}.");
    }

    public function updateRep(SaveMedicalRepRequest $request, MedicalRep $rep, SaveMedicalRep $save): RedirectResponse
    {
        $save->handle($request->validated() + ['is_active' => $request->boolean('is_active')], $rep);

        return redirect()->route('reps.index')->with('status', "{$rep->name} updated.");
    }

    public function repStatus(AccountStatusRequest $request, MedicalRep $rep, SetRepStatus $change): RedirectResponse
    {
        $change->handle($rep, $request->boolean('active'));

        return back()->with('status', $rep->name.($rep->is_active ? ' restored.' : ' marked inactive. Customer links kept.'));
    }

    public function aliases(Request $request, ProductAliasRepository $aliases, DistributorRepository $distributors): View
    {
        $distributorId = $request->integer('distributor') ?: null;

        return view('distribution::aliases', [
            'distributors' => $distributors->visible(null, ['id', 'name']),
            'distributorId' => $distributorId,
            'aliases' => $aliases->list($distributorId),
            'canEdit' => $request->user()->can('distributors.unlink'),
        ]);
    }
}
