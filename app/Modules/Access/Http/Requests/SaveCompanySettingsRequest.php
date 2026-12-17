<?php

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

/** Company name, address, phone, tax numbers and logo. Same permission as Users & roles. */
class SaveCompanySettingsRequest extends FormRequest
{
    protected ?Permission $permission = Permission::UsersManage;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'],
            'ntn' => ['nullable', 'string', 'max:40'],
            'strn' => ['nullable', 'string', 'max:40'],
            'warranty_text' => ['nullable', 'string', 'max:3000'],
            'invoice_footer' => ['nullable', 'string', 'max:800'],
            'signatory' => ['nullable', 'string', 'max:120'],
            // Pictures only: an SVG could carry script, so it is not accepted as an upload.
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=200,max_width=6000,max_height=6000'],
            'remove_logo' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'logo.mimes' => 'Upload the logo as PNG, JPG or WebP. A PDF or SVG logo can be converted to PNG first.',
            'logo.max' => 'The logo can be up to 2 MB.',
            'logo.dimensions' => 'The logo should be at least 200 pixels wide.',
        ];
    }
}
