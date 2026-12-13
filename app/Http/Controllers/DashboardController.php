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

        $volunteers = Volunteer::with(['congregation', 'departments'])
            ->orderBy('last_name')->orderBy('first_name')->get();

        return view('dashboard', [
            'openUnknown' => $request->query('open') === 'unknown',
            'boeGroups' => $this->boeGroups($generator, $boeTemplate, $volunteers),
            'overseerGroups' => $this->overseerGroups($generator, $overseerTemplate),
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

        foreach (Congregation::orderBy('name')->get() as $congregation) {
            $theirs = $volunteers->where('congregation_id', $congregation->id);
            if ($theirs->isNotEmpty()) {
                $groups[] = $this->boeGroup($generator, $template, $congregation->name, $congregation->email, $theirs);
            }
        }

        return $groups;
    }

    /**
     * @param  Collection<int, Volunteer>  $volunteers
     * @return array<string, mixed>
     */
    private function boeGroup(EmailGenerator $generator, EmailTemplate $template, string $name, ?string $email, $volunteers): array
    {
        $tokens = [
            'congregation_name' => $name,
            'response_due_date' => $this->dueDate(),
            'volunteer_list' => $generator->volunteerListHtml($volunteers),
        ];

        return [
            'name' => $name,
            'email' => $email,
            'unknown' => false,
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

        foreach (Department::with(['overseers', 'volunteers.departments'])->orderBy('name')->get() as $department) {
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
