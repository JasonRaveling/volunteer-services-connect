<?php

namespace App\Http\Requests;

use App\Models\Congregation;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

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
        ];
    }

    /**
     * The volunteer form's quick-add posts JSON and needs a JSON 422 back so it can
     * show the error. bootstrap/app.php only renders JSON errors for api/*, so
     * without this the request would be redirected to an HTML page instead.
     */
    protected function failedValidation(Validator $validator): void
    {
        if ($this->wantsJson()) {
            throw new HttpResponseException(response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422));
        }

        parent::failedValidation($validator);
    }

    /**
     * Case-insensitive unique congregation name (ignoring the record being edited).
     */
    private function uniqueNameRule(): Closure
    {
        $ignoreId = $this->route('congregation')?->id;

        return function (string $attribute, mixed $value, Closure $fail) use ($ignoreId) {
            $exists = Congregation::whereRaw('lower(trim(name)) = ?', [strtolower(trim((string) $value))])
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists();

            if ($exists) {
                $fail('A congregation with this name already exists.');
            }
        };
    }
}
