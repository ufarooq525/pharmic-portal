<?php

namespace App\Modules\Sales\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period' => 'date', 'bonus_from_file' => 'boolean'];
    }

    /** Only lines posted before product credit follow the customer's current default. */
    public function scopeCreditedTo(Builder $query, int $rep): void
    {
        $query->where(fn ($q) => $q->where('sale_lines.credited_rep_id', $rep)
            ->orWhere(fn ($legacy) => $legacy->whereNull('sale_lines.rep_source')
                ->whereHas('customer.medicalReps', fn ($r) => $r->whereKey($rep))));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }
}
