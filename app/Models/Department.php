<?php

namespace App\Models;

use App\Concerns\HasContactHistory;
use Database\Factories\DepartmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Department extends Model
{
    /** @use HasFactory<DepartmentFactory> */
    use HasContactHistory, HasFactory, LogsActivity;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'share_token',
        'share_passphrase_hash',
        'share_token_created_at',
        'share_expires_on',
        'version',
    ];

    /** @var list<string> */
    protected $hidden = ['share_passphrase_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'share_token_created_at' => 'datetime',
            'share_expires_on' => 'date',
        ];
    }

    /**
     * Today's date (Y-m-d) in the Settings timezone: share-link expiry dates are
     * calendar days as the desk sees them, not UTC days.
     */
    public static function shareToday(): string
    {
        return Setting::today();
    }

    /** The Settings timezone that share-link expiry dates are counted in. */
    public static function shareTimezone(): string
    {
        return Setting::timezone();
    }

    /**
     * Whether the share link is past its expiry date. A link still works on its
     * expiry day and stops at midnight (Settings timezone) after it.
     */
    public function shareLinkExpired(): bool
    {
        return $this->share_expires_on !== null
            && $this->share_expires_on->toDateString() < static::shareToday();
    }

    /**
     * Overseers (name + optional email) who lead this department.
     */
    public function overseers(): HasMany
    {
        return $this->hasMany(DepartmentOverseer::class);
    }

    /**
     * Volunteers serving in this department (many-to-many).
     */
    public function volunteers(): BelongsToMany
    {
        return $this->belongsToMany(Volunteer::class)->withTimestamps();
    }

    public function contactNoun(): string
    {
        return 'department';
    }

    public function contactShowRoute(): string
    {
        return route('departments.show', $this);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $eventName) => $eventName);
    }

    /** Label shown in the activity log. */
    public function activityLabel(): string
    {
        return $this->name;
    }
}
