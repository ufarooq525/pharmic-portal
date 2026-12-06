<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Support\Http\Requests\FormRequest;
use Illuminate\Validation\Rule;
use Carbon\CarbonImmutable;

/** "to" is "d:5" for a distributor account or "c:42" for one customer; "kind" is invoice or return. */
class IssueInvoiceRequest extends FormRequest
{
    protected ?Permission $permission = Permission::InvoicesIssue;

    public function rules(): array
    {
        return [
            'to' => ['required', 'regex:/^[dc]:\d+$/'],
            'period' => ['required', 'date_format:Y-m'],
            'kind' => ['nullable', Rule::in(array_map(fn ($k) => $k->value, InvoiceKind::issuable()))],
        ];
    }

    /** Invoice (sold) or return invoice (came back). */
    public function kind(): InvoiceKind
    {
        return InvoiceKind::issuableFrom($this->validated('kind'));
    }

    public function period(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $this->validated('period'));
    }

    /** @return array{0: Distributor, 1: ?Customer} */
    public function billTo(): array
    {
        $result = app(InvoiceRepository::class)->resolveBillTo(
            $this->validated('to'),
            app(DistributorRepository::class)->visible($this->visibleDistributorIds()),
        );
        abort_unless($result[0], 403);

        return $result;
    }
}
