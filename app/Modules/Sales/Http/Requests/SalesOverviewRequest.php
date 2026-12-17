<?php

namespace App\Modules\Sales\Http\Requests;

use App\Support\Http\Requests\FormRequest;
use App\Support\Period;
use Carbon\CarbonImmutable;

/** Sales overview filters (one month): distributor, product, medical rep; the user's distributor scope always applies. */
class SalesOverviewRequest extends FormRequest
{
    public function rules(): array
    {
        return ($this->routeIs('dashboard') ? ['range' => ['sometimes', 'in:month,ytd,fytd']] : []) + [
            'distributor' => ['nullable', 'integer'],
            'product' => ['nullable', 'integer'],
            'rep' => ['nullable', 'integer'],
        ];
    }

    /** @return array{distributor: ?int, product: ?int, rep: ?int, scope: ?list<int>} */
    public function filters(): array
    {
        return [
            'distributor' => $this->query('view') === 'direct' ? null : ($this->integer('distributor') ?: null),
            'product' => $this->integer('product') ?: null,
            'rep' => $this->integer('rep') ?: null,
            'scope' => $this->visibleDistributorIds(),
        ];
    }

    public function period(): CarbonImmutable
    {
        return Period::fromRequest($this);
    }
}
