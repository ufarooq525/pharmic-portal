<?php

namespace App\Modules\Ledger\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierAccount extends Model
{
    protected $fillable = ['name', 'opening_on', 'opening_balance'];

    protected function casts(): array
    {
        return ['opening_on' => 'immutable_date', 'opening_balance' => 'decimal:2'];
    }
}
