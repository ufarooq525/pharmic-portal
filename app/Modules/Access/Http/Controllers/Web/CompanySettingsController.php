<?php

namespace App\Modules\Access\Http\Controllers\Web;

use App\Modules\Access\Actions\SaveCompanySettings;
use App\Modules\Access\Http\Requests\SaveCompanySettingsRequest;
use App\Modules\Access\Models\CompanySetting;
use App\Support\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Setup, Company settings: the name, address, phone, tax numbers and logo on letterheads and printouts. */
class CompanySettingsController
{
    public function edit(): View
    {
        return view('access::company', ['company' => Company::get()]);
    }

    public function update(SaveCompanySettingsRequest $request, SaveCompanySettings $save): RedirectResponse
    {
        $save->handle($request->validated(), $request->file('logo'), $request->boolean('remove_logo'), $request->user());

        return redirect()->route('company.edit')->with('status', 'Company settings saved. Invoices and payslips print with them from now on.');
    }

    /** The uploaded logo. Public, so the sign-in page can show it; cached by the browser until it changes (?v=). */
    public function logo(): Response
    {
        $path = CompanySetting::query()->value('logo_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
