<?php

namespace App\Models;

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
    use HasFactory, LogsActivity;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'share_token',
        'share_passphrase_hash',
        'share_token_created_at',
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
        ];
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
