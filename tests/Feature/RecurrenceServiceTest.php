<?php

use App\Livewire\HouseholdFinance;
use App\Models\User;
use App\Services\RecurrenceService;
use App\Services\TransactionImportService;
use App\Services\TransactionService;
use Carbon\Carbon;
use Livewire\Livewire;

it('generates pending occurrences, keeps month-end dates and stops at the installment count', function () {
    $user = User::factory()->create();
    $series = $user->transactionSeries()->create([
        'type' => 'expense', 'amount' => '33.33', 'description' => 'Compra parcelada',
        'recurrence' => 'installment', 'installments' => 3, 'starts_on' => '2026-01-31', 'is_active' => true,
    ]);
    $service = app(RecurrenceService::class);
    $service->materialize($series, Carbon::parse('2026-12-31'));
    $service->materialize($series, Carbon::parse('2026-12-31'));
    $rows = $series->occurrences()->orderBy('due_date')->get();
    expect($rows->pluck('due_date')->map->toDateString()->all())->toBe(['2026-01-31', '2026-02-28', '2026-03-31'])
        ->and($rows->pluck('status')->unique()->all())->toBe(['pending'])
        ->and($rows->whereNotNull('settled_at'))->toHaveCount(0);
});

it('does not duplicate recurring entries when the generator and screen use different days', function () {
    $user = User::factory()->create();
    $series = $user->transactionSeries()->create([
        'type' => 'expense', 'amount' => '80.00', 'description' => 'Conta mensal',
        'recurrence' => 'monthly', 'recurrence_day' => 10, 'starts_on' => '2026-01-05', 'is_active' => true,
    ]);
    $entry = $series->occurrences()->create([
        'user_id' => $user->id, 'type' => 'expense', 'amount' => '80.00', 'description' => 'Conta mensal',
        'due_date' => '2026-02-20', 'competence_month' => '2026-02-01', 'status' => 'settled', 'settled_at' => '2026-02-20',
    ]);
    app(RecurrenceService::class)->materialize($series, Carbon::parse('2026-03-31'));
    Livewire::actingAs($user)->test(HouseholdFinance::class)->set('month', '2026-02')->set('search', 'Conta');
    expect($series->occurrences()->whereBetween('due_date', ['2026-02-01', '2026-02-28'])->count())->toBe(1)
        ->and($entry->fresh()->status)->toBe('settled')
        ->and($series->occurrences()->whereDate('due_date', '2026-03-10')->exists())->toBeTrue();
});

it('does not recreate a settled monthly entry when its default day is changed', function () {
    $user = User::factory()->create();
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'recurring'])
        ->set('description', 'Internet mensal')->set('amount', '100,00')
        ->set('date', today()->startOfMonth()->toDateString())->set('day', '5')->call('create');
    $series = $user->transactionSeries()->firstOrFail();
    $current = $series->occurrences()->whereBetween('due_date', [today()->startOfMonth(), today()->endOfMonth()])->firstOrFail();
    $current->update(['status' => 'settled', 'settled_at' => today()]);
    $component->call('editFutureSeries', $series->id)->set('day', '20')->call('saveFutureSeries');
    expect($series->occurrences()->whereBetween('due_date', [today()->startOfMonth(), today()->endOfMonth()])->count())->toBe(1);
});

it('does not recreate deleted entries through automatic materialization', function () {
    $user = User::factory()->create();
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class)
        ->set('description', 'Compra removida')->set('amount', '100,00')->call('create');
    $entry = $user->transactions()->firstOrFail();
    $series = $entry->series;
    $component->call('delete', $entry->id);
    app(RecurrenceService::class)->materialize($series->fresh(), today()->addMonths(2));
    expect($user->transactions()->where('status', '!=', 'canceled')->count())->toBe(0);
});

it('creates transactions without automatically confirming any installment', function () {
    $user = User::factory()->create();
    $series = app(TransactionService::class)->create($user, [
        'type' => 'expense', 'amount' => '120.00', 'description' => 'Nova compra',
        'recurrence' => 'installment', 'installments' => 3, 'due_date' => today()->toDateString(), 'is_active' => true,
    ]);
    expect($series->occurrences()->where('status', 'settled')->count())->toBe(0)
        ->and($series->occurrences()->count())->toBe(3);
});

it('keeps canceled and individually rescheduled monthly occurrences from being recreated', function () {
    $user = User::factory()->create();
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'recurring'])
        ->set('description', 'Água mensal')->set('amount', '80,00')->set('day', '15')
        ->set('date', today()->startOfMonth()->toDateString())->call('create');
    $series = $user->transactionSeries()->firstOrFail();
    $entry = $series->occurrences()->whereDate('competence_month', today()->startOfMonth())->firstOrFail();
    $component->call('editOccurrence', $entry->id)->set('date', today()->addMonthNoOverflow()->startOfMonth()->toDateString())
        ->call('saveEdit')->assertHasNoErrors();
    expect($entry->fresh()->competence_month->toDateString())->toBe(today()->startOfMonth()->toDateString());
    $component->call('delete', $entry->id);
    app(RecurrenceService::class)->materialize($series, today()->addMonths(12));
    expect($series->occurrences()->whereDate('competence_month', today()->startOfMonth())->count())->toBe(1)
        ->and($entry->fresh()->status)->toBe('canceled');
});

it('confirms only the selected payment and safely repeats confirmation or reversal', function () {
    $user = User::factory()->create();
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class)
        ->set('description', 'Compra A')->set('amount', '100,00')->call('create')
        ->set('description', 'Compra B')->set('amount', '200,00')->call('create');
    [$first, $second] = $user->transactions()->orderBy('id')->get()->all();
    $component->call('setPaymentStatus', $first->id, true)->assertSee('Pagamento confirmado.')
        ->call('setPaymentStatus', $first->id, true)->assertSee('Pagamento confirmado.');
    expect($first->fresh()->status)->toBe('settled')->and($second->fresh()->status)->toBe('pending');
    $component->call('setPaymentStatus', $first->id, false)->assertSee('Pagamento desfeito.')
        ->call('setPaymentStatus', $first->id, false)->assertSee('Pagamento desfeito.');
    expect($first->fresh()->status)->toBe('pending')->and($first->fresh()->settled_at)->toBeNull();
    $component->call('delete', $first->id)->call('setPaymentStatus', $first->id, true);
    expect($first->fresh()->status)->toBe('canceled');
});

it('keeps installment cents and canceled installments unchanged when materialized again', function () {
    $user = User::factory()->create();
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'installments'])
        ->set('description', 'Compra da casa')->set('type', 'expense')->set('date', '2026-01-31')
        ->set('total', '100,00')->set('installments', '3')->call('create');
    $series = $user->transactionSeries()->firstOrFail();
    $first = $series->occurrences()->orderBy('installment_number')->firstOrFail();
    $component->call('delete', $first->id);
    app(RecurrenceService::class)->materialize($series, Carbon::parse('2027-12-31'));
    expect($series->occurrences()->count())->toBe(3)
        ->and($series->occurrences()->sum('amount'))->toEqual(100)
        ->and($first->fresh()->status)->toBe('canceled')
        ->and($series->occurrences()->where('status', 'settled')->count())->toBe(0);
});

it('imports unspecified payment status as pending and honors explicitly paid rows', function () {
    $user = User::factory()->create();
    $headers = ['description', 'amount', 'due_date', 'status'];
    $mapping = array_combine($headers, $headers);
    $count = app(TransactionImportService::class)->import($user, $headers, [
        ['Compra pendente', '80,00', '2026-12-05', ''],
        ['Compra paga', '90,00', '2026-12-05', 'pago'],
    ], $mapping);
    expect($count)->toBe(2)
        ->and($user->transactions()->where('description', 'Compra pendente')->firstOrFail()->status)->toBe('pending')
        ->and($user->transactions()->where('description', 'Compra paga')->firstOrFail()->status)->toBe('settled');
});

it('preserves rows and payment states when opening the app repeatedly', function () {
    $user = User::factory()->create();
    $series = $user->transactionSeries()->create([
        'type' => 'expense', 'amount' => '80.00', 'description' => 'Conta existente',
        'recurrence' => 'monthly', 'recurrence_day' => 20,
        'starts_on' => today()->startOfMonth(), 'is_active' => true,
    ]);
    foreach (['pending', 'settled', 'canceled'] as $offset => $status) {
        $month = today()->startOfMonth()->addMonthsNoOverflow($offset);
        $series->occurrences()->create([
            'user_id' => $user->id, 'type' => 'expense', 'amount' => '80.00', 'description' => 'Conta existente',
            'due_date' => $month->copy()->day(5), 'competence_month' => $month,
            'status' => $status, 'settled_at' => $status === 'settled' ? today() : null,
        ]);
    }
    $before = $series->occurrences()->orderBy('id')->get()->toArray();
    foreach (range(1, 3) as $opening) {
        $component = Livewire::actingAs($user)->test(HouseholdFinance::class);
        foreach (range(0, 2) as $offset) {
            $component->set('month', today()->addMonthsNoOverflow($offset)->format('Y-m'))
                ->set('search', 'Conta')->set('search', '');
        }
    }
    expect($series->occurrences()->orderBy('id')->get()->toArray())->toBe($before);
});

it('keeps edited service occurrences attached to their original monthly identity', function () {
    $user = User::factory()->create();
    $series = $user->transactionSeries()->create([
        'type' => 'expense', 'amount' => '80.00', 'description' => 'Conta original',
        'recurrence' => 'monthly', 'recurrence_day' => 20, 'starts_on' => '2026-01-01', 'is_active' => true,
    ]);
    $recurrence = app(RecurrenceService::class);
    $recurrence->materialize($series, Carbon::parse('2026-01-31'));
    $entry = $series->occurrences()->firstOrFail();
    app(TransactionService::class)->updateOccurrence($entry, [
        'description' => 'Conta ajustada', 'amount' => '85.00', 'due_date' => '2026-02-05', 'status' => 'pending',
    ]);
    $recurrence->materialize($series, Carbon::parse('2026-02-28'));
    expect($entry->fresh()->transaction_series_id)->toBe($series->id)
        ->and($series->occurrences()->count())->toBe(2)
        ->and($series->occurrences()->whereDate('competence_month', '2026-01-01')->count())->toBe(1)
        ->and($entry->fresh()->description)->toBe('Conta ajustada');
});
