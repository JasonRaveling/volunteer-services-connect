<?php

namespace App\Models;

use App\Support\VolunteerOrder;
use Database\Factories\VolunteerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Volunteer extends Model
{
    /** @use HasFactory<VolunteerFactory> */
    use HasFactory, LogsActivity;

    /** @var list<string> */
    protected $fillable = [
        'first_name',
        'last_name',
        'congregation_id',
        'status',
        'notes_public',
        'notes_internal',
        'status_updated_at',
        'version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status_updated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Stamp status_updated_at whenever the status actually changes.
        static::saving(function (Volunteer $volunteer) {
            if ($volunteer->isDirty('status')) {
                $volunteer->status_updated_at = now();
            }

            // The alphabetical order's keys (T-097), from the names as saved.
            $volunteer->sort_last_name = VolunteerOrder::key($volunteer->last_name);
            $volunteer->sort_first_name = VolunteerOrder::key($volunteer->first_name);
        });
    }

    /**
     * Alphabetical by last name, then first name, then id (T-097): the same order as
     * VolunteerOrder::sort() in memory.
     *
     * @param  Builder<Volunteer>  $query
     */
    public function scopeOrderByName(Builder $query): void
    {
        $query->orderBy('sort_last_name')->orderBy('sort_first_name')->orderBy('id');
    }

    /**
     * The congregation this volunteer belongs to (nullable — "unknown").
     */
    public function congregation(): BelongsTo
    {
        return $this->belongsTo(Congregation::class);
    }

    /**
     * Departments this volunteer serves in (many-to-many).
     */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class)->withTimestamps();
    }

    /**
     * Convenience accessor for the volunteer's full name.
     */
    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['first_name', 'last_name', 'status', 'congregation_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $eventName) => $eventName);
    }

    /** Label shown in the activity log. */
    public function activityLabel(): string
    {
        return $this->full_name;
    }

    /**
     * Sync departments and log the membership change — activitylog can't see
     * many-to-many pivots itself. The initial assignment made while creating the
     * volunteer is not logged separately (the "created" entry already covers it).
     *
     * @param  array<int, int|string>  $departmentIds
     */
    public function syncDepartments(array $departmentIds, ?User $causer = null): void
    {
        $result = $this->departments()->sync($departmentIds);

        if ($this->wasRecentlyCreated || (empty($result['attached']) && empty($result['detached']))) {
            return;
        }

        $names = fn (array $ids): array => Department::whereIn('id', $ids)->orderBy('name')->pluck('name')->all();

        activity()
            ->performedOn($this)
            ->causedBy($causer)
            ->event('updated')
            ->withProperties([
                'added' => $names($result['attached']),
                'removed' => $names($result['detached']),
            ])
            ->log('updated');
    }
}
