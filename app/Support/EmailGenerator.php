<?php

namespace App\Support;

use App\Models\DepartmentOverseer;
use App\Models\Setting;
use App\Models\Volunteer;
use Illuminate\Support\Collection;

class EmailGenerator
{
    /** Tokens replaced by generated block HTML (lists), not by escaped text. */
    public const BLOCK_TOKENS = ['volunteer_list'];

    /**
     * Replace {{ tokens }} in a template. Text tokens are HTML-escaped; the special
     * `volunteer_list` token is inserted as raw (generated) HTML. Unknown tokens are
     * left untouched. The template is never executed as code.
     *
     * @param  array<string, string>  $tokens
     */
    public function render(string $template, array $tokens): string
    {
        return preg_replace_callback('/\{\{\s*(\w+)\s*\}\}/', function (array $matches) use ($tokens) {
            $key = $matches[1];

            if (! array_key_exists($key, $tokens)) {
                return $matches[0];
            }

            return in_array($key, self::BLOCK_TOKENS, true) ? $tokens[$key] : e($tokens[$key]);
        }, $template);
    }

    /**
     * Like render() but with no HTML escaping — for plain-text fields (the subject).
     *
     * @param  array<string, string>  $tokens
     */
    public function renderPlain(string $template, array $tokens): string
    {
        return preg_replace_callback('/\{\{\s*(\w+)\s*\}\}/', function (array $matches) use ($tokens) {
            return array_key_exists($matches[1], $tokens) ? $tokens[$matches[1]] : $matches[0];
        }, $template);
    }

    /**
     * Build the volunteer list for an email — grouped by status, with inline styles
     * (email clients need inline CSS), public notes, and the status-updated date.
     *
     * Volunteers with no congregation aren't in the status groups: they come first, in a
     * "More information needed" section with a short explanation (T-052; wording in
     * config/ivs.php). With none of them the output is exactly the status groups.
     *
     * Pass $withDepartments false to leave out each volunteer's department names
     * (the public share page must not reveal other assignments).
     *
     * @param  Collection<int, Volunteer>  $volunteers
     */
    public function volunteerListHtml(Collection $volunteers, bool $withDepartments = true, ?int $groupHeadingLevel = null): string
    {
        $timezone = Setting::get('timezone', config('ivs.default_settings.timezone'));
        $timeFormat = Setting::get('time_format', config('ivs.default_settings.time_format'));
        $line = fn (Volunteer $volunteer, string $color) => $this->volunteerLine($volunteer, $color, $withDepartments, $timezone, $timeFormat);

        // Emails get a bold <p> (mail clients restyle headings); the share page asks for
        // real headings so screen-reader users can jump between groups (A-17).
        $tag = $groupHeadingLevel ? 'h'.max(2, min(6, $groupHeadingLevel)) : 'p';
        $known = $volunteers->whereNotNull('congregation_id');
        $unknown = $volunteers->whereNull('congregation_id');
        $html = '';

        if ($unknown->isNotEmpty()) {
            // First, so it isn't missed; a peer of the status groups (same heading level),
            // listed in status order.
            $section = config('ivs.unknown_congregation_section');
            $color = $section['color_email'];
            // The warning symbol follows the status-icon pattern: plain in emails, hidden
            // from screen readers in share-page headings.
            $icon = $groupHeadingLevel ? '<span aria-hidden="true">'.$section['icon'].'</span>' : $section['icon'];
            $html .= '<'.$tag.' style="margin:0.6em 0 0.2em;font-size:1em;font-weight:bold;color:'.$color.';">'
                .$icon.' '.e($section['heading']).'</'.$tag.'>'
                // The paragraph is unstyled (scope change 3): it takes the email's normal text colour.
                .'<p>'.e($section['paragraph']).'</p><ul style="margin:0;">';

            foreach ($this->inStatusOrder($unknown) as $volunteer) {
                $html .= $line($volunteer, $color);
            }

            $html .= '</ul>';
        }

        foreach (config('ivs.status_order') as $statusKey) {
            $group = $known->where('status', $statusKey);

            if ($group->isEmpty()) {
                continue;
            }

            $status = config("ivs.statuses.{$statusKey}");
            $color = $status['color_email'];

            // In headings the status symbol is hidden from screen readers, so "Approved" isn't
            // announced as "check mark Approved" (T-030 follow-up); emails keep it as is.
            $icon = $groupHeadingLevel ? '<span aria-hidden="true">'.$status['icon'].'</span>' : $status['icon'];
            $html .= '<'.$tag.' style="margin:0.6em 0 0.2em;font-size:1em;font-weight:bold;color:'.$color.';">'
                .$icon.' '.e($status['nicename']).'</'.$tag.'><ul style="margin:0;">';

            foreach ($group as $volunteer) {
                $html .= $line($volunteer, $color);
            }

            $html .= '</ul>';
        }

        return $html;
    }

    /**
     * The share page's table rows (T-095), in the same order as volunteerListHtml():
     * volunteers with no congregation first (in status order), then each status group in
     * `status_order`, keeping the incoming order within a group. Values are raw (the view
     * escapes them); `updated` is formatted like the list's "(updated …)" date, or null.
     * Load `congregation` on the volunteers first.
     *
     * @param  Collection<int, Volunteer>  $volunteers
     * @return Collection<int, array{name: string, congregation: ?string, status: array<string, ?string>, updated: ?string, notes: ?string}>
     */
    public function volunteerRows(Collection $volunteers): Collection
    {
        $timezone = Setting::get('timezone', config('ivs.default_settings.timezone'));
        $timeFormat = Setting::get('time_format', config('ivs.default_settings.time_format'));
        $known = $volunteers->whereNotNull('congregation_id');

        $ordered = $this->inStatusOrder($volunteers->whereNull('congregation_id'))->values();
        foreach (config('ivs.status_order') as $statusKey) {
            $ordered = $ordered->concat($known->where('status', $statusKey)->values());
        }

        return $ordered->map(fn (Volunteer $volunteer) => [
            'name' => (string) $volunteer->full_name,
            'congregation' => $volunteer->congregation_id ? $volunteer->congregation?->name : null,
            // An unexpected status key still gets a row (the list keeps such volunteers in the
            // unknown-congregation section too): its raw key as a neutral badge.
            'status' => config("ivs.statuses.{$volunteer->status}")
                ?? ['nicename' => (string) $volunteer->status, 'badge_variant' => 'neutral', 'ui_icon' => null],
            'updated' => $volunteer->status_updated_at?->timezone($timezone)->format($timeFormat),
            'notes' => filled($volunteer->notes_public) ? $volunteer->notes_public : null,
        ])->values();
    }

    /**
     * Sort by `status_order` (unknown statuses last), keeping the incoming order within a status.
     *
     * @param  Collection<int, Volunteer>  $volunteers
     * @return Collection<int, Volunteer>
     */
    private function inStatusOrder(Collection $volunteers): Collection
    {
        $order = array_flip(config('ivs.status_order'));

        return $volunteers->sortBy(fn (Volunteer $v) => $order[$v->status] ?? PHP_INT_MAX);
    }

    /** One <li>: name (departments) — public notes (updated date), all escaped. */
    private function volunteerLine(Volunteer $volunteer, string $color, bool $withDepartments, string $timezone, string $timeFormat): string
    {
        $departments = $withDepartments ? $volunteer->departments->pluck('name')->implode(', ') : '';

        $html = '<li style="color:'.$color.';">'.e($volunteer->full_name);

        if ($departments !== '') {
            $html .= ' ('.e($departments).')';
        }

        if (filled($volunteer->notes_public)) {
            $html .= ' — '.e($volunteer->notes_public);
        }

        if ($volunteer->status_updated_at) {
            $html .= ' <small style="color:#666;">(updated '
                .e($volunteer->status_updated_at->timezone($timezone)->format($timeFormat)).')</small>';
        }

        return $html.'</li>';
    }

    /**
     * Build an email "To:" line — "Name" <email>, ... — from overseers that have an
     * email address (others are skipped). Quoting the display name keeps names that
     * contain commas from breaking the recipient list.
     *
     * @param  Collection<int, DepartmentOverseer>  $overseers
     */
    public function recipientLine(Collection $overseers): string
    {
        return $overseers
            ->filter(fn ($overseer) => filled($overseer->email))
            ->map(fn ($overseer) => '"'.str_replace('"', '', (string) $overseer->name).'" <'.$overseer->email.'>')
            ->implode(', ');
    }
}
