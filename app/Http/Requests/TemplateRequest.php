<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TemplateRequest extends FormRequest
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
            'boe_subject' => ['required', 'string', 'max:255'],
            'boe_body' => ['required', 'string'],
            'overseer_subject' => ['required', 'string', 'max:255'],
            'overseer_body' => ['required', 'string'],
        ];
    }
}
