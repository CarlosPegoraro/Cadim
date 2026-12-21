<?php

use App\Livewire\HouseholdFinance;
use App\Models\User;
use Livewire\Livewire;

it('filters installments recurring and standalone entries alongside the other filters', function (string $section) {
    $user = User::factory()->create();
    $category = $user->categories()->create(['name' => 'Casa', 'type' => 'expense']);
    $base = ['type' => 'expense', 'description' => 'Compra', 'amount' => '10.00',
        'due_date' => today(), 'competence_month' => today()->startOfMonth(), 'status' => 'pending',
        'category_id' => $category->id];
    $ids = [];
    foreach (['installment', 'monthly', 'one_time'] as $recurrence) {
        $series = $user->transactionSeries()->create([
            'type' => 'expense', 'description' => 'Compra', 'amount' => '10.00',
            'recurrence' => $recurrence, 'starts_on' => today(), 'is_active' => false,
        ]);
        $ids[$recurrence] = $user->transactions()->create($base + ['transaction_series_id' => $series->id])->id;
    }
    $standalone = $user->transactions()->create($base);
    $user->transactions()->create(array_replace($base, ['status' => 'canceled']));
    $user->transactions()->create(array_replace($base, ['due_date' => today()->addMonthNoOverflow()]));
    User::factory()->create()->transactions()->create(array_replace($base, ['category_id' => null]));
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => $section]);
    foreach (['installment', 'monthly'] as $recurrence) {
        $component->set('transactionRecurrence', $recurrence);
        expect($component->viewData('items')->pluck('id')->all())->toBe([$ids[$recurrence]]);
    }
    $component->set('transactionRecurrence', 'one_time');
    expect($component->viewData('items')->pluck('id')->sort()->values()->all())->toBe([$ids['one_time'], $standalone->id]);
    $component->set('transactionType', 'expense')->set('transactionCategory', (string) $category->id)
        ->set('search', 'Compra')->set('sortBy', 'amount')->set('sortDirection', 'desc');
    expect($component->viewData('items')->total())->toBe(2)
        ->and($component->viewData('expense'))->toBe(4000);
    $component->set('paymentStatus', 'settled')->assertSee('Nenhum lançamento encontrado')
        ->set('paymentStatus', '')->set('transactionRecurrence', '');
    expect($component->viewData('items')->total())->toBe(4);

    foreach (range(1, 16) as $number) {
        $user->transactions()->create($base);
    }
    $component->call('nextPage')->set('transactionRecurrence', 'monthly');
    expect($component->viewData('items')->currentPage())->toBe(1)
        ->and($component->viewData('items')->pluck('id')->all())->toBe([$ids['monthly']]);
})->with(['home', 'transactions']);
