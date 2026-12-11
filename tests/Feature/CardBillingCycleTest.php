<?php

use App\Livewire\HouseholdFinance;
use App\Models\FinancialAccount;
use App\Models\User;
use App\Services\CardBillingCycle;
use Carbon\Carbon;
use Livewire\Livewire;

it('assigns purchases through closing day to the current cycle', function ($purchase, $expected) {
    $account = new FinancialAccount(['type' => 'credit', 'billing_cycle_enabled' => true, 'closing_day' => 25, 'due_day' => 5]);
    expect(app(CardBillingCycle::class)->dueDate($account, Carbon::parse($purchase))->toDateString())->toBe($expected);
})->with([
    ['2026-12-24', '2027-01-05'],
    ['2026-12-25', '2027-01-05'],
    ['2026-12-26', '2027-02-05'],
]);

it('clamps short months and keeps legacy cards unchanged', function () {
    $account = new FinancialAccount(['type' => 'credit', 'closing_day' => 31, 'due_day' => 31]);
    $service = app(CardBillingCycle::class);
    expect($service->dueDate($account, Carbon::parse('2027-02-20'))->toDateString())->toBe('2027-02-20');
    $account->billing_cycle_enabled = true;
    expect($service->dueDate($account, Carbon::parse('2027-02-20'))->toDateString())->toBe('2027-03-31');
});

it('creates installments on invoice dates without changing existing accounts', function () {
    $user = User::factory()->create();
    $legacy = $user->accounts()->create(['name' => 'Antigo', 'type' => 'credit', 'closing_day' => 25, 'due_day' => 5]);
    Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'accounts'])
        ->set('accountName', 'Novo')->set('accountType', 'credit')->set('closingDay', '25')->set('dueDay', '5')
        ->call('create')->assertHasNoErrors();
    $card = $user->accounts()->where('name', 'Novo')->firstOrFail();
    expect($card->billing_cycle_enabled)->toBeTrue()->and($legacy->fresh()->billing_cycle_enabled)->toBeFalse();
    Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'installments'])
        ->set('description', 'Compra')->set('accountId', (string) $card->id)->set('date', '2026-12-26')
        ->set('total', '100,01')->set('installments', '2')->call('create')->assertHasNoErrors();
    $items = $user->transactions()->orderBy('due_date')->get();
    expect($items->pluck('due_date')->map->toDateString()->all())->toBe(['2027-02-05', '2027-03-05'])
        ->and($items->pluck('amount')->all())->toBe(['50.01', '50.00'])
        ->and($items->first()->purchase_date->toDateString())->toBe('2026-12-26');
});

it('keeps recurring invoice generation idempotent', function () {
    $user = User::factory()->create();
    $card = $user->accounts()->create(['name' => 'Cartão', 'type' => 'credit', 'billing_cycle_enabled' => true, 'closing_day' => 25, 'due_day' => 5]);
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'recurring'])
        ->set('description', 'Assinatura')->set('accountId', (string) $card->id)
        ->set('date', now()->startOfMonth()->toDateString())->set('day', '26')
        ->set('amount', '25,00')->call('create')->assertHasNoErrors();
    $series = $user->transactionSeries()->firstOrFail();
    $service = app(\App\Services\RecurrenceService::class);
    $service->materializeMonth($series, now()->startOfMonth());
    $count = $series->occurrences()->count();
    $service->materializeMonth($series, now()->startOfMonth());
    expect($series->occurrences()->count())->toBe($count);
    $first = $series->occurrences()->orderBy('due_date')->firstOrFail();
    expect($first->due_date->toDateString())->toBe(now()->startOfMonth()->addMonths(2)->day(5)->toDateString());
});
