<?php

namespace App\Support;

use App\Models\Volunteer;
use Illuminate\Support\Collection;
use Transliterator;

/**
 * The one volunteer order (T-097): last name, then first name, then id. Case, accents and
 * punctuation don't count ("Ávila" sorts as "avila", "O'Brien" as "obrien", "de la Cruz"
 * with the d's), and ties fall back to the id so the order is stable.
 *
 * The same sort keys are stored on the volunteers table (sort_last_name, sort_first_name,
 * kept up to date by the model), so a paginated database query (orderByName) and an
 * in-memory sort (sort) always agree: both compare the keys byte by byte.
 */
class VolunteerOrder
{
    private static ?Transliterator $transliterator = null;

    /** The sort key for one name part: accents and punctuation removed, lower case, single spaces. */
    public static function key(?string $name): string
    {
        self::$transliterator ??= Transliterator::create('NFKD; [:Nonspacing Mark:] Remove; Latin-ASCII; [:Punctuation:] Remove; Lower(); NFC');
        $key = self::$transliterator->transliterate((string) $name);

        return trim(preg_replace('/\s+/u', ' ', $key === false ? mb_strtolower((string) $name) : $key));
    }

    public static function compare(Volunteer $a, Volunteer $b): int
    {
        return strcmp(self::key($a->last_name), self::key($b->last_name))
            ?: strcmp(self::key($a->first_name), self::key($b->first_name))
            ?: ($a->id <=> $b->id);
    }

    /**
     * @template TKey of array-key
     *
     * @param  Collection<TKey, Volunteer>  $volunteers
     * @return Collection<int, Volunteer>
     */
    public static function sort(Collection $volunteers): Collection
    {
        return $volunteers->sort(self::compare(...))->values();
    }
}
