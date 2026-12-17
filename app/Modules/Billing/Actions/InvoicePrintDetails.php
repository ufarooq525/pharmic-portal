<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Ledger\Support\Account;
use App\Support\Company;
use DomainException;
use Illuminate\Support\Facades\Storage;

class InvoicePrintDetails
{
    /** One private copy per distinct uploaded logo. Replacing the current logo cannot remove it. */
    public static function snapshot(?Account $account, bool $warranty): array
    {
        $company = Company::get();
        if ($warranty && blank($company->warrantyText)) {
            throw new DomainException('Save the warranty in Company settings before including it on an invoice.');
        }

        $details = self::seller($company);
        $details['warranty'] = $warranty ? $company->warrantyText : null;
        $details['footer'] = $company->invoiceFooter;
        $details['signatory'] = $company->signatory;
        $details['buyer_code'] = $account?->customer?->code;
        $details['buyer_phone'] = $account?->phone();
        if ($company->logoPath) {
            $disk = Storage::disk('local');
            $image = $disk->get($company->logoPath);
            if (! $image) {
                throw new DomainException('The company logo could not be read. Check Company settings.');
            }
            $path = 'company/issued/'.hash('sha256', $image).'.'.pathinfo($company->logoPath, PATHINFO_EXTENSION);
            if (! $disk->exists($path) && ! $disk->put($path, $image)) {
                throw new DomainException('Could not preserve the invoice logo. Please try again.');
            }
            $details['logo'] = $path;
        }

        return $details;
    }

    private static function seller(Company $company): array
    {
        return ['name' => $company->name, 'address' => $company->address, 'phone' => $company->phone,
            'ntn' => $company->ntn, 'strn' => $company->strn];
    }

    public static function forPrint(Invoice $invoice): array
    {
        $seller = $invoice->print_snapshot;
        if ($seller === null) {
            $company = Company::get();

            return ['seller' => self::seller($company), 'logo' => $company->logoUrl(),
                'buyerCode' => $invoice->customer?->code, 'buyerPhone' => ($invoice->customer ?? $invoice->distributor)?->phone];
        }

        return self::fromSnapshot($seller);
    }

    public static function fromSnapshot(array $seller): array
    {
        $logo = asset('images/pharmic-lh-logo.svg');
        if ($path = $seller['logo'] ?? null) {
            $disk = Storage::disk('local');
            $logo = $disk->exists($path) ? 'data:'.$disk->mimeType($path).';base64,'.base64_encode($disk->get($path)) : null;
        }

        return ['seller' => $seller, 'logo' => $logo, 'buyerCode' => $seller['buyer_code'], 'buyerPhone' => $seller['buyer_phone']];
    }
}
