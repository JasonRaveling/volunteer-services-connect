<?php

namespace App\Support;

use App\Models\Congregation;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

class ActivityPresenter
{
    /** Short subject type, e.g. "Volunteer". */
    public static function subjectType(Activity $activity): string
    {
        return $activity->subject_type ? class_basename($activity->subject_type) : '—';
    }

    /** A human label for the subject — works even after the subject was deleted. */
    public static function label(Activity $activity): string
    {
        $subject = $activity->subject;
        if ($subject && method_exists($subject, 'activityLabel')) {
            return $subject->activityLabel();
        }

        // Subject was deleted — recover a name from the logged change set.
        $attrs = self::newValues($activity) ?: self::oldValues($activity);

        if (filled($attrs['name'] ?? null)) {
            return $attrs['name'];
        }

        $full = trim(($attrs['first_name'] ?? '').' '.($attrs['last_name'] ?? ''));

        return $full !== '' ? $full : '#'.$activity->subject_id;
    }

    /**
     * Field-level changes as [field, from, to]. Empty for deletions.
     *
     * @return array<int, array{field: string, from: mixed, to: mixed}>
     */
    public static function changes(Activity $activity): array
    {
        // Department-membership change (logged manually with added/removed dept names).
        if ($activity->properties->has('added') || $activity->properties->has('removed')) {
            $changes = [];
            foreach (['added' => 'departments added', 'removed' => 'departments removed'] as $key => $label) {
                $names = (array) $activity->properties->get($key, []);
                if ($names !== []) {
                    $changes[] = ['field' => $label, 'from' => null, 'to' => implode(', ', $names)];
                }
            }

            return $changes;
        }

        // A recorded contact (T-086), logged by hand with the date contacted.
        if ($activity->properties->has('contacted_on')) {
            return [['field' => 'contacted on', 'from' => null, 'to' => self::contactDate($activity->properties->get('contacted_on'))]];
        }

        if ($activity->event === 'deleted') {
            return [];
        }

        $new = self::newValues($activity);
        $old = self::oldValues($activity);

        $changes = [];
        foreach (array_keys($new ?: $old) as $field) {
            $changes[] = [
                'field' => self::fieldLabel($field),
                // A field missing from "old" (e.g. on create) has no "from", not a "Not assigned" one.
                'from' => array_key_exists($field, $old) ? self::displayValue($field, $old[$field]) : null,
                // A removed share-link expiry reads "→ none" rather than ending in a bare arrow.
                'to' => self::displayValue($field, $new[$field] ?? null) ?? ($field === 'share_expires_on' ? 'none' : null),
            ];
        }

        return $changes;
    }

    /** Human-friendly field name ("congregation_id" reads as "congregation", "assigned_user_id" as "assigned to"). */
    private static function fieldLabel(string $field): string
    {
        return match ($field) {
            'congregation_id' => 'congregation',
            'assigned_user_id' => 'assigned to',
            default => str_replace('_', ' ', $field),
        };
    }

    /** Resolve foreign keys to something readable (congregation id -> name, user id -> name). */
    private static function displayValue(string $field, mixed $value): mixed
    {
        if ($field === 'assigned_user_id') {
            // Never the id: the user's name, or words for "nobody" and "since deleted".
            return is_null($value) ? 'Not assigned' : (User::find($value)?->name ?? 'a deleted user');
        }

        if ($field !== 'congregation_id' || is_null($value)) {
            return $value;
        }

        return Congregation::find($value)?->name ?? "#{$value}";
    }

    /** "2026-12-20" → "December 20, 2026"; anything unparsable is shown as stored. */
    private static function contactDate(mixed $value): string
    {
        try {
            return Carbon::createFromFormat('!Y-m-d', (string) $value)->format('F j, Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function newValues(Activity $activity): array
    {
        return (array) self::diff($activity)->get('attributes', []);
    }

    /**
     * @return array<string, mixed>
     */
    private static function oldValues(Activity $activity): array
    {
        return (array) self::diff($activity)->get('old', []);
    }

    /** The v5 attribute diff ({ attributes, old }), kept in its own column. */
    private static function diff(Activity $activity): Collection
    {
        return $activity->attribute_changes ?? collect();
    }
}
