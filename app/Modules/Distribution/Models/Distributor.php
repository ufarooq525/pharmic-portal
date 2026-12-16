<?php

namespace App\Modules\Distribution\Models;

use App\Modules\Distribution\Enums\BonusSource;
use App\Modules\Imports\Enums\ReportLayout;
use App\Modules\Imports\Models\Import;
use App\Modules\Ledger\Models\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A distributor and the profile of its monthly file: which report layout its software prints, the
 * name at the top of the PDF, and where the bonus figure comes from. Every distributor sends a
 * different format, so these checks keep a wrong or changed file from being posted silently.
 */
class Distributor extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ledger_categories' => 'array', 'ledger_active' => 'boolean', 'opening_balance' => 'float', 'layout' => ReportLayout::class, 'bonus_source' => BonusSource::class, 'is_direct' => 'boolean'];
    }

    /** Distributors that send a monthly file: everyone but the built-in "Direct sales" account. */
    public function scopeSendsFiles(Builder $query): Builder
    {
        return $query->where('is_direct', false);
    }

    /** The built-in account the company's own customers belong to. */
    public static function direct(): self
    {
        return static::where('is_direct', true)->firstOrFail();
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function imports(): HasMany
    {
        return $this->hasMany(Import::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(ProductAlias::class);
    }

    /** Bonus units for one line, following this distributor's bonus setting. */
    public function bonusFor(?float $inFile, float $scheme): float
    {
        return match ($this->bonus_source) {
            BonusSource::Scheme => $scheme,
            default => $inFile ?? 0.0,   // nothing printed means no bonus
        };
    }

    /** Which rule decided a line's bonus, kept on the sale line: file (printed), scheme, or none (nothing printed). */
    public function bonusRule(?float $inFile): string
    {
        return match (true) {
            $this->bonus_source === BonusSource::Scheme => 'scheme',
            $inFile === null => 'none',
            default => 'file',
        };
    }

    /** True when the bonus posted for a line is the one printed in the file. */
    public function bonusIsFromFile(?float $inFile): bool
    {
        return $inFile !== null && $this->bonus_source !== BonusSource::Scheme;
    }

    /** Does the name printed at the top of a file belong to this distributor? */
    public function headerMatches(string $inFile): bool
    {
        $file = self::squash($inFile);

        if ($this->header_name) {
            return str_contains($file, self::squash($this->header_name));
        }

        // No saved header yet: the first word of the name ("HAMDAN", "UMAR") is enough.
        return str_contains($file, self::squash(Str::before($this->name, ' ')));
    }

    private static function squash(string $text): string
    {
        return preg_replace('/[^A-Z0-9]+/', '', mb_strtoupper($text));
    }
}
