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
        ->call('newForm')->assertSee('Alimentação')
        ->assertViewHas('categories', fn ($categories) => $categories->every(fn ($category) => $category->type === 'expense' && ! $category->is_archived && $category->user_id === $user->id))
        ->assertDontSee('Privada')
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

it('adds pet and work expense categories for existing and new users without overwriting customizations', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $pet = $user->categories()->create(['name' => 'Pet', 'type' => 'expense', 'color' => 'pink', 'is_archived' => true]);
    $income = $user->categories()->create(['name' => 'Trabalho', 'type' => 'income']);
    $migration = require database_path('migrations/2026_12_21_000001_add_pet_and_work_expense_categories.php');
    $migration->up();
    $migration->up();
    foreach ([$user, $other] as $owner) {
        expect($owner->categories()->where('type', 'expense')->whereIn('name', ['Pet', 'Trabalho'])->count())->toBe(2);
    }
    expect($pet->fresh())->color->toBe('pink')->is_archived->toBeTrue()
        ->and($income->fresh()->type)->toBe('income');

    $new = User::factory()->create();
    CategorySeeder::seedFor($new);
    CategorySeeder::seedFor($new);
    expect($new->categories()->where('type', 'expense')->whereIn('name', ['Pet', 'Trabalho'])->count())->toBe(2);
    Livewire::actingAs($new)->test(HouseholdFinance::class)->call('newForm')
        ->assertSee('Pet')->assertSee('Trabalho')
        ->assertViewHas('categories', fn ($categories) => $categories->whereIn('name', ['Pet', 'Trabalho'])->count() === 2);
});

it('updates the recurring category for pending entries from today and newly generated months', function () {
    $user = User::factory()->create();
    $old = $user->categories()->create(['name' => 'Casa', 'type' => 'expense']);
    $new = $user->categories()->create(['name' => 'Serviços', 'type' => 'expense']);
    $series = $user->transactionSeries()->create([
        'type' => 'expense', 'category_id' => $old->id, 'description' => 'Internet', 'amount' => '100.00',
        'recurrence' => 'monthly', 'recurrence_day' => today()->day, 'starts_on' => today(), 'is_active' => true,
    ]);
    $entries = collect([
        ['pending', today()], ['pending', today()->addMonthNoOverflow()],
        ['pending', today()->subMonthNoOverflow()], ['settled', today()->addMonthsNoOverflow(2)],
        ['canceled', today()->addMonthsNoOverflow(3)],
    ])->map(fn ($data) => $series->occurrences()->create([
        'user_id' => $user->id, 'type' => 'expense', 'category_id' => $old->id,
        'description' => 'Internet', 'amount' => '100.00', 'status' => $data[0],
        'due_date' => $data[1], 'competence_month' => $data[1]->copy()->startOfMonth(),
    ]));

    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'recurring'])
        ->call('editFutureSeries', $series->id)->assertSet('categoryId', (string) $old->id)
        ->assertSee('series-category-select-expense', false)->assertSee('Serviços')
        ->set('categoryId', (string) $new->id)->call('saveFutureSeries')->assertHasNoErrors();
    expect($series->fresh()->category_id)->toBe($new->id)
        ->and($entries->map(fn ($entry) => $entry->fresh()->category_id)->all())
        ->toBe([$new->id, $new->id, $old->id, $old->id, $old->id]);

    $component->set('month', today()->addMonthsNoOverflow(4)->format('Y-m'));
    expect($series->occurrences()->latest('due_date')->firstOrFail()->category_id)->toBe($new->id);
    $component->call('editFutureSeries', $series->id)->set('categoryId', '')
        ->call('saveFutureSeries')->assertHasNoErrors();
    expect($series->fresh()->category_id)->toBeNull()
        ->and($entries->first()->fresh()->category_id)->toBeNull();
});

it('validates recurring categories and allows selecting a category after changing type', function () {
    $user = User::factory()->create();
    $food = $user->categories()->create(['name' => 'Alimentação', 'type' => 'expense']);
    $salary = $user->categories()->create(['name' => 'Salário', 'type' => 'income']);
    $archived = $user->categories()->create(['name' => 'Antiga', 'type' => 'expense', 'is_archived' => true]);
    $private = User::factory()->create()->categories()->create(['name' => 'Privada', 'type' => 'expense']);
    $series = $user->transactionSeries()->create([
        'type' => 'expense', 'category_id' => $food->id, 'description' => 'Mensal', 'amount' => '100.00',
        'recurrence' => 'monthly', 'starts_on' => today(), 'is_active' => true,
    ]);
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'recurring'])
        ->call('editFutureSeries', $series->id);
    foreach ([$salary->id, $archived->id, $private->id, 999999] as $invalid) {
        $component->set('categoryId', (string) $invalid)->call('saveFutureSeries')
            ->assertHasErrors('categoryId')->assertSee('Selecione uma categoria válida.');
        expect($series->fresh()->category_id)->toBe($food->id);
    }
    $component->set('type', 'income')->assertSet('categoryId', '')->assertHasNoErrors('categoryId')
        ->assertSee('Salário')
        ->assertViewHas('categories', fn ($categories) => $categories->pluck('id')->all() === [$salary->id])
        ->set('categoryId', (string) $salary->id)->call('saveFutureSeries')->assertHasNoErrors();
    expect($series->fresh())->type->toBe('income')->category_id->toBe($salary->id);
});

it('filters monthly entries by categories of the selected type independently of the edit form', function (string $section) {
    $user = User::factory()->create();
    $salary = $user->categories()->create(['name' => 'Salário', 'type' => 'income']);
    $food = $user->categories()->create(['name' => 'Alimentação', 'type' => 'expense']);
    $archived = $user->categories()->create(['name' => 'Antiga', 'type' => 'expense', 'is_archived' => true]);
    $private = User::factory()->create()->categories()->create(['name' => 'Privada', 'type' => 'income']);
    $base = ['type' => 'expense', 'description' => 'Mercado', 'amount' => '10.00',
        'due_date' => today(), 'competence_month' => today()->startOfMonth(), 'status' => 'pending'];
    foreach (range(1, 16) as $index) {
        $user->transactions()->create($base + ['category_id' => $food->id]);
    }
    $received = $user->transactions()->create(array_replace($base, ['type' => 'income', 'category_id' => $salary->id, 'description' => 'Salário recebido', 'status' => 'settled']));
    $user->transactions()->create(array_replace($base, ['type' => 'income', 'category_id' => $salary->id, 'description' => 'Salário pendente']));
    $uncategorized = $user->transactions()->create($base);
    $old = $user->transactions()->create($base + ['category_id' => $archived->id]);
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => $section])
        ->assertViewHas('filterCategories', fn ($categories) => $categories->count() === 3 && ! $categories->contains('id', $private->id))
        ->call('nextPage')->set('transactionCategory', (string) $salary->id);
    expect($component->viewData('items')->currentPage())->toBe(1)
        ->and($component->viewData('items')->total())->toBe(2)
        ->and($component->viewData('income'))->toBe(2000)
        ->and($component->viewData('expense'))->toBe(18000);
    $component->set('transactionType', 'income')->assertSet('transactionCategory', '')
        ->assertViewHas('filterCategories', fn ($categories) => $categories->pluck('id')->all() === [$salary->id])
        ->set('transactionCategory', (string) $salary->id)->set('paymentStatus', 'settled')->set('search', 'recebido');
    expect($component->viewData('items')->pluck('id')->all())->toBe([$received->id]);
    $component->set('search', 'inexistente')->assertSee('Nenhum lançamento encontrado')
        ->set('search', '')->set('paymentStatus', '')->set('transactionType', 'expense')
        ->assertSet('transactionCategory', '')
        ->assertViewHas('filterCategories', fn ($categories) => $categories->count() === 2 && $categories->every(fn ($category) => $category->type === 'expense'))
        ->set('transactionCategory', 'none');
    expect($component->viewData('items')->pluck('id')->all())->toBe([$uncategorized->id]);
    $component->set('transactionCategory', (string) $archived->id);
    expect($component->viewData('items')->pluck('id')->all())->toBe([$old->id]);
    $component->call('newForm')->set('type', 'income');
    expect($component->viewData('filterCategories')->every(fn ($category) => $category->type === 'expense'))->toBeTrue();
    $component->call('closeForm')->set('transactionCategory', '')->call('nextPage')->set('transactionType', '')
        ->assertSet('transactionCategory', '');
    expect($component->viewData('items')->currentPage())->toBe(1)
        ->and($component->viewData('items')->total())->toBe(20);
})->with(['home', 'transactions']);
