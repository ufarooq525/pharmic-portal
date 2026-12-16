<?php

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

class UserStatusRequest extends FormRequest
{
    protected ?Permission $permission = Permission::UsersManage;

    public function rules(): array
    {
        return ['active' => ['required', 'boolean']];
    }
}
