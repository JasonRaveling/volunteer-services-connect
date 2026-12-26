<?php

namespace App\Concerns;

use App\Models\Contact;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * A congregation or department whose contacts are recorded (T-086). The model names
 * itself with contactNoun() ("congregation") and its page with contactShowRoute().
 */
trait HasContactHistory
{
    /** A polymorphic relation has no foreign key, so remove the history here. */
    public static function bootHasContactHistory(): void
    {
        static::deleting(fn (self $model) => $model->contacts()->delete());
    }

    /** Every recorded contact (unordered; use contactHistory() for display). */
    public function contacts(): MorphMany
    {
        return $this->morphMany(Contact::class, 'contactable');
    }

    /**
     * The contact with the latest date contacted (ties: the last one recorded), not the
     * last one saved: a back-filled older date never replaces a newer one (T-085 D2).
     */
    public function latestContact(): MorphOne
    {
        return $this->morphOne(Contact::class, 'contactable')->ofMany(['contacted_on' => 'max', 'id' => 'max']);
    }

    /** Newest first: date contacted, then recorded at, then id. */
    public function contactHistory(): MorphMany
    {
        return $this->contacts()
            ->orderByDesc('contacted_on')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /** "c12" / "d3": the key used for ?open= on the Emails page and for error bags. */
    public function contactKey(): string
    {
        return substr($this->contactNoun(), 0, 1).$this->getKey();
    }

    abstract public function contactNoun(): string;

    abstract public function contactShowRoute(): string;
}
