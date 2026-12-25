<?php

namespace App\Modules\Sales\Http\Requests;

use App\Modules\Sales\Support\ReportRange;
use App\Support\Http\Requests\FormRequest;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cookie;

/**
 * Report choices from the query string: when (a range), for whom (a customer: a distributor or a direct
 * customer; a product; a medical rep). The user's distributor scope always applies. A report opened
 * with no choices opens with the ones last used in this browser (see savedChoices / remember).
 */
class ReportRequest extends FormRequest
{
    private const CHOICES = ['range', 'from', 'to', 'account', 'product', 'rep', 'channel', 'group'];

    private const COOKIE = 'report_choices';

    /** The choices last used in this browser, when this request names none (then the page opens with them). */
    public function savedChoices(): ?array
    {
        if (array_filter($this->only(self::CHOICES), fn ($v) => filled($v))) {
            return null;
        }
        $saved = json_decode((string) $this->cookie(self::COOKIE), true);

        return is_array($saved) && $saved ? array_intersect_key($saved, array_flip(self::CHOICES)) : null;
    }

    /** Remember these choices (always with the dates, so "Clear all" on a filter sticks). */
    public function remember(): void
    {
        $choices = ['range' => $this->input('range', 'month')] + array_filter($this->only(self::CHOICES), fn ($v) => filled($v));
        if (json_decode((string) $this->cookie(self::COOKIE), true) !== $choices) {
            Cookie::queue(self::COOKIE, json_encode($choices), 60 * 24 * 365);
        }
    }

    public function rules(): array
    {
        return [
            'range' => ['nullable', 'in:'.implode(',', array_keys(ReportRange::PRESETS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'account' => ['nullable', 'regex:/^[dc]:\d+$/'],
            'distributor' => ['nullable', 'integer'],
            'product' => ['nullable', 'integer'],
            'channel' => ['nullable', 'in:direct,files,distributor'],
            'group' => ['nullable', 'in:product,account,rep,month,items'],
            'rep' => ['nullable', 'integer'],
        ];
    }

    /** @return array{account: ?string, product: ?int, rep: ?int, scope: ?list<int>, channel: ?string, group: string} */
    public function filters(): array
    {
        // Older links say ?distributor=12: the same as the distributor's account.
        $account = $this->input('account') ?: (($d = $this->integer('distributor')) ? "d:$d" : null);

        return [
            'account' => $account,
            'product' => $this->integer('product') ?: null,
            // Profit alone offers a drill-down for lines with no recorded rep.
            'rep' => $this->route('type') === 'profit' && $this->input('rep') === '0' ? 0 : ($this->integer('rep') ?: null),
            'scope' => $this->visibleDistributorIds(),
            'channel' => $this->validated('channel'),
            'group' => $this->validated('group') ?: 'product',
        ];
    }

    public function period(): CarbonImmutable
    {
        return Period::fromRequest($this);
    }

    public function range(): ReportRange
    {
        return ReportRange::fromRequest($this, $this->period());
    }
}
