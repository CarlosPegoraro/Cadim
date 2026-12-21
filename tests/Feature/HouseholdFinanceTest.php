<?php

use App\Livewire\HouseholdFinance;
use App\Models\User;
use Livewire\Livewire;

it('creates a pending expense owned by the signed-in user', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'transactions'])
        ->set('description', 'Manutenção residencial')
        ->set('amount', '350,00')
        ->set('type', 'expense')
        ->set('date', '2026-11-20')
        ->call('create')
        ->assertHasNoErrors();

    expect($user->transactions()->first())
        ->description->toBe('Manutenção residencial')
        ->amount->toBe('350.00')
        ->status->toBe('pending');
});

it('confirms and reverses a payment with its effective date', function () {
    $user = User::factory()->create();
    $entry = $user->transactions()->create([
        'type' => 'expense', 'amount' => '100.00', 'description' => 'Internet',
        'due_date' => today(), 'competence_month' => today()->startOfMonth(), 'status' => 'pending',
    ]);

    Livewire::actingAs($user)->test(HouseholdFinance::class)->call('setPaymentStatus', $entry->id, true);
    expect($entry->fresh()->status)->toBe('settled')->and($entry->fresh()->settled_at->toDateString())->toBe(today()->toDateString());

    Livewire::actingAs($user)->test(HouseholdFinance::class)->call('setPaymentStatus', $entry->id, false);
    expect($entry->fresh()->status)->toBe('pending')->and($entry->fresh()->settled_at)->toBeNull();
});

it('splits installment cents deterministically and keeps records private', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    Livewire::actingAs($owner)->test(HouseholdFinance::class, ['section' => 'installments'])
        ->set('description', 'Compra da casa')->set('type', 'expense')->set('date', '2026-12-31')
        ->set('total', '100,00')->set('installments', '3')->call('create')->assertHasNoErrors();

    $rows = $owner->transactions()->orderBy('due_date')->get();
    expect($rows)->toHaveCount(3)
        ->and($rows->sum(fn ($row) => (int) round((float) $row->amount * 100)))->toBe(10000)
        ->and($rows->pluck('installment_number')->all())->toBe([1, 2, 3])
        ->and($other->transactions()->count())->toBe(0);
});

it('creates monthly occurrences with end of month clamping', function () {
    $user = User::factory()->create();
    Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'recurring'])
        ->set('description', 'Conta de água')->set('amount', '80,00')->set('type', 'expense')
        ->set('date', '2026-01-01')->set('day', '31')->call('create')->assertHasNoErrors();

    expect($user->transactions()->orderBy('due_date')->get()->map(fn ($row) => $row->due_date->toDateString())->all())->toContain('2026-02-28');
});

it('shows recurring validation failures and saves after correcting the fields', function (string $field, string $invalid, string $valid) {
    $user = User::factory()->create();
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'recurring'])
        ->call('newForm')->set('description', 'Energia')->set('amount', '80,00')
        ->set('date', '2026-12-01')->set($field, $invalid)
        ->call('create')->assertHasErrors($field)->assertSet('showForm', true)
        ->assertSee('Não foi possível salvar. Confira os campos abaixo:');

    expect($user->transactionSeries()->count())->toBe(0);
    $component->set($field, $valid)->call('create')->assertHasNoErrors()
        ->assertSet('showForm', false)->assertSee('Salvo com sucesso.');
    expect($user->transactionSeries()->count())->toBe(1);
})->with([
    ['day', '32', '15'],
    ['endDate', '2026-11-30', '2027-12-01'],
    ['notes', str_repeat('a', 1001), 'Conta de energia'],
]);

it('updates future recurring amounts without changing paid history and stops projections when disabled', function () {
    $user = User::factory()->create();
    $today = today();
    $day = $today->day;
    Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'recurring'])
        ->set('description', 'Energia')->set('amount', '500,00')->set('type', 'expense')
        ->set('date', $today->copy()->startOfMonth()->toDateString())->set('day', (string) $day)->call('create')->assertHasNoErrors();
    $series = $user->transactionSeries()->firstOrFail();
    $current = $user->transactions()->whereDate('due_date', $today)->firstOrFail();
    Livewire::actingAs($user)->test(HouseholdFinance::class)->call('setPaymentStatus', $current->id, true);

    Livewire::actingAs($user)->test(HouseholdFinance::class)
        ->call('editFutureSeries', $series->id)->set('amount', '463,80')->call('saveFutureSeries')->assertHasNoErrors();
    expect($current->fresh()->amount)->toBe('500.00')
        ->and($series->fresh()->occurrences()->where('status', 'pending')->whereDate('due_date', '>', $today)->first()->amount)->toBe('463.80');

    Livewire::actingAs($user)->test(HouseholdFinance::class)->call('endSeries', $series->id);
    expect($series->fresh()->is_active)->toBeFalse()
        ->and($series->fresh()->occurrences()->where('status', 'canceled')->count())->toBeGreaterThan(0)
        ->and($current->fresh()->status)->toBe('settled');
});

it('totals credit card items as an invoice without creating another expense', function () {
    $user = User::factory()->create();
    $card = $user->accounts()->create(['name' => 'C6 Bank', 'type' => 'credit']);
    $user->transactions()->create(['financial_account_id' => $card->id, 'type' => 'expense', 'amount' => '120.50', 'description' => 'Parcela', 'due_date' => today(), 'competence_month' => today()->startOfMonth(), 'status' => 'pending']);
    $user->transactions()->create(['financial_account_id' => $card->id, 'type' => 'expense', 'amount' => '30.25', 'description' => 'Mercado', 'due_date' => today(), 'competence_month' => today()->startOfMonth(), 'status' => 'pending']);

    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => 'accounts']);
    expect($component->viewData('creditInvoices')[$card->id])->toBe(15075)
        ->and($user->transactions()->count())->toBe(2);
});

it('paginates monthly entries and resets the page when searching or changing months', function () {
    $user = User::factory()->create();
    foreach (range(1, 16) as $number) {
        $user->transactions()->create([
            'type' => 'expense', 'amount' => '10.00', 'description' => "Compra $number",
            'due_date' => today(), 'competence_month' => today()->startOfMonth(), 'status' => 'pending',
        ]);
    }

    $component = Livewire::actingAs($user)->test(HouseholdFinance::class);
    expect($component->viewData('items')->total())->toBe(16)
        ->and($component->viewData('items')->count())->toBe(15)
        ->and($component->viewData('expense'))->toBe(16000);
    $component->call('nextPage');
    expect($component->viewData('items')->count())->toBe(1);
    $component->set('search', 'Compra 16');
    expect($component->viewData('items')->currentPage())->toBe(1)
        ->and($component->viewData('items')->total())->toBe(1)
        ->and($component->viewData('expense'))->toBe(16000);
    $component->set('search', '')->call('nextPage')->call('moveMonth', 1);
    expect($component->viewData('items')->currentPage())->toBe(1);
    $component->call('moveMonth', -1)->call('nextPage')->set('month', today()->addMonthNoOverflow()->format('Y-m'));
    expect($component->viewData('items')->currentPage())->toBe(1);
});

it('searches monthly titles and monetary formats while respecting ownership and month', function () {
    $user = User::factory()->create();
    $attributes = [
        'type' => 'expense', 'amount' => '1234.56', 'description' => 'Compra especial',
        'due_date' => today(), 'competence_month' => today()->startOfMonth(), 'status' => 'pending',
    ];
    $entry = $user->transactions()->create($attributes);
    User::factory()->create()->transactions()->create($attributes);
    $user->transactions()->create(array_replace($attributes, ['due_date' => today()->addMonthNoOverflow()]));
    $user->transactions()->create(array_replace($attributes, ['status' => 'canceled']));
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class);
    foreach (['ESPECIAL', '1234.56', '1234,56', '1.234,56', 'R$ 1.234,56'] as $search) {
        $component->set('search', $search);
        expect($component->viewData('items')->pluck('id')->all())->toBe([$entry->id]);
    }
    $component->set('search', 'inexistente')->assertSee('Nenhum lançamento encontrado');
});

it('filters entries and exits together with payment and search and resets pagination', function (string $section) {
    $user = User::factory()->create();
    $base = ['type' => 'expense', 'amount' => '10.00', 'description' => 'Compra',
        'due_date' => today(), 'competence_month' => today()->startOfMonth(), 'status' => 'pending'];
    foreach (range(1, 16) as $number) {
        $user->transactions()->create($base);
    }
    $pending = $user->transactions()->create(array_replace($base, ['type' => 'income', 'description' => 'Reembolso pendente']));
    $received = $user->transactions()->create(array_replace($base, ['type' => 'income', 'description' => 'Reembolso recebido', 'status' => 'settled']));
    $user->transactions()->create(array_replace($base, ['type' => 'income', 'status' => 'canceled']));
    $user->transactions()->create(array_replace($base, ['type' => 'income', 'due_date' => today()->addMonthNoOverflow()]));
    User::factory()->create()->transactions()->create(array_replace($base, ['type' => 'income']));

    $component = Livewire::actingAs($user)->test(HouseholdFinance::class, ['section' => $section])
        ->call('nextPage')->set('transactionType', 'income');
    expect($component->viewData('items')->currentPage())->toBe(1)
        ->and($component->viewData('items')->pluck('id')->sort()->values()->all())->toBe([$pending->id, $received->id])
        ->and($component->viewData('expense'))->toBe(16000)
        ->and($component->viewData('income'))->toBe(2000);
    $component->set('paymentStatus', 'settled');
    expect($component->viewData('items')->pluck('id')->all())->toBe([$received->id]);
    $component->set('search', 'pendente')->assertSee('Nenhum lançamento encontrado')
        ->set('paymentStatus', 'pending');
    expect($component->viewData('items')->pluck('id')->all())->toBe([$pending->id]);
    $component->set('search', '')->set('transactionType', 'expense');
    expect($component->viewData('items')->total())->toBe(16)
        ->and($component->viewData('items')->every(fn ($item) => $item->type === 'expense'))->toBeTrue();
    $component->set('paymentStatus', '')->set('transactionType', '');
    expect($component->viewData('items')->total())->toBe(18);
})->with(['home', 'transactions']);

it('orders ordinary entries before installments and recurring entries by registration date', function () {
    $user = User::factory()->create();
    $ids = [];
    foreach (['monthly', 'installment', 'one_time'] as $recurrence) {
        foreach ([1, 2] as $age) {
            $registeredAt = now()->subDays($age);
            $series = $user->transactionSeries()->create([
                'type' => 'expense', 'amount' => '10.00', 'description' => "$recurrence $age",
                'recurrence' => $recurrence, 'starts_on' => today()->startOfMonth(),
                'is_active' => false, 'created_at' => $registeredAt,
            ]);
            $series->forceFill(['created_at' => $registeredAt])->save();
            $entry = $user->transactions()->create([
                'transaction_series_id' => $series->id, 'type' => 'expense', 'amount' => '10.00',
                'description' => "$recurrence $age", 'due_date' => today()->startOfMonth()->addDays(3 - $age),
                'competence_month' => today()->startOfMonth(), 'status' => 'pending',
            ]);
            $ids[$recurrence][] = $entry->id;
        }
    }
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class);
    expect($component->viewData('items')->pluck('id')->all())
        ->toBe([...$ids['one_time'], ...$ids['installment'], ...$ids['monthly']]);
});

it('combines payment and search filters, resets pagination and updates results after payment', function () {
    $user = User::factory()->create();
    foreach (range(1, 17) as $number) {
        $user->transactions()->create([
            'type' => 'expense', 'amount' => '10.00', 'description' => "Compra $number",
            'due_date' => today(), 'competence_month' => today()->startOfMonth(),
            'status' => $number === 17 ? 'settled' : 'pending',
        ]);
    }
    $paid = $user->transactions()->where('status', 'settled')->firstOrFail();
    $component = Livewire::actingAs($user)->test(HouseholdFinance::class)->call('nextPage')
        ->set('paymentStatus', 'settled');
    expect($component->viewData('items')->currentPage())->toBe(1)
        ->and($component->viewData('items')->pluck('id')->all())->toBe([$paid->id])
        ->and($component->viewData('expense'))->toBe(17000);
    $component->set('paymentStatus', 'pending')->set('search', 'Compra 17')
        ->assertSee('Nenhum lançamento encontrado');
    expect($component->viewData('items')->total())->toBe(0);
    $component->set('search', 'Compra 1');
    expect($component->viewData('items')->total())->toBe(8);
    $component->set('paymentStatus', 'settled')->set('search', '')
        ->call('setPaymentStatus', $paid->id, false);
    expect($component->viewData('items')->total())->toBe(0);
    $component->set('paymentStatus', 'pending');
    expect($component->viewData('items')->total())->toBe(17);
    $component->set('paymentStatus', '');
    expect($component->viewData('items')->total())->toBe(17);
});
