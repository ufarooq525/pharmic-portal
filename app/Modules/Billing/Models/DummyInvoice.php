<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;

/** A printable document with its own sequence. Never a source of invoice or stock entries. */
class DummyInvoice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'items' => 'array', 'print_snapshot' => 'array',
            'discount_percent' => 'float', 'total' => 'float'];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }
}
