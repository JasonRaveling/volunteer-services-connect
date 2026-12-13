<?php

namespace App\Models;

use Database\Factories\DepartmentOverseerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DepartmentOverseer extends Model
{
    /** @use HasFactory<DepartmentOverseerFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['department_id', 'name', 'email'];

    /**
     * The department this overseer leads.
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
