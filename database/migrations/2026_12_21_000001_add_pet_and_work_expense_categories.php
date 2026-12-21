<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->orderBy('id')->chunkById(100, function ($users): void {
            foreach ($users as $user) {
                foreach (['Pet' => 'teal', 'Trabalho' => 'indigo'] as $name => $color) {
                    DB::table('categories')->insertOrIgnore([
                        'user_id' => $user->id, 'name' => $name, 'type' => 'expense',
                        'color' => $color, 'is_archived' => false,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Preserve categories that may already be referenced by financial history.
    }
};
