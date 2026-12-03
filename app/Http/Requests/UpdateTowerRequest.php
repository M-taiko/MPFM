<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTowerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('tower'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $towerId = $this->route('tower')->id ?? $this->route('tower');

        return [
            'oil_field_id' => ['required', \Illuminate\Validation\Rule::exists('oil_fields', 'id')->whereNull('deleted_at')],
            'name' => 'required|string|max:255',
            'code' => ['required', 'string', 'max:255', Rule::unique('towers', 'code')->ignore($towerId)],
            'description' => 'nullable|string',
            'status' => 'required|in:active,inactive,maintenance',
            'tower_type' => 'required|in:'.implode(',', array_keys(\App\Models\Tower::TYPES)),
        ];
    }
}
