<?php

use App\Livewire\HouseholdFinance;
use App\Models\User;
use Livewire\Livewire;

it('finds all copies in the selected month without mixing owners, dates, amounts or sources', function () {
    $user = User::factory()->create();
    $base = ['type' => 'expense', 'amount' => '100.00', 'description' => 'Internet', 'due_date' => '2026-02-10', 'competence_month' => '2026-02-01', 'status' => 'pending'];
    $first = $user->transactions()->create($base);
    $second = $user->transactions()->create(array_replace($base, ['description' => ' INTERNET ', 'status' => 'settled']));
    foreach ([
        ['amount' => '101.00'], ['type' => 'income'], ['due_date' => '2026-02-11'],
        ['status' => 'canceled'], ['due_date' => '2026-03-10'],
        ['financial_account_id' => $user->accounts()->create(['name' => 'Banco', 'type' => 'checking', 'initial_balance' => 0])->id],
    ] as $changes) {
        $user->transactions()->create(array_replace($base, $changes));
    }
    User::factory()->create()->transactions()->create(array_replace($base, ['description' => 'Somente outro usuário']));
    $user->transactions()->create(array_replace($base, ['description' => 'Somente outro usuário']));

    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'transactions'])
        ->set('month', '2026-02')->set('onlyDuplicates', true)
        ->assertSee('2 semelhantes')->assertDontSee('Somente outro usuário')
        ->assertViewHas('items', fn ($items) => $items->total() === 2 && $items->pluck('id')->all() === [$first->id, $second->id]);

    $component->set('paymentStatus', 'pending')
        ->assertViewHas('items', fn ($items) => $items->total() === 1 && $items->first()->id === $first->id)
        ->set('paymentStatus', '')->set('month', '2026-03')
        ->assertSee('Nenhuma possível duplicata encontrada')
        ->assertViewHas('items', fn ($items) => $items->total() === 0);
});

it('checks duplicates before pagination and updates the results after a copy is removed', function () {
    $user = User::factory()->create();
    $base = ['type' => 'expense', 'amount' => '20.00', 'description' => 'Compra repetida', 'due_date' => '2026-02-15', 'competence_month' => '2026-02-01', 'status' => 'pending'];
    foreach (range(1, 16) as $index) {
        $user->transactions()->create($base);
    }
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'transactions'])
        ->set('month', '2026-02')->call('gotoPage', 2)->set('onlyDuplicates', true)
        ->assertViewHas('items', fn ($items) => $items->total() === 16 && $items->currentPage() === 1 && $items->count() === 15)
        ->call('nextPage')->assertViewHas('items', fn ($items) => $items->count() === 1);

    $user->transactions()->where('id', '!=', $user->transactions()->first()->id)->delete();
    $component->call('$refresh')->assertViewHas('items', fn ($items) => $items->total() === 0 && $items->currentPage() === 1);
});
