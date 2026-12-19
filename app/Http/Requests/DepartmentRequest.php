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
     * Drop entirely-blank overseer rows the repeater may submit. The remaining rows keep
     * their submitted keys, so error keys ("overseers.2.name") match the row ids in the
     * redisplayed form (T-045); overseerRows() re-indexes for saving.
     */
    protected function prepareForValidation(): void
    {
        $overseers = collect($this->input('overseers', []))
            ->filter(fn ($row) => filled($row['name'] ?? null) || filled($row['email'] ?? null))
            ->all();

        $this->merge(['overseers' => $overseers]);
    }

    /**
     * The validated overseer rows as a list, ready for createMany().
     *
     * @return list<array{name: string, email?: string|null}>
     */
    public function overseerRows(): array
    {
        return array_values($this->validated('overseers'));
    }
}
