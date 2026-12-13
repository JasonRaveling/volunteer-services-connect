<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route is gated by the `admin` ability
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $userId = $this->route('user')?->id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'password' => [$userId ? 'nullable' : 'required', 'string', 'confirmed', 'min:8'],
            'is_admin' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // Normalize the checkbox (absent when unchecked) to a real boolean.
        $this->merge(['is_admin' => $this->boolean('is_admin')]);
    }
}
