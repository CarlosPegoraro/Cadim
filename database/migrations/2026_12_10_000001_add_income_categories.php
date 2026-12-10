<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $categories = [
            'Salário' => 'emerald', 'Dividendos' => 'green', 'Aluguéis' => 'amber',
            'Rendimentos' => 'blue', 'Serviços' => 'sky', 'Vendas' => 'violet', 'Outros' => 'teal',
        ];

        DB::table('users')->orderBy('id')->chunkById(100, function ($users) use ($categories): void {
            foreach ($users as $user) {
                foreach ($categories as $name => $color) {
                    DB::table('categories')->insertOrIgnore([
                        'user_id' => $user->id, 'name' => $name, 'type' => 'income',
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
