<?php

namespace App\Http\Requests;

use App\Models\Congregation;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class CongregationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', $this->uniqueNameRule()],
            'email' => ['nullable', 'email', 'max:255'],
            'assigned_user_id' => ['bail', 'nullable', 'integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $choose = 'Choose a person from the list, or Not assigned.';

        return [
            'assigned_user_id.integer' => $choose,
            'assigned_user_id.exists' => $choose,
        ];
    }

    /**
     * Case-insensitive unique congregation name (ignoring the record being edited).
     */
    private function uniqueNameRule(): Closure
    {
        $ignoreId = $this->route('congregation')?->id;

        return function (string $attribute, mixed $value, Closure $fail) use ($ignoreId) {
            // The 'string' rule reports non-strings; don't cast an array here (F-09).
            if (! is_string($value)) {
                return;
            }

            $exists = Congregation::whereRaw('lower(trim(name)) = ?', [strtolower(trim($value))])
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists();

            if ($exists) {
                $fail('A congregation with this name already exists.');
            }
        };
    }
}
