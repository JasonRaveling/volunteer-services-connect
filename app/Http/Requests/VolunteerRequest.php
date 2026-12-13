<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VolunteerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Any authenticated manager may manage volunteers (the route is auth-gated).
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'congregation_id' => ['nullable', 'integer', 'exists:congregations,id'],
            'departments' => ['required', 'array', 'min:1'],
            'departments.*' => ['integer', 'exists:departments,id'],
            'status' => ['required', Rule::in(array_keys(config('ivs.statuses')))],
            'notes_public' => ['nullable', 'string'],
            'notes_internal' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'departments.required' => 'Select at least one department.',
            'departments.min' => 'Select at least one department.',
        ];
    }
}
