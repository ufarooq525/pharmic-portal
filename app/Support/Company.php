<?php

namespace App\Support;

use App\Modules\Access\Models\CompanySetting;
use Illuminate\Database\QueryException;

/**
 * The company's details as printed and shown: what is saved in Setup, Company settings, and for any
 * field left empty the COMPANY_* value from .env. Read once per request.
 *
 *   Company::get()->name, ->address, ->phone, ->ntn, ->strn, ->logoUrl(), ->markUrl()
 */
final class Company
{
    private static ?self $current = null;

    private function __construct(
        public readonly string $name,
        public readonly ?string $address,
        public readonly ?string $phone,
        public readonly ?string $ntn,
        public readonly ?string $strn,
        public readonly ?string $logoPath,
        public readonly ?int $version,
        public readonly ?string $warrantyText,
        public readonly ?string $invoiceFooter,
        public readonly ?string $signatory,
    ) {}

    public static function get(): self
    {
        if (self::$current) {
            return self::$current;
        }
        $c = config('pharmic');
        try {
            $row = CompanySetting::query()->first();
        } catch (QueryException) {
            $row = null; // before the migration has run
        }
        $pick = fn (string $key, string $config) => filled($row?->{$key}) ? $row->{$key} : ($c[$config] ?? null);

        return self::$current = new self(
            name: (string) ($pick('name', 'company') ?: 'Pharmic LH'),
            address: $pick('address', 'address'),
            phone: $pick('phone', 'phone'),
            ntn: $pick('ntn', 'ntn'),
            strn: $pick('strn', 'strn'),
            logoPath: $row?->logo_path,
            version: $row?->updated_at?->timestamp,
            warrantyText: $row?->warranty_text,
            invoiceFooter: $row?->invoice_footer,
            signatory: $row?->signatory,
        );
    }

    /** Forget the cached details (after saving them). */
    public static function refresh(): void
    {
        self::$current = null;
    }

    /** The full logo for letterheads: the uploaded one, or the one that ships with the app. */
    public function logoUrl(): string
    {
        return $this->logoPath ? route('company.logo', ['v' => $this->version]) : asset('images/pharmic-lh-logo.svg');
    }

    /** The logo for the sidebar and sign-in page (on a white tile): uploaded, or the built-in one without the tagline. */
    public function markUrl(): string
    {
        return $this->logoPath ? $this->logoUrl() : asset('images/pharmic-lh-mark.png');
    }
}
