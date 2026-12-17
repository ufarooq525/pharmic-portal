<?php

namespace App\Modules\Sales\Http\Requests;

use App\Modules\Sales\Support\ReportRange;
use App\Support\Http\Requests\FormRequest;
use App\Support\Period;

class RepPerformanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $this->routeIs('my.index') ? $user->isMedicalRep() && $user->medical_rep_id : $user->hasPermission('dashboard.view');
    }

    public function rules(): array
    {
        return ['whole_files' => ['nullable', 'boolean'], 'range' => ['nullable', 'in:month,ytd,fytd'], 'rep' => ['nullable', 'integer', 'min:1']];
    }

    public function range(): ReportRange
    {
        return ReportRange::fromRequest($this, Period::fromRequest($this));
    }

    public function canPreview(): bool
    {
        return $this->visibleDistributorIds() === null && $this->user()->can('payroll.view')
            && $this->user()->can('invoices.view') && $this->user()->can('imports.view');
    }
}
