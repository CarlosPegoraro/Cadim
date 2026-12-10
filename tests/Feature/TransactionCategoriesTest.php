<?php

use App\Livewire\HouseholdFinance;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Livewire\Livewire;

it('offers categories for the selected type and saves the selected category', function (string $section) {
    $user = User::factory()->create();
    CategorySeeder::seedFor($user);
    $food = $user->categories()->where('name', 'Alimentação')->firstOrFail();
    $dividends = $user->categories()->where('name', 'Dividendos')->firstOrFail();
    $user->categories()->create(['name' => 'Antiga', 'type' => 'expense', 'is_archived' => true]);
    User::factory()->create()->categories()->create(['name' => 'Privada', 'type' => 'expense']);

    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => $section])
        ->call('newForm')->assertSee('Alimentação')->assertDontSee('Dividendos')
        ->assertDontSee('Antiga')->assertDontSee('Privada')
        ->set('description', 'Mercado')->set('amount', '120,50')->set('total', '241,00')
        ->set('categoryId', (string) $food->id)->call('create')->assertHasNoErrors();
    expect($user->transactions()->firstOrFail()->category_id)->toBe($food->id);

    if ($section !== 'installments') {
        $component->call('newForm')->set('categoryId', (string) $food->id)
            ->set('type', 'income')->assertSet('categoryId', '')
            ->assertViewHas('categories', fn ($categories) => $categories->every(fn ($category) => $category->type === 'income'))
            ->assertSee('Dividendos')->assertSee('Salário')->assertSee('Aluguéis')
            ->set('description', 'Dividendos recebidos')->set('amount', '50,00')
            ->set('categoryId', (string) $dividends->id)->call('create')->assertHasNoErrors();
        expect($user->transactions()->where('description', 'Dividendos recebidos')->firstOrFail()->category_id)->toBe($dividends->id);
    }
})->with(['transactions', 'recurring', 'installments']);

it('preserves a category when editing and clears it when changing the transaction type', function () {
    $user = User::factory()->create();
    CategorySeeder::seedFor($user);
    $food = $user->categories()->where('name', 'Alimentação')->firstOrFail();
    $salary = $user->categories()->where('name', 'Salário')->firstOrFail();
    $entry = $user->transactions()->create([
        'type' => 'expense', 'category_id' => $food->id, 'description' => 'Mercado', 'amount' => '100.00',
        'due_date' => today(), 'competence_month' => today()->startOfMonth(), 'status' => 'pending',
    ]);
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'transactions'])
        ->call('editOccurrence', $entry->id)->assertSet('categoryId', (string) $food->id)
        ->set('type', 'income')->assertSet('categoryId', '')
        ->set('categoryId', (string) $salary->id)->call('saveEdit')->assertHasNoErrors();
    expect($entry->fresh())->type->toBe('income')->category_id->toBe($salary->id);
    $component->call('editOccurrence', $entry->id)->assertSet('categoryId', (string) $salary->id)
        ->assertViewHas('categories', fn ($categories) => $categories->every(fn ($category) => $category->type === 'income'));
});

it('rejects categories from another type, owner or archived categories with a visible error', function () {
    $user = User::factory()->create();
    $categories = [
        $user->categories()->create(['name' => 'Salário', 'type' => 'income']),
        $user->categories()->create(['name' => 'Antiga', 'type' => 'expense', 'is_archived' => true]),
        User::factory()->create()->categories()->create(['name' => 'Privada', 'type' => 'expense']),
    ];
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class)
        ->call('newForm')->set('description', 'Mercado')->set('amount', '10,00');
    foreach ($categories as $category) {
        $component->set('categoryId', (string) $category->id)->call('create')
            ->assertHasErrors('categoryId')->assertSee('Selecione uma categoria válida.');
    }
    expect($user->transactions()->count())->toBe(0);
    $component->set('type', 'income')->assertHasNoErrors('categoryId')->assertSet('categoryId', '');
});

it('adds income defaults for existing users without duplicating or overwriting their categories', function () {
    $user = User::factory()->create();
    $salary = $user->categories()->create(['name' => 'Salário', 'type' => 'income', 'color' => 'pink', 'is_archived' => true]);
    $food = $user->categories()->create(['name' => 'Alimentação', 'type' => 'expense']);
    $migration = require database_path('migrations/2026_12_10_000001_add_income_categories.php');
    $migration->up();
    $migration->up();
    expect($user->categories()->where('type', 'income')->count())->toBe(7)
        ->and($salary->fresh())->color->toBe('pink')->is_archived->toBeTrue()
        ->and($food->fresh()->type)->toBe('expense');
    CategorySeeder::seedFor($user);
    CategorySeeder::seedFor($user);
    expect($user->categories()->where('type', 'income')->count())->toBe(7);
});
