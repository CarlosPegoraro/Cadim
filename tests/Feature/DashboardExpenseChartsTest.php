<?php

use App\Livewire\HouseholdFinance;
use App\Models\User;
use Livewire\Livewire;

it('groups the entire month by category and payment source with exact monetary totals', function () {
    $user = User::factory()->create();
    $food = $user->categories()->create(['name' => 'Alimentação', 'type' => 'expense']);
    $health = $user->categories()->create(['name' => 'Saúde', 'type' => 'expense', 'is_archived' => true]);
    $account = $user->accounts()->create(['name' => 'Conta principal', 'type' => 'checking']);
    $card = $user->accounts()->create(['name' => 'Cartão da casa', 'type' => 'credit', 'is_archived' => true]);
    $legacyCard = $user->creditCards()->create(['name' => 'Cartão antigo', 'closing_day' => 5, 'due_day' => 15]);
    $base = ['type' => 'expense', 'description' => 'Compra', 'due_date' => '2026-12-10', 'competence_month' => '2026-12-01', 'status' => 'pending', 'amount' => '10.01'];
    foreach (range(1, 16) as $index) {
        $user->transactions()->create($base + ['category_id' => $food->id, 'financial_account_id' => $account->id]);
    }
    $user->transactions()->create(array_replace($base, ['amount' => '20.02', 'category_id' => $health->id, 'financial_account_id' => $card->id, 'status' => 'settled']));
    $user->transactions()->create(array_replace($base, ['amount' => '30.03', 'financial_account_id' => $account->id, 'credit_card_id' => $legacyCard->id]));
    $user->transactions()->create(array_replace($base, ['amount' => '0.01']));
    foreach ([['type' => 'income'], ['status' => 'canceled'], ['due_date' => '2027-01-10'], ['due_date' => '2026-11-10']] as $changes) {
        $user->transactions()->create(array_replace($base, ['amount' => '999.99'], $changes));
    }
    User::factory()->create()->transactions()->create($base);

    $component = Livewire::actingAs($user)->test(HouseholdFinance::class)
        ->set('month', '2026-12')->assertSee('Distribuição de gastos')->assertSee('Distribuição de receitas');
    $charts = $component->viewData('expenseCharts');
    expect(array_column($charts['accounts'], 'value', 'label'))->toBe([
        'Conta principal' => 16016, 'Cartão antigo' => 3003, 'Cartão da casa' => 2002, 'Sem conta ou cartão' => 1,
    ])->and(array_column($charts['categories'], 'value', 'label'))->toBe([
        'Alimentação' => 16016, 'Sem categoria' => 3004, 'Saúde' => 2002,
    ])->and(array_sum(array_column($charts['categories'], 'value')))->toBe($component->viewData('expense'));
    $component->call('nextPage')->assertViewHas('expenseCharts', $charts)
        ->set('search', 'inexistente')->set('paymentStatus', 'settled')->set('onlyDuplicates', true)
        ->assertViewHas('expenseCharts', $charts)
        ->call('moveMonth', 1)
        ->assertViewHas('expenseCharts', fn ($data) => array_sum(array_column($data['accounts'], 'value')) === 99999);
});

it('renders empty charts and updates them when expenses are created or canceled', function () {
    $user = User::factory()->create();
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class)
        ->assertViewHas('expenseCharts', ['accounts' => [], 'categories' => []])
        ->assertSee('Sem despesas neste mês');
    $component->call('newForm')->set('description', 'Compra sem vínculo')->set('amount', '25,50')
        ->call('create')->assertHasNoErrors()
        ->assertViewHas('expenseCharts', fn ($data) => $data['accounts'][0]['value'] === 2550 && $data['categories'][0]['label'] === 'Sem categoria')
        ->assertSee('R$ 25,50')
        ->call('delete', $user->transactions()->firstOrFail()->id)
        ->assertViewHas('expenseCharts', ['accounts' => [], 'categories' => []]);
});

it('keeps the charts exclusive to the home screen', function () {
    Livewire::actingAs(User::factory()->create())->test(HouseholdFinance::class, ['section' => 'transactions'])
        ->assertViewHas('expenseCharts', [])
        ->assertDontSee('Gastos por conta e cartão')->assertDontSee('Despesas por categoria');
});
