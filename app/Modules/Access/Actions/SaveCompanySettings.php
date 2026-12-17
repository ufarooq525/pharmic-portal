<?php

namespace App\Modules\Access\Actions;

use App\Models\User;
use App\Modules\Access\Models\CompanySetting;
use App\Support\Actions\Action;
use App\Support\Company;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Saves the company's details and, optionally, a new logo (or goes back to the built-in one).
 * The logo is kept on the private disk and served by the company.logo route.
 */
class SaveCompanySettings extends Action
{
    public function handle(array $data, ?UploadedFile $logo, bool $removeLogo, User $by): CompanySetting
    {
        $settings = CompanySetting::query()->firstOrNew();
        $old = $settings->logo_path;

        if ($logo) {
            $settings->logo_path = $logo->storeAs('company', 'logo-'.now()->format('YmdHis').'.'.$logo->extension(), 'local');
        } elseif ($removeLogo) {
            $settings->logo_path = null;
        }

        $settings->fill(array_intersect_key($data, array_flip(['warranty_text', 'invoice_footer', 'signatory'])) + [
            'name' => trim($data['name']),
            'address' => $this->clean($data['address'] ?? null),
            'phone' => $this->clean($data['phone'] ?? null),
            'ntn' => $this->clean($data['ntn'] ?? null),
            'strn' => $this->clean($data['strn'] ?? null),
            'updated_by' => $by->id,
        ])->save();

        if ($old && $old !== $settings->logo_path) {
            Storage::disk('local')->delete($old);
        }
        Company::refresh();
        $this->log('Updated company settings', $logo ? 'with a new logo' : ($removeLogo ? 'back to the built-in logo' : 'details'));

        return $settings;
    }

    private function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
