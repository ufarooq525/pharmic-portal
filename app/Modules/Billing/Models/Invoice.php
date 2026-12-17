<?php

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    protected $guarded = ['id'];

    // The approved print view checks ledger access before showing account figures.
    protected $hidden = ['print_snapshot'];

    protected function casts(): array
    {
        return [
            'print_snapshot' => 'array', 'kind' => InvoiceKind::class, 'status' => InvoiceStatus::class, 'period' => 'date', 'issued_on' => 'date', 'issued_at' => 'datetime', 'cancelled_at' => 'datetime',
            'discount_percent' => 'float', 'discount_amount' => 'float',
            'units' => 'float', 'bonus' => 'float', 'value' => 'float', 'sales_tax' => 'float', 'withholding_tax' => 'float', 'total' => 'float',
        ];
    }

    public function repLabel(): string
    {
        return $this->lines->map(fn ($line) => ($line->rep_source === null ? $this->medicalRep : $line->creditedRep)?->name ?? 'No medical rep')
            ->unique()->implode(', ');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** The medical rep whose incentive this invoice counts for (none for a transfer out). */
    public function medicalRep(): BelongsTo
    {
        return $this->belongsTo(MedicalRep::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function creditNote(): HasOne
    {
        return $this->hasOne(self::class, 'credit_note_for_id');
    }

    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    public function replacement(): HasOne
    {
        return $this->hasOne(self::class, 'replaces_id');
    }

    public function creditNoteFor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credit_note_for_id');
    }

    public function isCreditNote(): bool
    {
        return $this->kind === InvoiceKind::CreditNote;
    }

    /** A transfer out, or the credit note that cancels one: stock only, no account. */
    public function isTransferOut(): bool
    {
        return $this->kind === InvoiceKind::TransferOut || ($this->isCreditNote() && ! $this->distributor_id);
    }

    /** Credit notes and return invoices take money off the account; invoices add it. */
    public function account(): string
    {
        return $this->customer_id && $this->distributor?->is_direct ? 'c:'.$this->customer_id : 'd:'.$this->distributor_id;
    }

    public function billTo(): string
    {
        if ($this->bill_to_snapshot !== null) {
            return $this->bill_to_snapshot;
        }

        if (! $this->distributor_id) {
            return 'Transfer out (no account)';
        }

        return $this->customer
            ? $this->customer->billingLabel()
            : $this->distributor->name.', '.$this->distributor->city;
    }
}
