<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('edit_locks', function (Blueprint $table) {
            $table->id();
            $table->string('lockable_type');
            $table->unsignedBigInteger('lockable_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['lockable_type', 'lockable_id']); // one active lock per record
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('edit_locks');
    }
};
