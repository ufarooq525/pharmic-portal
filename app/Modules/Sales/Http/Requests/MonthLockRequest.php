<?php

namespace App\Modules\Sales\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;
use Carbon\CarbonImmutable;

/** Closing a month (optional note) or reopening one (a reason is required, it goes in the activity log). */
class MonthLockRequest extends FormRequest
{
    protected ?Permission $permission = Permission::MonthsClose;

    public function rules(): array
    {
        return $this->routeIs('months.reopen')
            ? ['reason' => ['required', 'string', 'max:255']]
            : ['note' => ['nullable', 'string', 'max:255']];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Say why the month is being reopened; it is kept in the activity log.'];
    }

    public function month(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', (string) $this->route('month'));
    }
}
