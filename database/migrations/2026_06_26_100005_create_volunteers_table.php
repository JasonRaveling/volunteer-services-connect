<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('volunteers', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->foreignId('congregation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('waiting')->index(); // waiting | approved | denied
            $table->text('notes_public')->nullable();   // shown in lists + emails
            $table->text('notes_internal')->nullable();  // managers only, never public
            $table->timestamp('status_updated_at')->nullable();
            $table->unsignedInteger('version')->default(0); // optimistic-lock seatbelt (§6a)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('volunteers');
    }
};
