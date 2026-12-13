<?php

namespace App\Http\Controllers;

use App\Http\Requests\SettingRequest;
use App\Models\Setting;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class SettingsController extends Controller
{
    /** Admin-editable settings (each falls back to its config default). */
    private const KEYS = ['tool_name', 'timezone', 'time_format', 'response_due_date'];

    public function edit(): View
    {
        $settings = [];
        foreach (self::KEYS as $key) {
            $settings[$key] = Setting::get($key, config("ivs.default_settings.{$key}"));
        }

        // The datetime-local input expects Y-m-d\TH:i.
        $settings['response_due_date'] = rescue(
            fn () => Carbon::parse($settings['response_due_date'])->format('Y-m-d\TH:i'),
            '',
            report: false,
        );

        return view('settings.edit', [
            'settings' => $settings,
            'timezones' => DateTimeZone::listIdentifiers(),
            'timeFormats' => $this->timeFormatChoices(),
        ]);
    }

    public function update(SettingRequest $request): RedirectResponse
    {
        foreach (self::KEYS as $key) {
            Setting::set($key, $request->validated($key));
        }

        return redirect()->route('settings.edit')->with('status', 'Settings saved.');
    }

    /**
     * The allowed time formats, each rendered as a live preview of "now".
     *
     * @return array<string, string> format => preview
     */
    private function timeFormatChoices(): array
    {
        $now = now();

        return collect(config('ivs.time_formats'))
            ->mapWithKeys(fn (string $format) => [$format => $now->format($format)])
            ->all();
    }
}
