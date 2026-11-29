<?php

namespace App\Modules\Imports\Models;

use App\Modules\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportRow extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['units' => 'float', 'bonus' => 'float', 'trade_price' => 'float', 'value' => 'float', 'as_read' => 'array', 'edited_at' => 'datetime'];
    }

    /** Changed by the operator after reading: a corrected line, or one the operator added. */
    public function wasEdited(): bool
    {
        return $this->edited_at !== null;
    }

    /** Added by the operator: nothing was read from the PDF for it. */
    public function wasAdded(): bool
    {
        return $this->edited_at !== null && $this->as_read === null;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
