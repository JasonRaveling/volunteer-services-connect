<?php

namespace App\Http\Controllers;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * "Contacted on" saves from the Emails page (T-086), shared by congregations and
 * departments. The Emails page's script posts JSON (no reload); without JavaScript the
 * form posts normally and comes back to the same accordion item. Any signed-in user may
 * record a contact. It appends a history row and an activity entry only: the record
 * itself is not changed, so edit locks and its version are left alone (T-085 D4).
 */
class ContactController extends Controller
{
    public function storeForCongregation(Request $request, Congregation $congregation): JsonResponse|RedirectResponse
    {
        return $this->store($request, $congregation);
    }

    public function storeForDepartment(Request $request, Department $department): JsonResponse|RedirectResponse
    {
        return $this->store($request, $department);
    }

    /**
     * @param  Congregation|Department  $contactable
     */
    private function store(Request $request, Model $contactable): JsonResponse|RedirectResponse
    {
        // A no-JS save from the filtered Emails page comes back filtered (T-089 §2.6).
        $back = route('dashboard', ['open' => $contactable->contactKey()]
            + ($request->input('assigned') === 'me' ? ['assigned' => 'me'] : []));
        $validator = Validator::make($request->only('contacted_on'), self::rules(), self::messages($contactable->contactNoun()));

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                throw new ValidationException($validator);
            }

            // A bag per item, so only this item's form shows the error (and its old value).
            return redirect($back)
                ->withErrors($validator, self::errorBag($contactable))
                ->withInput($request->only('contacted_on'));
        }

        $previous = $contactable->latestContact()->first();
        $user = $request->user();
        $date = $validator->validated()['contacted_on'];

        $contact = $contactable->contacts()->create([
            'contacted_on' => $date,
            'user_id' => $user->id,
            'contacted_by_name' => $user->name,
        ]);

        activity()->performedOn($contactable)->causedBy($user)
            ->event('updated')
            ->withProperties(['contacted_on' => $date])
            ->log('recorded contact');

        $latest = $contactable->latestContact()->first();
        $becameLatest = $latest->is($contact);
        $message = $becameLatest || $previous === null
            ? 'Contact date saved.'
            : "Saved {$contact->dateLabel()}. The last contact is still {$latest->dateLabel()} by {$latest->byName()}.";

        if ($request->expectsJson()) {
            return response()->json([
                'last' => [
                    'date_iso' => $latest->contacted_on->toDateString(),
                    'date_label' => $latest->dateLabel(),
                    'by' => $latest->byName(),
                ],
                'saved_label' => $contact->dateLabel(),
                'became_latest' => $becameLatest,
                'message' => $message,
            ]);
        }

        // became_latest: the partial shows the Save button's "Saved" state; only the older-date
        // note (the summary didn't change) is also shown as text (T-094).
        return redirect($back)->with('contact_status', ['key' => $contactable->contactKey(), 'message' => $message, 'became_latest' => $becameLatest]);
    }

    /** The error bag for one item's form, e.g. "contact_c12". */
    public static function errorBag(Model $contactable): string
    {
        return 'contact_'.$contactable->contactKey();
    }

    /**
     * @return array<string, mixed>
     */
    private static function rules(): array
    {
        return [
            'contacted_on' => ['bail', 'required', 'string', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.Setting::today()],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function messages(string $noun): array
    {
        $notADate = 'Enter a real date, for example 12/20/2026.';

        return [
            'contacted_on.required' => "Enter the date you contacted this {$noun}.",
            'contacted_on.string' => $notADate,
            'contacted_on.date_format' => $notADate,
            'contacted_on.after_or_equal' => 'Enter a date in 2000 or later.',
            'contacted_on.before_or_equal' => "The contact date can't be in the future. Choose today or an earlier date.",
        ];
    }
}
