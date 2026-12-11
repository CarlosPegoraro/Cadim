<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_accounts', function (Blueprint $table) {
            $table->boolean('billing_cycle_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('financial_accounts', fn (Blueprint $table) => $table->dropColumn('billing_cycle_enabled'));
    }
};
