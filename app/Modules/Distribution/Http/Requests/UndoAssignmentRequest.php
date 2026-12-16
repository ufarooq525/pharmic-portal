<?php

namespace App\Modules\Distribution\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

class UndoAssignmentRequest extends FormRequest
{
    protected ?Permission $permission = Permission::CustomersAssign;

    public function rules(): array
    {
        return ['token' => ['required', 'uuid']];
    }
}
