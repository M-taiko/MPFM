<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOilFieldRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('oil_field'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    protected function prepareForValidation(): void
    {
        if (! in_array($this->input('environment'), ['offshore', 'nearshore'], true)) {
            $this->merge(['water_depth_m' => null]);
        }
    }

    public function rules(): array
    {
        $oilFieldId = $this->route('oil_field')->id ?? $this->route('oil_field');

        return [
            'name' => 'required|string|max:255',
            'code' => ['required', 'string', 'max:255', Rule::unique('oil_fields', 'code')->ignore($oilFieldId)],
            'description' => 'nullable|string',
            'location' => 'nullable|string|max:255',
            'environment' => 'nullable|in:onshore,offshore,nearshore,island',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'water_depth_m' => 'nullable|numeric|min:0|max:5000',
            'status' => 'required|in:active,inactive,maintenance',
        ];
    }
}
