<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Option de départ tardif : heure de départ qu'elle donne au séjour ; null = option ordinaire. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extras', function (Blueprint $table) {
            $table->time('check_out_time')->nullable()->after('lead_time_hours');
        });
    }

    public function down(): void
    {
        Schema::table('extras', function (Blueprint $table) {
            $table->dropColumn('check_out_time');
        });
    }
};
