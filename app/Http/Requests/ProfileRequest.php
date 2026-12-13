<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // any authenticated user may edit their own profile
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            // Changing the email or password needs the current password, so a borrowed
            // session can't be turned into a permanent account takeover.
            'current_password' => [
                'nullable',
                Rule::requiredIf(fn () => $this->filled('password') || $this->changesEmail()),
                'current_password',
            ],
            'password' => ['nullable', 'string', 'confirmed', 'min:8'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Enter your current password to change your email or password.',
        ];
    }

    private function changesEmail(): bool
    {
        return (string) $this->input('email') !== $this->user()->email;
    }
}
