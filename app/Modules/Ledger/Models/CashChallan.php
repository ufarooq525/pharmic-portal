<?php

namespace App\Modules\Ledger\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Cash a salesman collected, handed in on one slip. Received once the office counts it. */
class CashChallan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['challan_date' => 'date', 'amount' => 'float', 'received_at' => 'datetime'];
    }

    public function salesman(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isReceived(): bool
    {
        return $this->received_at !== null;
    }
}
