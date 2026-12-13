<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class EditLock extends Model
{
    /** @var list<string> */
    protected $fillable = ['lockable_type', 'lockable_id', 'user_id', 'expires_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    /**
     * The record being locked (currently a Volunteer; reusable).
     */
    public function lockable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The user holding the lock.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
