<?php

namespace App\Models;

use Database\Factories\CongregationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Congregation extends Model
{
    /** @use HasFactory<CongregationFactory> */
    use HasFactory, LogsActivity;

    /** @var list<string> */
    protected $fillable = ['name', 'email', 'version'];

    /**
     * Volunteers belonging to this congregation.
     */
    public function volunteers(): HasMany
    {
        return $this->hasMany(Volunteer::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email'])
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
