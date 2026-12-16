<?php

namespace App\Http\Requests\AdminSekolah;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $coords = Company::normalizeCoordinateInputs($this->input('latitude'), $this->input('longitude'));
        $this->merge($coords);
    }

    public function rules(): array
    {
        $schoolId = $this->user()->school_id;

        return array_merge([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['required', 'string'],
            'contact_person' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20'],
            'default_start_date' => ['nullable', 'date'],
            'default_end_date' => ['nullable', 'date', 'after_or_equal:default_start_date'],
            'requires_industry_approval' => ['nullable', 'boolean'],
            'is_pkl_started' => ['nullable', 'boolean'],
            'major_ids' => ['nullable', 'array'],
            'major_ids.*' => [Rule::exists('majors', 'id')->where('school_id', $schoolId)],
            'supervisor_name' => ['nullable', 'string', 'max:100'],
            'supervisor_email' => ['nullable', 'email', 'unique:users,email'],
            'supervisor_position' => ['nullable', 'string', 'max:100'],
        ], Company::geolocationValidationRules(
            $this->boolean('gps_enabled'),
            $this->input('latitude'),
            $this->input('longitude')
        ), Company::scheduleValidationRules(), Company::logoValidationRules());
    }
}
