<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contact history for congregations and departments (T-086): one append-only row per
     * "Contacted on" save. Polymorphic, so both share one table, model and endpoint; the
     * rows go when their congregation or department is deleted (HasContactHistory).
     */
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->morphs('contactable');
            $table->date('contacted_on');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // The saver's name at save time, so the history still names them after the user is deleted.
            $table->string('contacted_by_name');
            $table->timestamps();

            $table->index(['contactable_type', 'contactable_id', 'contacted_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
