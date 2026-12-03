<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMPFMTestRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', \App\Models\MPFMTest::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'oil_field_id' => 'required|exists:oil_fields,id',
            'tower_id' => ['required', \Illuminate\Validation\Rule::exists('towers', 'id')->where('oil_field_id', $this->input('oil_field_id'))],
            'oil_string_id' => ['required', \Illuminate\Validation\Rule::exists('oil_strings', 'id')->where('tower_id', $this->input('tower_id'))],
            'mpfm_operational_plan_id' => 'nullable|exists:mpfm_operational_plans,id',
            'test_date' => 'required|date',
            'shift' => 'required|in:morning,afternoon,night',
            'oil_rate' => 'nullable|numeric|min:0',
            'gas_rate' => 'nullable|numeric|min:0',
            'water_cut' => 'nullable|numeric|min:0|max:100',
            'pressure' => 'nullable|numeric|min:0',
            'temperature' => 'nullable|numeric',
            'notes' => 'nullable|string',
            'status' => 'nullable|in:draft,submitted',
        ];
    }
}

