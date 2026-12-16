<?php

namespace App\Modules\Access\Http\Requests;

use App\Support\Http\Requests\FormRequest;

class PortalSearchRequest extends FormRequest
{
    public function rules(): array
    {
        return ['q' => ['required', 'string', 'min:2', 'max:100']];
    }
}
