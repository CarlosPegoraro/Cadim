<?php

use App\Livewire\HouseholdFinance;
use App\Models\User;
use Livewire\Livewire;

it('edits a legacy card without moving its existing purchases', function () {
    $user = User::factory()->create();
    $card = $user->accounts()->create(['name' => 'Antigo', 'type' => 'credit']);
    $item = $user->transactions()->create(['financial_account_id' => $card->id, 'description' => 'Compra antiga', 'type' => 'expense', 'amount' => '10.00', 'due_date' => '2026-12-10', 'competence_month' => '2026-12-01', 'status' => 'settled']);
    $before = $item->fresh()->getAttributes();
    Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'accounts'])
        ->call('editAccount', $card->id)->assertSee('Editar conta')
        ->set('accountName', 'Novo nome')->set('dueDay', '5')->set('closingDay', '25')->set('billingCycleEnabled', true)
        ->call('create')->assertHasNoErrors();
    expect($card->fresh()->name)->toBe('Novo nome')->and($card->fresh()->billing_cycle_enabled)->toBeTrue()
        ->and($item->fresh()->getAttributes())->toBe($before);
});

it('rejects editing another users account', function () {
    $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $owner = User::factory()->create();
    $card = $owner->accounts()->create(['name' => 'Privada', 'type' => 'checking']);
    Livewire::actingAs(User::factory()->create())->test(HouseholdFinance::class, ['section' => 'accounts'])
        ->call('editAccount', $card->id); 
});

it('opens card creation with closing and due date fields visible', function () {
    Livewire::actingAs(User::factory()->create())->test(HouseholdFinance::class, ['section' => 'accounts'])
        ->call('newForm')->assertSet('accountType', 'checking')->assertSet('showForm', true)
        ->assertSee('Dia de fechamento')->assertSee('Dia de vencimento');
});

it('uses the billing cycle on a normal account without changing its stored type', function () {
    $user = User::factory()->create();
    Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'accounts'])
        ->set('accountName', 'Conta unificada')->set('dueDay', '5')->set('closingDay', '25')
        ->call('create')->assertHasNoErrors();
    $account = $user->accounts()->firstOrFail();
    expect($account->type)->toBe('checking')->and($account->billing_cycle_enabled)->toBeTrue();
    Livewire::actingAs($user)->test(HouseholdFinance::class)
        ->set('accountId', (string) $account->id)->set('description', 'Compra')
        ->set('date', '2026-12-26')->set('amount', '20,00')->call('create')->assertHasNoErrors();
    expect($user->transactions()->firstOrFail()->due_date->toDateString())->toBe('2027-02-05');
});
