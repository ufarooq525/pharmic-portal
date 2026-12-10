<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;
use Carbon\CarbonImmutable;

/** A filled-in opening-balances or starting-stock CSV; starting stock also needs the go-live date. */
class UploadOpeningsRequest extends FormRequest
{
    protected ?Permission $permission = Permission::MonthsOpenings;

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'starts_on' => [$this->routeIs('openings.stock') ? 'required' : 'prohibited', 'date', 'before_or_equal:today'],
        ];
    }

    public function attributes(): array
    {
        return ['file' => 'CSV file', 'starts_on' => 'go-live date'];
    }

    public function startsOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('starts_on'));
    }
}
