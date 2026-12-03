<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTVReadingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('recordReadings', $this->route('tvTestRequest'));
    }

    public function rules(): array
    {
        return [
            'batch_id' => 'required|uuid',
            'source' => 'required|in:manual,excel',
            'choke_step_id' => 'nullable|integer',
            'readings' => 'required|array|min:1|max:500',
            'readings.*' => 'required|array:recorded_at,oil_rate,gas_rate,water_cut,pressure,temperature,gor,notes,api_gravity,bsw,gas_sg,water_sg',
            'readings.*.recorded_at' => 'required|date_format:Y-m-d H:i:s|after_or_equal:2000-01-01|before:2100-01-01',
            'readings.*.oil_rate' => 'required|numeric|decimal:0,2|between:0,9999999999.99',
            'readings.*.gas_rate' => 'required|numeric|decimal:0,2|between:0,9999999999.99',
            'readings.*.water_cut' => 'required|numeric|decimal:0,2|between:0,100',
            'readings.*.pressure' => 'required|numeric|decimal:0,2|between:0,99999999.99',
            'readings.*.temperature' => 'required|numeric|decimal:0,2|between:-50,150',
            'readings.*.gor' => 'nullable|numeric|decimal:0,2|between:0,9999999999.99',
            'readings.*.api_gravity' => 'nullable|numeric|between:0,100',
            'readings.*.bsw' => 'nullable|numeric|between:0,100',
            'readings.*.gas_sg' => 'nullable|numeric|gt:0|max:10',
            'readings.*.water_sg' => 'nullable|numeric|gt:0|max:5',
            'readings.*.notes' => 'nullable|string|max:2000',
        ];
    }
}
