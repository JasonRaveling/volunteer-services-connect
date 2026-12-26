<?php

namespace App\Http\Requests;

use App\Support\CurrentPasswordCheck;
use Closure;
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
            'email' => ['bail', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            // Changing the email or password needs the current password, so a borrowed
            // session can't be turned into a permanent account takeover.
            'current_password' => [
                // bail + string: an array must stop here, before password_verify() sees it.
                'bail',
                'nullable',
                'string',
                Rule::requiredIf(fn () => $this->filled('password') || $this->changesEmail()),
                // Like the current_password rule, but rate-limited (T-111).
                function (string $attribute, mixed $value, Closure $fail): void {
                    $error = app(CurrentPasswordCheck::class)
                        ->error($this->user(), $value, __('validation.current_password'));
                    if ($error !== null) {
                        $fail($error);
                    }
                },
            ],
            'password' => ['bail', 'nullable', 'string', 'confirmed', 'min:8'],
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
        $email = $this->input('email');

        // Not a string (e.g. email[]=x): the email rules reject it, so no change.
        return is_string($email) && $email !== $this->user()->email;
    }
}
