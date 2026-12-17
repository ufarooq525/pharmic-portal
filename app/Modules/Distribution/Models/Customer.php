<?php

namespace App\Modules\Distribution\Models;

use App\Modules\Imports\Parsers\PdfImportReader;
use App\Modules\Sales\Models\SaleLine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['first_seen' => 'date', 'last_seen' => 'date', 'ledger_categories' => 'array', 'ledger_active' => 'boolean', 'opening_balance' => 'float'];
    }

    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    public function saleLines(): HasMany
    {
        return $this->hasMany(SaleLine::class);
    }

    public function billingLabel(): string
    {
        return $this->name.($this->area ? ', '.$this->area : '');
    }

    public function scopeMatchingName(Builder $query, string $pattern): void
    {
        $query->where(fn ($names) => $names->whereLike('name', $pattern)
            ->orWhereExists(fn ($history) => $history->selectRaw('1')->from('customer_name_history')
                ->whereColumn('customer_id', 'customers.id')->whereLike('previous_name', $pattern)));
    }

    /** The register key: the distributor's customer code, or normalised name + area when the layout prints no codes. */
    public static function matchKey(?string $code, string $name, ?string $area): string
    {
        return $code ?: PdfImportReader::normalise($name).'|'.($area ?? '');
    }

    /** The customer's default medical rep: at most one (unique per customer), share_percent always 100. */
    public function medicalReps(): BelongsToMany
    {
        return $this->belongsToMany(MedicalRep::class)->withPivot('share_percent')->withTimestamps();
    }
}
