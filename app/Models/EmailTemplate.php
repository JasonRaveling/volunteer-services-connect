<?php

namespace App\Models;

use App\Support\TemplateSanitizer;
use Database\Factories\EmailTemplateFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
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
     * The body is sanitised on every write and again on read, so rows saved before
     * sanitising existed (or written straight to the DB) are never output raw.
     * The sanitiser is idempotent, so clean rows come back unchanged.
     */
    protected function bodyHtml(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => TemplateSanitizer::clean($value),
            set: fn (?string $value) => TemplateSanitizer::clean($value),
        );
    }

    /**
     * The user who owns this template.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
