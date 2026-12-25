<?php

namespace App\Modules\Billing\Models;

use App\Modules\Distribution\Models\MedicalRep;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public function creditedRep(): BelongsTo
    {
        return $this->belongsTo(MedicalRep::class, 'credited_rep_id');
    }

    protected function casts(): array
    {
        return [
            'discount_percent' => 'float', 'discount_amount' => 'float',
            'units' => 'float', 'bonus' => 'float', 'rate' => 'float', 'value' => 'float', 'sales_tax_rate' => 'float',
            'sales_tax' => 'float', 'withholding_tax_rate' => 'float', 'withholding_tax' => 'float', 'total' => 'float',
            'exfp_price' => 'float', 'incentive_rate' => 'float', 'incentive' => 'float', 'bonus_price' => 'float',
        ];
    }
}
