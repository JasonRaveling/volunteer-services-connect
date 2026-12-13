<?php

namespace App\Http\Requests;

use App\Models\Department;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class DepartmentRequest extends FormRequest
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
            'overseers' => ['required', 'array', 'min:1'],
            'overseers.*.name' => ['required', 'string', 'max:255'],
            'overseers.*.email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'overseers.required' => 'Add at least one overseer.',
            'overseers.min' => 'Add at least one overseer.',
            'overseers.*.name.required' => 'Each overseer needs a name.',
        ];
    }

    /**
     * Case-insensitive unique department name (ignoring the record being edited).
     */
    private function uniqueNameRule(): Closure
    {
        $ignoreId = $this->route('department')?->id;

        return function (string $attribute, mixed $value, Closure $fail) use ($ignoreId) {
            // The 'string' rule reports non-strings; don't cast an array here (F-09).
            if (! is_string($value)) {
                return;
            }

            $exists = Department::whereRaw('lower(trim(name)) = ?', [strtolower(trim($value))])
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists();

            if ($exists) {
                $fail('A department with this name already exists.');
            }
        };
    }

    /**
     * Drop entirely-blank overseer rows the repeater may submit, then re-index.
     */
    protected function prepareForValidation(): void
    {
        $overseers = collect($this->input('overseers', []))
            ->filter(fn ($row) => filled($row['name'] ?? null) || filled($row['email'] ?? null))
            ->values()
            ->all();

        $this->merge(['overseers' => $overseers]);
    }
}
