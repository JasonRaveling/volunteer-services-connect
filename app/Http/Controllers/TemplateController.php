<?php

namespace App\Http\Controllers;

use App\Http\Requests\TemplateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TemplateController extends Controller
{
    /** The template types each user owns. */
    private const TYPES = ['boe', 'overseer'];

    /**
     * Tokens offered as "insert variable" buttons (token => human label).
     */
    private const TOKENS = [
        'congregation_name' => 'Congregation name',
        'department_name' => 'Department name',
        'overseer_names' => 'Overseer names',
        'response_due_date' => 'Response due date',
        'volunteer_list' => 'Volunteer list',
    ];

    public function edit(Request $request): View
    {
        $user = $request->user();

        $templates = collect(self::TYPES)->mapWithKeys(fn (string $type) => [
            $type => $user->emailTemplates()->firstOrCreate(['type' => $type], $this->defaults($type)),
        ]);

        return view('templates.edit', [
            'templates' => $templates,
            'tokens' => self::TOKENS,
        ]);
    }

    public function update(TemplateRequest $request): RedirectResponse
    {
        $user = $request->user();

        foreach (self::TYPES as $type) {
            $user->emailTemplates()->updateOrCreate(['type' => $type], [
                'subject' => $request->validated("{$type}_subject"),
                'body_html' => $request->validated("{$type}_body"),
            ]);
        }

        return redirect()->route('templates.edit')->with('status', 'Your email templates were saved.');
    }

    /**
     * @return array<string, string>
     */
    private function defaults(string $type): array
    {
        return config("ivs.default_templates.{$type}");
    }
}
