<?php

namespace App\Modules\Distribution\Http\Controllers;

use App\Modules\Distribution\Actions\AssignCustomerRep;
use App\Modules\Distribution\Http\Requests\AssignRepsApiRequest;
use App\Modules\Distribution\Http\Resources\CustomerResource;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Repositories\CustomerRepository;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController
{
    public function index(Request $request, CustomerRepository $customers): AnonymousResourceCollection
    {
        $list = $customers->base($request->user()->visibleDistributorIds(), $request->integer('distributor_id') ?: null, $request->string('search')->trim()->toString())
            ->with(['distributor', 'medicalReps:id,name,phone,is_active'])
            ->when($request->boolean('without_rep'), fn ($q) => $q->doesntHave('medicalReps'))
            ->orderBy('name')->paginate(50)->withQueryString();

        return CustomerResource::collection($list);
    }

    /** Sets the customer's one medical rep (null removes it). */
    public function assignReps(AssignRepsApiRequest $request, Customer $customer, AssignCustomerRep $assign): CustomerResource
    {
        $assign->handle($customer, $request->repId());

        return new CustomerResource($customer->load('medicalReps:id,name,phone,is_active'));
    }
}
