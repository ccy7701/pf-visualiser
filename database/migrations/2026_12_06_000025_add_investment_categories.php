<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Let the seeder populate an empty catalogue in its usual order.
        if (DB::table('categories')->doesntExist()) {
            return;
        }

        $now = now();

        DB::table('categories')->insertOrIgnore([
            ['name' => 'Investment Losses', 'type' => 'expense', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Investment Returns', 'type' => 'income', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        // Preserve transactions and history that use these categories.
    }
};
