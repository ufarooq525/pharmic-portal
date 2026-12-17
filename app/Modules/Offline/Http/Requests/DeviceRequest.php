<?php

namespace App\Modules\Offline\Http\Requests;

use App\Modules\Offline\Repositories\DeviceRepository;
use App\Support\Http\Requests\FormRequest;

class DeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->routeIs('offline.enrol') ? in_array(true, app(DeviceRepository::class)->rights($this->user()), true) : $this->user()->isOwner();
    }

    public function rules(): array
    {
        return $this->routeIs('offline.enrol') ? ['name' => ['required', 'string', 'max:60']] : ['status' => ['required', 'in:approved,revoked']];
    }
}
