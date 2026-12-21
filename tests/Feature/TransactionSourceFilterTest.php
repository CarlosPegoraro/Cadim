<?php

use App\Livewire\HouseholdFinance;
use App\Models\User;
use Livewire\Livewire;

it('filters by owned accounts and cards alongside existing filters and resets pagination', function (string $section) {
    $user = User::factory()->create();
    $account = $user->accounts()->create(['name' => 'Conta principal', 'type' => 'checking']);
    $cardAccount = $user->accounts()->create(['name' => 'Cartão arquivado', 'type' => 'credit', 'is_archived' => true]);
    $card = $user->creditCards()->create(['name' => 'Cartão antigo', 'closing_day' => 5, 'due_day' => 15]);
    $other = User::factory()->create();
    $private = $other->accounts()->create(['name' => 'Conta privada', 'type' => 'checking']);
    $base = ['type' => 'expense', 'description' => 'Compra', 'amount' => '10.00',
        'due_date' => today(), 'competence_month' => today()->startOfMonth(), 'status' => 'pending'];
    foreach (range(1, 16) as $number) {
        $user->transactions()->create($base + ['financial_account_id' => $account->id]);
    }
    $archived = $user->transactions()->create($base + ['financial_account_id' => $cardAccount->id]);
    $legacy = $user->transactions()->create($base + ['financial_account_id' => $account->id, 'credit_card_id' => $card->id]);
    $none = $user->transactions()->create($base);
    $user->transactions()->create(array_replace($base, ['financial_account_id' => $cardAccount->id, 'status' => 'canceled']));
    $user->transactions()->create(array_replace($base, ['financial_account_id' => $cardAccount->id, 'due_date' => today()->addMonthNoOverflow()]));
    $other->transactions()->create($base + ['financial_account_id' => $private->id]);

    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => $section])
        ->assertViewHas('filterSources', fn ($sources) => $sources->count() === 3 && ! $sources->contains('label', 'Conta privada'))
        ->call('nextPage')->set('transactionSource', 'account-'.$cardAccount->id);
    expect($component->viewData('items')->currentPage())->toBe(1)
        ->and($component->viewData('items')->pluck('id')->all())->toBe([$archived->id])
        ->and($component->viewData('expense'))->toBe(19000);
    $component->set('transactionType', 'expense')->set('transactionCategory', 'none')
        ->set('transactionRecurrence', 'one_time')->set('paymentStatus', 'pending')
        ->set('search', 'Compra')->set('sortBy', 'amount')->set('sortDirection', 'desc');
    expect($component->viewData('items')->pluck('id')->all())->toBe([$archived->id]);
    $component->set('transactionSource', 'card-'.$card->id);
    expect($component->viewData('items')->pluck('id')->all())->toBe([$legacy->id]);
    $component->set('transactionSource', 'none');
    expect($component->viewData('items')->pluck('id')->all())->toBe([$none->id]);
    $component->set('transactionSource', 'account-'.$private->id)->assertSee('Nenhum lançamento encontrado')
        ->set('transactionSource', 'account-'.$account->id);
    expect($component->viewData('items')->total())->toBe(16);
    $component->set('transactionSource', '');
    expect($component->viewData('items')->total())->toBe(19);
})->with(['home', 'transactions']);
