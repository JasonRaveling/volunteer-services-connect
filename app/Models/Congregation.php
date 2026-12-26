<?php

namespace App\Models;

use App\Concerns\HasContactHistory;
use Database\Factories\CongregationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Congregation extends Model
{
    /** @use HasFactory<CongregationFactory> */
    use HasContactHistory, HasFactory, LogsActivity;

    /** @var list<string> */
    protected $fillable = ['name', 'email', 'assigned_user_id', 'version'];

    /** assigned_user_id as int, so strict comparisons with a user id hold on every DB driver (T-089). */
    protected function casts(): array
    {
        return ['assigned_user_id' => 'integer'];
    }

    /**
     * Volunteers belonging to this congregation.
     */
    public function volunteers(): HasMany
    {
        return $this->hasMany(Volunteer::class);
    }

    /**
     * The staff member who looks after this congregation (T-086); null = not assigned.
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function contactNoun(): string
    {
        return 'congregation';
    }

    public function contactShowRoute(): string
    {
        return route('congregations.show', $this);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'assigned_user_id'])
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
