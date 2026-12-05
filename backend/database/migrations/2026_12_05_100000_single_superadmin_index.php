<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Un seul compte super admin, garanti par la base (index unique partiel PostgreSQL). */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE UNIQUE INDEX users_single_superadmin ON users ((role)) WHERE role = 'superadmin'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_single_superadmin');
    }
};
