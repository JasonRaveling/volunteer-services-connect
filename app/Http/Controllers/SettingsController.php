<?php

namespace App\Http\Controllers;

use App\Http\Requests\SettingRequest;
use App\Models\Setting;
use Carbon\CarbonInterface;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class SettingsController extends Controller
{
    /** Admin-editable settings (each falls back to its config default). Only these are
     *  saved; anything else posted (e.g. the old tool_name, T-062) is ignored. */
    private const KEYS = ['timezone', 'time_format', 'response_due_date', 'response_due_date_format'];

    public function edit(): View
    {
        $settings = [];
        foreach (self::KEYS as $key) {
            $settings[$key] = Setting::get($key, config("ivs.default_settings.{$key}"));
        }

        // Previews of "now" use the saved Settings timezone, as the tool's dates do (T-059);
        // a bad stored value falls back to the app clock rather than breaking the page.
        $now = rescue(fn () => now($settings['timezone']), fn () => now(), report: false);

        // The due-date format previews show the saved due date itself (T-058), as entered.
        // (Carbon::parse('') would be "now" in UTC, so a blank value means no date.)
        $dueDate = filled($settings['response_due_date'])
            ? rescue(fn () => Carbon::parse($settings['response_due_date']), null, report: false)
            : null;
        $settings['response_due_date_format'] = Setting::responseDueDateFormat();

        // The datetime-local input expects Y-m-d\TH:i.
        $settings['response_due_date'] = $dueDate?->format('Y-m-d\TH:i') ?? '';

        return view('settings.edit', [
            'settings' => $settings,
            'timezones' => DateTimeZone::listIdentifiers(),
            'timeFormats' => $this->formatChoices(config('ivs.time_formats'), $now),
            'dueDateFormats' => $this->formatChoices(Setting::responseDueDateFormatGroups(), $dueDate ?? $now),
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
     * Format choices by group, each labelled with a preview of $at and, for numeric dates,
     * the field order: "13/12/2026 (day/month/year)" (T-057). Short and full month names
     * preview the same in May ("May 6, 2026" twice), so a label that would repeat says
     * which it is.
     *
     * @param  array<string, array<string, ?string>>  $groups  group => [format => hint]
     * @return array<string, array<string, string>> group => [format => label]
     */
    private function formatChoices(array $groups, CarbonInterface $at): array
    {
        $label = fn (?string $hint, string $format) => $at->format($format).($hint ? " ({$hint})" : '');

        $counts = collect($groups)->flatMap(fn (array $formats) => collect($formats)->map($label)->values())->countBy();

        return collect($groups)
            ->map(fn (array $formats) => collect($formats)
                ->map(function (?string $hint, string $format) use ($label, $counts) {
                    $text = $label($hint, $format);
                    if ($counts[$text] > 1) {
                        $text .= str_contains($format, 'F') ? ' (full month name)' : ' (short month name)';
                    }

                    return $text;
                })
                ->all())
            ->all();
    }
}
