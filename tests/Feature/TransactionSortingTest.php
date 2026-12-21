<?php

use App\Livewire\HouseholdFinance;
use App\Models\User;
use Livewire\Livewire;

it('sorts monthly transactions by each field in both directions before pagination', function (string $section) {
    $user = User::factory()->create();
    $start = today()->startOfMonth();
    $base = ['type' => 'expense', 'status' => 'pending', 'competence_month' => $start];
    $rows = collect([
        ['description' => 'zebra', 'amount' => '9.00', 'due_date' => $start->copy()->addDays(2), 'purchase_date' => $start],
        ['description' => 'Água', 'amount' => '100.00', 'due_date' => $start, 'purchase_date' => $start->copy()->addDay()],
        ['description' => 'mercado', 'amount' => '20.00', 'due_date' => $start->copy()->addDay(), 'purchase_date' => null],
    ])->map(fn ($attributes) => $user->transactions()->create($base + $attributes));
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => $section]);
    foreach ([
        'description' => [[1, 2, 0], [0, 2, 1]],
        'due_date' => [[1, 2, 0], [0, 2, 1]],
        'purchase_date' => [[0, 1, 2], [1, 0, 2]],
        'amount' => [[0, 2, 1], [1, 2, 0]],
    ] as $field => $orders) {
        $component->set('sortBy', $field);
        foreach (['asc', 'desc'] as $index => $direction) {
            $component->set('sortDirection', $direction);
            expect($component->viewData('items')->pluck('id')->all())
                ->toBe(array_map(fn ($row) => $rows[$row]->id, $orders[$index]));
        }
    }
    $component->set('transactionType', 'expense')->set('search', 'Água')->set('paymentStatus', 'pending');
    expect($component->viewData('items')->pluck('id')->all())->toBe([$rows[1]->id])
        ->and($component->viewData('expense'))->toBe(12900);
})->with(['home', 'transactions']);

it('resets pagination when changing sort field or direction and sorts the whole result set', function () {
    $user = User::factory()->create();
    foreach (range(1, 16) as $number) {
        $user->transactions()->create([
            'type' => 'expense', 'status' => 'pending', 'description' => 'Compra', 'amount' => $number.'.00',
            'due_date' => today(), 'competence_month' => today()->startOfMonth(),
        ]);
    }
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class)
        ->call('nextPage')->set('sortBy', 'amount');
    expect($component->viewData('items')->currentPage())->toBe(1)
        ->and($component->viewData('items')->first()->amount)->toBe('1.00');
    $component->call('nextPage');
    expect($component->viewData('items')->first()->amount)->toBe('16.00');
    $component->set('sortDirection', 'desc');
    expect($component->viewData('items')->currentPage())->toBe(1)
        ->and($component->viewData('items')->first()->amount)->toBe('16.00');
    $component->call('nextPage');
    expect($component->viewData('items')->first()->amount)->toBe('1.00');
});
