<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $categoryId = DB::table('categories')
            ->where('type', 'expense')
            ->where('name', 'Payments')
            ->value('id');

        if ($categoryId === null) {
            return;
        }

        DB::table('subcategories')->insertOrIgnore([
            'category_id' => $categoryId,
            'name' => 'PTPTN Repayment',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Preserve the category and transaction associations on rollback.
    }
};
