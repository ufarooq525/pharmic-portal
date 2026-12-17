<x-layouts.app title="Company settings" description="Company name, address, tax numbers and logo for letterheads.">
    <x-page-header title="Company settings" sub="What prints on every invoice and payslip, and the logo in the menu and on the sign-in page." />

    @php
        $field = fn (string $name) => $errors->has($name) ? 'aria-invalid=true aria-describedby='.$name.'-error' : '';
    @endphp
    <div class="grid max-w-[1100px] items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
        <section class="card" aria-labelledby="co-h">
            <h2 id="co-h" class="card-title">Details</h2>
            <form method="post" action="{{ route('company.update') }}" enctype="multipart/form-data" class="grid gap-4">
                @csrf
                @method('put')

                {{-- Logo: the current one, a new upload, or back to the built-in one --}}
                <div class="flex flex-col gap-2">
                    <span class="label">Logo</span>
                    <div class="flex flex-wrap items-center gap-3.5">
                        <span class="flex h-24 w-56 items-center justify-center rounded-2xl border border-hair bg-white p-3">
                            <img src="{{ $company->logoUrl() }}" alt="Current logo" class="max-h-full max-w-full object-contain" data-logo-preview>
                        </span>
                        <span class="text-[13px] text-muted">{{ $company->logoPath ? 'Uploaded logo.' : 'The Pharmic LH logo that comes with the portal.' }}</span>
                    </div>
                    <label for="co-logo" class="label mt-1">Upload a new logo (PNG, JPG or WebP, up to 2 MB)</label>
                    <input id="co-logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="field py-2" data-logo-input {!! $field('logo') !!}>
                    @error('logo')<p id="logo-error" class="field-error">{{ $message }}</p>@enderror
                    @if ($company->logoPath)
                        <label class="flex items-center gap-2 text-[14px]"><input type="checkbox" name="remove_logo" value="1" class="size-4"> Go back to the built-in Pharmic LH logo</label>
                    @endif
                    <p class="m-0 text-[13px] text-muted">A wide logo on a transparent or white background prints best.</p>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="co-name" class="label">Company name</label>
                    <input id="co-name" name="name" required maxlength="120" class="field" value="{{ old('name', $company->name) }}" {!! $field('name') !!}>
                    @error('name')<p id="name-error" class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="co-address" class="label">Address</label>
                    <textarea id="co-address" name="address" rows="2" maxlength="255" class="field" {!! $field('address') !!}>{{ old('address', $company->address) }}</textarea>
                    @error('address')<p id="address-error" class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="flex flex-col gap-1.5">
                        <label for="co-phone" class="label">Phone</label>
                        <input id="co-phone" name="phone" maxlength="60" class="field" inputmode="tel" value="{{ old('phone', $company->phone) }}" {!! $field('phone') !!}>
                        @error('phone')<p id="phone-error" class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="co-ntn" class="label">NTN</label>
                        <input id="co-ntn" name="ntn" maxlength="40" class="field" value="{{ old('ntn', $company->ntn) }}" {!! $field('ntn') !!}>
                        @error('ntn')<p id="ntn-error" class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="co-strn" class="label">STRN</label>
                        <input id="co-strn" name="strn" maxlength="40" class="field" value="{{ old('strn', $company->strn) }}" {!! $field('strn') !!}>
                        @error('strn')<p id="strn-error" class="field-error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="border-t border-line pt-4 grid gap-3">
                    <h3 class="font-bold">Invoice printing</h3>
                    <label class="label">Warranty and exclusions
                        <textarea id="warranty-text" name="warranty_text" maxlength="3000" rows="5" class="field">{{ old('warranty_text', $company->warrantyText) }}</textarea>
                    </label>
                    <p class="m-0 text-sm text-muted">Use your approved wording. Staff can choose whether to print it on each invoice.</p>
                    <label class="label">Footer
                        <textarea name="invoice_footer" maxlength="800" rows="2" class="field">{{ old('invoice_footer', $company->invoiceFooter) }}</textarea>
                    </label>
                    <label class="label">Authorized signatory
                        <input name="signatory" maxlength="120" class="field" value="{{ old('signatory', $company->signatory) }}">
                    </label>
                </div>
                <div><button class="btn btn-primary" data-busy-label="Saving…">Save</button></div>
            </form>
        </section>

        {{-- How the top of an invoice prints with what is saved --}}
        <section class="card" aria-labelledby="lh-h">
            <h2 id="lh-h" class="card-title">How it prints</h2>
            <div class="rounded-2xl border border-hair bg-white p-5 text-[#111827]">
                <x-letterhead>
                    <span class="label">Invoice</span>
                    <span class="num text-[20px] font-extrabold">INV-2611-0001</span>
                    <span>Date 28-11-2026</span>
                </x-letterhead>
            </div>
            <p class="m-0 text-[13px] text-muted">The same heading is on payslips. Save to update it.</p>
        </section>
    </div>
</x-layouts.app>
