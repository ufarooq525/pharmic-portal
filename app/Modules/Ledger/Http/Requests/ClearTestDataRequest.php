<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Support\Http\Requests\FormRequest;

/** Only a Super admin may wipe test data, and only after typing CLEAR. */
class ClearTestDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isOwner();
    }

    public function rules(): array
    {
        return ['confirm' => ['required', 'in:CLEAR']];
    }

    public function messages(): array
    {
        return ['confirm.required' => 'Type CLEAR to confirm.', 'confirm.in' => 'Type CLEAR, in capitals, to confirm.'];
    }
}
