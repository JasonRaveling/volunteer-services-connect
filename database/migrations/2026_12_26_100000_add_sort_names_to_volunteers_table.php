<?php

use App\Support\VolunteerOrder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('volunteers', function (Blueprint $table) {
            // Normalised names for the alphabetical order (T-097, App\Support\VolunteerOrder):
            // the Volunteers page sorts by these in the database. Kept up to date by the model.
            $table->string('sort_last_name')->default('')->after('last_name');
            $table->string('sort_first_name')->default('')->after('sort_last_name');
            $table->index(['sort_last_name', 'sort_first_name', 'id']);
        });

        DB::table('volunteers')->select(['id', 'first_name', 'last_name'])->orderBy('id')->each(function ($row) {
            DB::table('volunteers')->where('id', $row->id)->update([
                'sort_last_name' => VolunteerOrder::key($row->last_name),
                'sort_first_name' => VolunteerOrder::key($row->first_name),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('volunteers', function (Blueprint $table) {
            $table->dropIndex(['sort_last_name', 'sort_first_name', 'id']);
            $table->dropColumn(['sort_last_name', 'sort_first_name']);
        });
    }
};
