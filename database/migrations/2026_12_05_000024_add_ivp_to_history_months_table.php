<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('history_months', function (Blueprint $table): void {
            $table->decimal('closing_ivp', 12, 2)->nullable()->after('closing_epf');
        });
    }

    public function down(): void
    {
        Schema::table('history_months', function (Blueprint $table): void {
            $table->dropColumn('closing_ivp');
        });
    }
};
