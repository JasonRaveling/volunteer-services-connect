<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('congregations', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(0); // optimistic-lock seatbelt (§6a)
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('congregations', function (Blueprint $table) {
            $table->dropColumn('version');
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn('version');
        });
    }
};
