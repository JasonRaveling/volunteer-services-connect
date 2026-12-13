<?php

namespace App\Models;

use Database\Factories\EmailTemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailTemplate extends Model
{
    /** @use HasFactory<EmailTemplateFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['user_id', 'type', 'subject', 'body_html'];

    /**
     * The user who owns this template.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
