<?php

namespace App\Support;

use App\Models\Congregation;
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

        if ($activity->event === 'deleted') {
            return [];
        }

        $new = self::newValues($activity);
        $old = self::oldValues($activity);

        $changes = [];
        foreach (array_keys($new ?: $old) as $field) {
            $changes[] = [
                'field' => self::fieldLabel($field),
                'from' => self::displayValue($field, $old[$field] ?? null),
                // A removed share-link expiry reads "→ none" rather than ending in a bare arrow.
                'to' => self::displayValue($field, $new[$field] ?? null) ?? ($field === 'share_expires_on' ? 'none' : null),
            ];
        }

        return $changes;
    }

    /** Human-friendly field name (and "congregation_id" reads as "congregation"). */
    private static function fieldLabel(string $field): string
    {
        return $field === 'congregation_id' ? 'congregation' : str_replace('_', ' ', $field);
    }

    /** Resolve foreign keys to something readable (congregation id -> name). */
    private static function displayValue(string $field, mixed $value): mixed
    {
        if ($field !== 'congregation_id' || is_null($value)) {
            return $value;
        }

        return Congregation::find($value)?->name ?? "#{$value}";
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
