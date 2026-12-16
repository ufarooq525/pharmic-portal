<?php

namespace App\Modules\Ledger\Support;

use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who is billed and who pays: a distributor ("d:5"), or one of the company's own direct customers
 * ("c:42", who belong to the built-in "Direct sales" account). Invoices and payments are booked to
 * an account, and each account has its own ledger.
 */
final class Account
{
    public function __construct(public readonly Distributor $distributor, public readonly ?Customer $customer = null) {}

    public function key(): string
    {
        return $this->customer ? 'c:'.$this->customer->id : 'd:'.$this->distributor->id;
    }

    public function isDirectCustomer(): bool
    {
        return $this->customer !== null;
    }

    public function statusPermission(): string
    {
        return $this->customer ? 'customers.delete' : 'distributors.delete';
    }

    public function profilePermission(): string
    {
        return $this->customer ? 'customers.add' : 'distributors.edit';
    }

    public function name(): string
    {
        return $this->customer?->name ?? $this->distributor->name;
    }

    /** The line under the name: a distributor's city, a direct customer's area. */
    public function sub(): string
    {
        return $this->customer ? trim('Direct customer'.($this->customer->area ? ' · '.$this->customer->area : '')) : $this->distributor->city;
    }

    public function openingBalance(): float
    {
        return (float) ($this->customer ? $this->customer->opening_balance : $this->distributor->opening_balance);
    }

    public function phone(): ?string
    {
        return $this->customer?->phone ?? $this->distributor->phone;
    }

    /** Invoices, return invoices and credit notes booked to this account. */
    public function invoices(Builder $query): Builder
    {
        return $this->customer
            ? $query->where('invoices.customer_id', $this->customer->id)
            : $query->where('invoices.distributor_id', $this->distributor->id);
    }

    public function payments(Builder $query): Builder
    {
        return $this->customer
            ? $query->where('payments.customer_id', $this->customer->id)
            : $query->where('payments.distributor_id', $this->distributor->id)->whereNull('payments.customer_id');
    }

    /**
     * "d:5" or "c:42", only among what the user may see (null = everything). A distributor's own
     * customers are billed through the distributor, so "c:" only finds direct customers.
     */
    public static function fromKey(?string $key, ?array $allowed): ?self
    {
        if (preg_match('/^d:(\d+)$/', (string) $key, $m)) {
            $d = Distributor::sendsFiles()->find((int) $m[1]);

            return $d && ($allowed === null || in_array($d->id, $allowed, true)) ? new self($d) : null;
        }
        if (preg_match('/^c:(\d+)$/', (string) $key, $m)) {
            $c = Customer::with('distributor')->find((int) $m[1]);

            return $c && $c->distributor->is_direct && ($allowed === null || in_array($c->distributor_id, $allowed, true)) ? new self($c->distributor, $c) : null;
        }

        return null;
    }

    /** Every account the user may see: distributors first, then direct customers. @return Collection<int, self> */
    public static function all(?array $allowed): Collection
    {
        // Several parts of one page ask for the same list (the ledger's menu, balances and month table):
        // load it once per request.
        $memo = request()->attributes;
        $key = 'accounts:'.json_encode($allowed);
        if (! $memo->has($key)) {
            $memo->set($key, self::load($allowed));
        }

        return $memo->get($key);
    }

    /** Called after a direct customer is added or changed, so the same request sees them. */
    public static function forget(): void
    {
        $memo = request()->attributes;
        foreach (array_keys($memo->all()) as $key) {
            if (str_starts_with($key, 'accounts:')) {
                $memo->remove($key);
            }
        }
    }

    private static function load(?array $allowed): Collection
    {
        $distributors = Distributor::orderBy('name')->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->get();
        $direct = $distributors->firstWhere('is_direct', true);

        return $distributors->where('is_direct', false)->map(fn ($d) => new self($d))
            ->concat($direct ? Customer::where('distributor_id', $direct->id)->orderBy('name')->get()->map(fn ($c) => new self($direct, $c->setRelation('distributor', $direct))) : [])
            ->values();
    }
}
