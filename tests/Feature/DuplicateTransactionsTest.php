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
        ->assertSee('Nenhuma duplicata ou parcela inválida encontrada')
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

it('finds repeated monthly occurrences despite different dates, descriptions, amounts and payment states', function () {
    $user = User::factory()->create();
    $series = $user->transactionSeries()->create([
        'type' => 'expense', 'amount' => '100.00', 'description' => 'Internet mensal',
        'recurrence' => 'monthly', 'starts_on' => '2026-11-10', 'is_active' => false,
    ]);
    $base = ['user_id' => $user->id, 'type' => 'expense', 'amount' => '100.00', 'description' => 'Internet mensal', 'due_date' => '2027-04-10', 'competence_month' => '2027-04-01', 'status' => 'pending'];
    $original = $series->occurrences()->create($base);
    $copy = $series->occurrences()->create(array_replace($base, ['due_date' => '2027-04-22', 'amount' => '105.00', 'description' => 'Internet ajustada', 'status' => 'settled']));
    // A different competence rescheduled into April is a separate monthly bill.
    $series->occurrences()->create(array_replace($base, ['due_date' => '2027-04-08', 'competence_month' => '2027-03-01']));
    $series->occurrences()->create(array_replace($base, ['due_date' => '2027-05-10', 'competence_month' => '2027-05-01']));

    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'transactions'])
        ->set('month', '2027-04')->set('onlyDuplicates', true)
        ->assertSee('2 ocorrências da mesma recorrência no mês')
        ->assertViewHas('items', fn ($items) => $items->pluck('id')->all() === [$original->id, $copy->id])
        ->assertViewHas('expense', 30500);

    $component->set('paymentStatus', 'settled')->set('search', 'ajustada')
        ->assertViewHas('items', fn ($items) => $items->total() === 1 && $items->first()->id === $copy->id)
        ->call('delete', $copy->id)
        ->assertViewHas('items', fn ($items) => $items->total() === 0)
        ->set('paymentStatus', '')->set('search', '')
        ->assertViewHas('items', fn ($items) => $items->total() === 0)
        ->assertViewHas('expense', 20000);
    expect($original->fresh()->status)->toBe('pending')->and($copy->fresh()->status)->toBe('canceled');
});

it('flags installment overruns and repeated installment numbers while preserving valid installments', function () {
    $user = User::factory()->create();
    $series = $user->transactionSeries()->create([
        'type' => 'expense', 'amount' => '225.00', 'description' => 'Compra parcelada',
        'recurrence' => 'installment', 'installments' => 2, 'starts_on' => '2026-12-20', 'is_active' => true,
    ]);
    $base = ['user_id' => $user->id, 'type' => 'expense', 'amount' => '225.00', 'description' => 'Compra parcelada', 'due_date' => '2027-02-10', 'competence_month' => '2027-02-01', 'status' => 'pending'];
    $valid = $series->occurrences()->create($base + ['installment_number' => 1]);
    $overrun = $series->occurrences()->create(array_replace($base, ['due_date' => '2027-02-20', 'installment_number' => 3, 'status' => 'settled']));
    $repeated = $series->occurrences()->create(array_replace($base, ['due_date' => '2027-02-22', 'installment_number' => 1, 'description' => 'Cópia antiga', 'amount' => '220.00']));
    $lastValid = $series->occurrences()->create(array_replace($base, ['due_date' => '2027-02-23', 'installment_number' => 2]));
    $series->occurrences()->create(array_replace($base, ['due_date' => '2027-02-24', 'installment_number' => 4, 'status' => 'canceled']));
    $other = User::factory()->create();
    $otherSeries = $other->transactionSeries()->create([
        'type' => 'expense', 'amount' => '225.00', 'description' => 'Outra compra',
        'recurrence' => 'installment', 'installments' => 2, 'starts_on' => '2026-12-20', 'is_active' => true,
    ]);
    $otherSeries->occurrences()->create(array_replace($base, ['user_id' => $other->id, 'description' => 'Parcela de outro usuário', 'installment_number' => 8]));

    $component = Livewire::actingAs($user)->test(HouseholdFinance::class)
        ->set('month', '2027-02')->set('onlyDuplicates', true)
        ->assertSee('Parcela acima do total contratado')->assertSee('2 ocorrências da mesma parcela')
        ->assertDontSee('Parcela de outro usuário')
        ->assertViewHas('items', fn ($items) => $items->total() === 3 && $items->pluck('id')->sort()->values()->all() === collect([$valid->id, $overrun->id, $repeated->id])->sort()->values()->all());
    $component->call('delete', $overrun->id)->call('delete', $repeated->id)
        ->assertViewHas('items', fn ($items) => $items->total() === 0)
        ->set('onlyDuplicates', false)
        ->assertViewHas('items', fn ($items) => $items->pluck('id')->sort()->values()->all() === [$valid->id, $lastValid->id]);
});

it('keeps recurring duplicates grouped together across pagination and separates distinct monthly series', function () {
    $user = User::factory()->create();
    $ids = [];
    for ($index = 0; $index < 9; $index++) {
        $series = $user->transactionSeries()->create([
            'type' => 'income', 'amount' => '1000.00', 'description' => 'Receita mensal',
            'recurrence' => 'monthly', 'starts_on' => '2026-11-10', 'is_active' => false,
        ]);
        $base = ['user_id' => $user->id, 'type' => 'income', 'amount' => (string) (1000 + $index), 'description' => 'Receita mensal', 'competence_month' => '2027-04-01'];
        $ids[] = $series->occurrences()->create($base + ['due_date' => '2027-04-10', 'status' => 'pending'])->id;
        $ids[] = $series->occurrences()->create($base + ['due_date' => '2027-04-22', 'status' => 'settled'])->id;
    }
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class)
        ->set('month', '2027-04')->call('gotoPage', 2)->set('onlyDuplicates', true)
        ->assertViewHas('items', fn ($items) => $items->total() === 18 && $items->count() === 15 && $items->currentPage() === 1);
    $all = $component->viewData('items')->pluck('id')->all();
    $component->call('nextPage');
    $all = [...$all, ...$component->viewData('items')->pluck('id')->all()];
    expect($all)->toHaveCount(18)->and(collect($all)->sort()->values()->all())->toBe($ids);
    foreach (array_chunk($all, 2) as [$first, $second]) {
        expect($user->transactions()->findOrFail($first)->transaction_series_id)
            ->toBe($user->transactions()->findOrFail($second)->transaction_series_id);
    }
    $component->set('month', '2027-05')->assertViewHas('items', fn ($items) => $items->total() === 0 && $items->currentPage() === 1);
});

it('does not flag separate monthly series just because their titles and amounts match', function () {
    $user = User::factory()->create();
    foreach ([10, 22] as $day) {
        $series = $user->transactionSeries()->create([
            'type' => 'expense', 'amount' => '100.00', 'description' => 'Conta mensal',
            'recurrence' => 'monthly', 'starts_on' => '2026-11-10', 'is_active' => false,
        ]);
        $series->occurrences()->create([
            'user_id' => $user->id, 'type' => 'expense', 'amount' => '100.00', 'description' => 'Conta mensal',
            'due_date' => "2027-04-$day", 'competence_month' => '2027-04-01', 'status' => 'pending',
        ]);
    }
    Livewire::actingAs($user)->test(HouseholdFinance::class)
        ->set('month', '2027-04')->set('onlyDuplicates', true)
        ->assertViewHas('items', fn ($items) => $items->total() === 0);
});
