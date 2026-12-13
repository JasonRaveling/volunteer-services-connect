<?php

namespace App\Http\Requests;

use App\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SettingRequest extends FormRequest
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
        return [
            'tool_name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', 'timezone'],
            'time_format' => ['required', 'string', Rule::in(Setting::timeFormats())],
            'response_due_date' => ['required', 'date'],
            'response_due_date_format' => ['required', 'string', Rule::in(Setting::responseDueDateFormats())],
        ];
    }
}
