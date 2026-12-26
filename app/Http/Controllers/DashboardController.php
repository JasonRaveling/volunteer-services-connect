<?php

namespace App\Http\Controllers;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\EmailTemplate;
use App\Models\Setting;
use App\Models\Volunteer;
use App\Support\EmailGenerator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private ?string $dueDateCache = null;

    /**
     * The dashboard: BOE approval emails (by congregation) and Overseer status
     * emails (by department), generated from the current user's templates.
     */
    public function index(Request $request, EmailGenerator $generator): View
    {
        $templates = $request->user()->emailTemplates->keyBy('type');
        $boeTemplate = $templates->get('boe') ?? $this->defaultTemplate('boe');
        $overseerTemplate = $templates->get('overseer') ?? $this->defaultTemplate('overseer');

        // Alphabetical (T-097): the unknown-congregation list keeps this order; the email lists
        // sort again inside EmailGenerator.
        $volunteers = Volunteer::with(['congregation', 'departments'])->orderByName()->get();

        // ?assigned=me (exactly that string; anything else means unfiltered, T-089): only the
        // signed-in user's congregations on the Bodies of Elders tab. The unknown-congregation
        // group always stays, since anyone may need to act on it.
        $assignedToMe = $request->query('assigned') === 'me';
        $boeGroups = $this->boeGroups($generator, $boeTemplate, $volunteers);
        $totalCount = count(array_filter($boeGroups, fn (array $group) => ! $group['unknown']));
        $userId = $request->user()->id;

        if ($assignedToMe) {
            $boeGroups = array_values(array_filter(
                $boeGroups,
                fn (array $group) => $group['unknown'] || $group['congregation']->assigned_user_id === $userId,
            ));
        }

        $shownCount = count(array_filter($boeGroups, fn (array $group) => ! $group['unknown']));
        $overseerGroups = $this->overseerGroups($generator, $overseerTemplate);

        // ?open=unknown | c{id} | d{id}: the item to show open (and focus) on load, e.g. after
        // editing an unknown-congregation volunteer or saving a contact date without JS.
        $open = $request->query('open');
        $open = is_string($open) ? $open : null;
        $departmentKeys = array_column($overseerGroups, 'key');

        return view('dashboard', [
            'open' => $open,
            'openDepartments' => $open !== null && in_array($open, $departmentKeys, true),
            'boeGroups' => $boeGroups,
            'assignedToMe' => $assignedToMe,
            'totalCount' => $totalCount,
            'shownCount' => $shownCount,
            // Which empty state to show when the filter leaves nothing (one query, only then).
            'hasAssigned' => $assignedToMe && $shownCount === 0
                ? Congregation::where('assigned_user_id', $userId)->exists()
                : null,
            'overseerGroups' => $overseerGroups,
        ]);
    }

    /**
     * One approval email per congregation (unknown-congregation volunteers first).
     *
     * @param  EloquentCollection<int, Volunteer>  $volunteers
     * @return array<int, array<string, mixed>>
     */
    private function boeGroups(EmailGenerator $generator, EmailTemplate $template, EloquentCollection $volunteers): array
    {
        $groups = [];

        $unknown = $volunteers->whereNull('congregation_id');
        if ($unknown->isNotEmpty()) {
            $groups[] = $this->unknownCongregationGroup($unknown);
        }

        foreach (Congregation::with(['assignedUser', 'latestContact'])->orderBy('name')->get() as $congregation) {
            $theirs = $volunteers->where('congregation_id', $congregation->id);
            if ($theirs->isNotEmpty()) {
                $groups[] = $this->boeGroup($generator, $template, $congregation, $theirs);
            }
        }

        return $groups;
    }

    /**
     * @param  Collection<int, Volunteer>  $volunteers
     * @return array<string, mixed>
     */
    private function boeGroup(EmailGenerator $generator, EmailTemplate $template, Congregation $congregation, $volunteers): array
    {
        $name = $congregation->name;
        $tokens = [
            'congregation_name' => $name,
            'response_due_date' => $this->dueDate(),
            // Congregation emails leave out the "(updated …)" dates (the human, T-106).
            'volunteer_list' => $generator->volunteerListHtml($volunteers, withDates: false),
        ];

        return [
            'name' => $name,
            'email' => $congregation->email,
            'unknown' => false,
            'key' => $congregation->contactKey(),
            'congregation' => $congregation,
            'assignee' => $congregation->assignedUser?->name,
            'subject' => $generator->renderPlain($template->subject, $tokens),
            'body' => $generator->render($template->body_html, $tokens),
        ];
    }

    /**
     * Volunteers with no congregation can't be emailed as a group, so this group lists
     * them with edit links instead of an email (T-028).
     *
     * @param  Collection<int, Volunteer>  $volunteers
     * @return array<string, mixed>
     */
    private function unknownCongregationGroup($volunteers): array
    {
        return [
            'name' => 'Unknown congregation',
            'unknown' => true,
            'key' => 'unknown',
            'volunteers' => $volunteers->map(fn (Volunteer $volunteer) => [
                'name' => trim($volunteer->last_name.', '.$volunteer->first_name, ', '),
                'departments' => $volunteer->departments->pluck('name')->implode(', '),
                // Saving (or cancelling) the edit comes back here with this group open.
                'edit_url' => route('volunteers.edit', ['volunteer' => $volunteer, 'return' => '/?open=unknown']),
            ])->values()->all(),
        ];
    }

    /**
     * One status email per department that has volunteers.
     *
     * @return array<int, array<string, mixed>>
     */
    private function overseerGroups(EmailGenerator $generator, EmailTemplate $template): array
    {
        $groups = [];

        foreach (Department::with(['overseers', 'volunteers.departments', 'latestContact'])->orderBy('name')->get() as $department) {
            if ($department->volunteers->isEmpty()) {
                continue;
            }

            $tokens = [
                'department_name' => $department->name,
                'overseer_names' => $department->overseers->pluck('name')->implode(', '),
                'response_due_date' => $this->dueDate(),
                'volunteer_list' => $generator->volunteerListHtml($department->volunteers),
            ];

            $groups[] = [
                'name' => $department->name,
                'key' => $department->contactKey(),
                'department' => $department,
                'recipients' => $generator->recipientLine($department->overseers),
                'subject' => $generator->renderPlain($template->subject, $tokens),
                'body' => $generator->render($template->body_html, $tokens),
            ];
        }

        return $groups;
    }

    /**
     * The response-due-date setting, formatted for the email with its own format setting
     * (T-058; default "F j", e.g. "May 15"). The date is shown as entered: no timezone
     * conversion.
     */
    private function dueDate(): string
    {
        return $this->dueDateCache ??= (function (): string {
            $raw = Setting::get('response_due_date', config('ivs.default_settings.response_due_date'));

            if (blank($raw)) {
                return '';
            }

            try {
                return Carbon::parse($raw)->format(Setting::responseDueDateFormat());
            } catch (\Throwable) {
                return (string) $raw;
            }
        })();
    }

    /**
     * Fall back to the config default template if a user somehow has none.
     */
    private function defaultTemplate(string $type): EmailTemplate
    {
        $defaults = config("ivs.default_templates.{$type}");

        return new EmailTemplate([
            'type' => $type,
            'subject' => $defaults['subject'],
            'body_html' => $defaults['body_html'],
        ]);
    }
}
