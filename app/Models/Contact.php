<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One recorded contact with a congregation or department (T-086). Append-only: there are
 * no routes to edit or delete a row. created_at is the "Recorded at" time.
 */
class Contact extends Model
{
    /** @var list<string> */
    protected $fillable = ['contacted_on', 'user_id', 'contacted_by_name'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contacted_on' => 'date',
        ];
    }

    /** The congregation or department that was contacted. */
    public function contactable(): MorphTo
    {
        return $this->morphTo();
    }

    /** Who saved it; null once that user is deleted (contacted_by_name keeps the name). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The saver's name, as stored when the contact was recorded. */
    public function byName(): string
    {
        return $this->contacted_by_name;
    }

    /** Whether the user who recorded it has since been deleted. */
    public function byFormerUser(): bool
    {
        return $this->user_id === null;
    }

    /** "December 20, 2026" (the share-link expiry format). */
    public function dateLabel(): string
    {
        return $this->contacted_on->format('F j, Y');
    }
}
