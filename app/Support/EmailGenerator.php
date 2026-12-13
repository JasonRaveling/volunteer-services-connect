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
     * Pass $withDepartments false to leave out each volunteer's department names
     * (the public share page must not reveal other assignments).
     *
     * @param  Collection<int, Volunteer>  $volunteers
     */
    public function volunteerListHtml(Collection $volunteers, bool $withDepartments = true, ?int $groupHeadingLevel = null): string
    {
        $timezone = Setting::get('timezone', config('ivs.default_settings.timezone'));
        $timeFormat = Setting::get('time_format', config('ivs.default_settings.time_format'));
        $html = '';

        foreach (config('ivs.status_order') as $statusKey) {
            $group = $volunteers->where('status', $statusKey);

            if ($group->isEmpty()) {
                continue;
            }

            $status = config("ivs.statuses.{$statusKey}");
            $color = $status['color_email'];

            // Emails get a bold <p> (mail clients restyle headings); the share page asks for
            // real headings so screen-reader users can jump between status groups (A-17).
            // In headings the status symbol is hidden from screen readers, so "Approved" isn't
            // announced as "check mark Approved" (T-030 follow-up); emails keep it as is.
            $tag = $groupHeadingLevel ? 'h'.max(2, min(6, $groupHeadingLevel)) : 'p';
            $icon = $groupHeadingLevel ? '<span aria-hidden="true">'.$status['icon'].'</span>' : $status['icon'];
            $html .= '<'.$tag.' style="margin:0.6em 0 0.2em;font-size:1em;font-weight:bold;color:'.$color.';">'
                .$icon.' '.e($status['nicename']).'</'.$tag.'><ul style="margin:0;">';

            foreach ($group as $volunteer) {
                $departments = $withDepartments ? $volunteer->departments->pluck('name')->implode(', ') : '';

                $html .= '<li style="color:'.$color.';">'.e($volunteer->full_name);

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

                $html .= '</li>';
            }

            $html .= '</ul>';
        }

        return $html;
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
