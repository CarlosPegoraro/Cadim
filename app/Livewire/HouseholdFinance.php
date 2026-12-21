<?php

namespace App\Livewire;

use App\Models\TransactionOccurrence;
use App\Services\CardBillingCycle;
use App\Services\RecurrenceService;
use App\Services\TransactionReviewService;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

class HouseholdFinance extends Component
{
    use WithPagination;

    public string $search = '';

    public string $paymentStatus = '';

    public string $transactionType = '';

    public string $transactionCategory = '';

    public string $transactionRecurrence = '';

    public string $transactionSource = '';

    public string $sortBy = '';

    public string $sortDirection = 'asc';

    public bool $onlyDuplicates = false;

    public string $section = 'home';

    public string $month = '';

    public bool $showForm = false;

    public string $description = '';

    public string $amount = '';

    public string $type = 'expense';

    public string $date = '';

    public string $accountId = '';

    public string $categoryId = '';

    public string $notes = '';

    public string $day = '5';

    public string $endDate = '';

    public string $installments = '2';

    public string $total = '';

    public string $accountName = '';

    public string $accountType = 'checking';

    public string $institution = '';

    public string $dueDay = '';

    public string $closingDay = '';

    public ?int $editingAccountId = null;

    public bool $billingCycleEnabled = false;

    public ?int $editingId = null;

    public ?int $editingSeriesId = null;

    public function mount(string $section = 'home'): void
    {
        $this->section = $section;
        $this->month = now()->format('Y-m');
        $this->date = now()->toDateString();
    }

    public function moveMonth(int $offset): void
    {
        $this->month = Carbon::createFromFormat('Y-m', $this->month)->startOfMonth()->addMonthsNoOverflow($offset)->format('Y-m');
        $this->resetPage();
    }

    public function updatedMonth(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPaymentStatus(): void
    {
        $this->resetPage();
    }

    public function updatedTransactionType(): void
    {
        $this->transactionCategory = '';
        $this->resetPage();
    }

    public function updatedTransactionCategory(): void
    {
        $this->resetPage();
    }

    public function updatedSortBy(): void
    {
        $this->resetPage();
    }

    public function updatedTransactionRecurrence(): void
    {
        $this->resetPage();
    }

    public function updatedTransactionSource(): void
    {
        $this->resetPage();
    }

    public function updatedSortDirection(): void
    {
        $this->resetPage();
    }

    public function updatedOnlyDuplicates(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->categoryId = '';
        $this->resetValidation('categoryId');
    }

    public function newForm(): void
    {
        $this->resetValidation();
        $this->reset('accountType', 'editingAccountId', 'billingCycleEnabled', 'accountName', 'institution', 'dueDay', 'closingDay', 'editingId', 'editingSeriesId', 'description', 'amount', 'accountId', 'categoryId', 'notes', 'total', 'endDate');
        $this->type = 'expense';
        $this->date = now()->toDateString();
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->reset('editingId', 'editingSeriesId', 'editingAccountId');
        $this->resetValidation();
    }

    public function editAccount(int $id): void
    {
        $account = auth()->user()->accounts()->findOrFail($id);
        $this->resetValidation();
        $this->reset('editingId', 'editingSeriesId');
        $this->editingAccountId = $account->id;
        $this->accountName = $account->name;
        $this->accountType = $account->type;
        $this->institution = $account->institution ?? '';
        $this->dueDay = (string) ($account->due_day ?? '');
        $this->closingDay = (string) ($account->closing_day ?? '');
        $this->billingCycleEnabled = (bool) $account->billing_cycle_enabled;
        $this->showForm = true;
    }

    public function create(): void
    {
        if ($this->section === 'accounts') {
            $account = $this->editingAccountId ? auth()->user()->accounts()->findOrFail($this->editingAccountId) : null;
            $enabled = $account ? $this->billingCycleEnabled : ($this->billingCycleEnabled || $this->dueDay !== '' || $this->closingDay !== '' || $this->accountType === 'credit');
            $this->validate(['accountName' => ['required', 'string', 'max:80'], 'accountType' => ['required', 'in:checking,credit,cash,investments,savings'], 'institution' => ['nullable', 'string', 'max:80'], 'dueDay' => [$enabled ? 'required' : 'nullable', 'integer', 'between:1,31'], 'closingDay' => [$enabled ? 'required' : 'nullable', 'integer', 'between:1,31']]);
            if ($account && $this->accountType !== $account->type && ($account->transactions()->exists() || $account->outgoingTransfers()->exists() || $account->incomingTransfers()->exists() || auth()->user()->transactionSeries()->where('financial_account_id', $account->id)->exists())) {
                $this->addError('accountType', 'Esta conta possui histórico. Mantenha o tipo e crie outra conta se necessário.');

                return;
            }
            $attributes = ['name' => $this->accountName, 'type' => $this->accountType, 'institution' => $this->institution ?: null, 'due_day' => $this->dueDay ?: null, 'closing_day' => $this->closingDay ?: null, 'billing_cycle_enabled' => $enabled];
            if ($account) {
                $account->update($attributes);
            } else {
                auth()->user()->accounts()->create($attributes);
            }
            $this->reset('accountName', 'institution', 'dueDay', 'closingDay', 'editingAccountId', 'billingCycleEnabled');
            $this->showForm = false;
            session()->flash('message', $account ? 'Conta atualizada. Lançamentos existentes foram preservados.' : 'Conta adicionada.');

            return;
        }
        $rules = [
            'description' => ['required', 'string', 'max:120'], 'type' => ['required', 'in:income,expense'],
            'date' => ['required', 'date'],
            'accountId' => ['nullable', 'integer'], 'categoryId' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
        if ($this->section === 'recurring') {
            $rules['amount'] = ['required', 'regex:/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:[,.]\d{1,2})?$/', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->moneyToCents((string) $value) <= 0) {
                    $fail('O valor deve ser maior que zero.');
                }
            }];
            $rules['day'] = ['required', 'integer', 'between:1,31'];
            $rules['date'] = ['required', 'date'];
            $rules['endDate'] = ['nullable', 'date', 'after_or_equal:date'];
        }
        if ($this->section === 'installments') {
            $rules['amount'] = ['nullable'];
            $rules['total'] = ['required', 'regex:/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:[,.]\d{1,2})?$/', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->moneyToCents((string) $value) <= 0) {
                    $fail('O valor deve ser maior que zero.');
                }
            }];
            $rules['installments'] = ['required', 'integer', 'between:2,120'];
        }
        if (! in_array($this->section, ['recurring', 'installments'], true)) {
            $rules['amount'] = ['required', 'regex:/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:[,.]\d{1,2})?$/', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->moneyToCents((string) $value) <= 0) {
                    $fail('O valor deve ser maior que zero.');
                }
            }];
        }
        $this->validate($rules, [
            'endDate.after_or_equal' => 'A data de término deve ser igual ou posterior à data de início.',
        ], [
            'description' => 'descrição', 'amount' => 'valor', 'date' => 'data', 'day' => 'dia do mês',
            'total' => 'valor total', 'installments' => 'quantidade de parcelas',
            'endDate' => 'data de término',
        ]);
        $user = auth()->user();
        if ($this->accountId !== '' && ! $user->accounts()->whereKey($this->accountId)->exists()) {
            $this->addError('accountId', 'Selecione uma conta válida.');

            return;
        }
        if ($this->categoryId !== '' && ! $user->categories()->whereKey($this->categoryId)->where('type', $this->type)->where('is_archived', false)->exists()) {
            $this->addError('categoryId', 'Selecione uma categoria válida.');

            return;
        }

        DB::transaction(function () use ($user): void {
            $recurrence = match ($this->section) {
                'recurring' => 'monthly', 'installments' => 'installment', default => 'one_time'
            };
            $account = $user->accounts()->find($this->accountId);
            $usesCycle = $this->type === 'expense' && $account?->billing_cycle_enabled;
            $base = [
                'type' => $this->type, 'amount' => $this->moneyToDecimal($this->amount), 'description' => $this->description,
                'category_id' => $this->categoryId ?: null, 'financial_account_id' => $this->accountId ?: null,
                'recurrence' => $recurrence, 'starts_on' => $this->date, 'purchase_date' => $usesCycle ? $this->date : null,
                'recurrence_day' => $recurrence === 'monthly' ? (int) $this->day : null,
                'ends_on' => $this->endDate ?: null, 'installments' => null, 'is_active' => true,
            ];
            if ($recurrence === 'installment') {
                $count = (int) $this->installments;
                $totalCents = $this->moneyToCents($this->total);
                $base['amount'] = $this->centsToDecimal(intdiv($totalCents, $count));
                $base['installments'] = $count;
            }
            $series = $user->transactionSeries()->create($base);
            $limit = $recurrence === 'installment'
                ? Carbon::parse($this->date)->addMonthsNoOverflow((int) $this->installments - 1)
                : ($recurrence === 'monthly' ? min(Carbon::parse($this->endDate ?: now()->addMonths(12)), now()->addMonths(12)) : Carbon::parse($this->date));
            $start = Carbon::parse($this->date);
            $initialDay = (int) $start->day;
            $remainder = $recurrence === 'installment' ? $this->moneyToCents($this->total) % (int) $this->installments : 0;
            for ($i = 0, $cursor = $start->copy()->startOfMonth(); $cursor->lte($limit); $cursor->addMonthNoOverflow(), $i++) {
                if ($recurrence === 'one_time' && $i > 0) {
                    break;
                }
                if ($recurrence === 'installment' && $i >= (int) $this->installments) {
                    break;
                }
                $date = $cursor->copy()->day(min($initialDay, $cursor->daysInMonth));
                if ($recurrence === 'monthly') {
                    $date->day(min((int) $this->day, $cursor->daysInMonth));
                }
                if ($date->lt($start) || $date->gt($limit)) {
                    continue;
                }
                $cents = $this->decimalToCents($base['amount']) + ($i < $remainder ? 1 : 0);
                $purchaseDate = $date->copy();
                if ($usesCycle) {
                    $date = app(CardBillingCycle::class)->dueDate($account, $purchaseDate);
                }
                TransactionOccurrence::firstOrCreate(
                    ['transaction_series_id' => $series->id, 'due_date' => $date->toDateString()],
                    ['user_id' => $user->id, 'category_id' => $base['category_id'], 'financial_account_id' => $base['financial_account_id'], 'type' => $this->type,
                        'amount' => $this->centsToDecimal($cents), 'description' => $this->description, 'notes' => $this->notes ?: null,
                        'purchase_date' => $usesCycle ? $purchaseDate : null, 'due_date' => $date, 'competence_month' => $date->copy()->startOfMonth(), 'status' => 'pending', 'installment_number' => $recurrence === 'installment' ? $i + 1 : null]
                );
            }
        });
        $this->reset('description', 'amount', 'notes', 'accountId', 'categoryId', 'endDate', 'total');
        $this->date = now()->toDateString();
        $this->showForm = false;
        session()->flash('message', 'Salvo com sucesso.');
    }

    public function editOccurrence(int $id): void
    {
        $item = auth()->user()->transactions()->findOrFail($id);
        $this->editingId = $item->id;
        $this->description = $item->description;
        $this->amount = $item->amount;
        $this->type = $item->type;
        $this->date = $item->due_date->toDateString();
        $this->accountId = (string) ($item->financial_account_id ?? '');
        $this->categoryId = (string) ($item->category_id ?? '');
        $this->notes = $item->notes ?? '';
        $this->showForm = true;
    }

    public function saveEdit(): void
    {
        $this->validate([
            'description' => ['required', 'string', 'max:120'], 'type' => ['required', 'in:income,expense'],
            'amount' => ['required', 'regex:/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:[,.]\d{1,2})?$/', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->moneyToCents((string) $value) <= 0) {
                    $fail('O valor deve ser maior que zero.');
                }
            }],
            'date' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $user = auth()->user();
        if ($this->accountId !== '' && ! $user->accounts()->whereKey($this->accountId)->exists()) {
            $this->addError('accountId', 'Selecione uma conta válida.');

            return;
        }
        if ($this->categoryId !== '' && ! $user->categories()->whereKey($this->categoryId)->where('type', $this->type)->where('is_archived', false)->exists()) {
            $this->addError('categoryId', 'Selecione uma categoria válida.');

            return;
        }
        $item = $user->transactions()->with('series')->findOrFail($this->editingId);
        $item->update([
            'description' => $this->description, 'amount' => $this->moneyToDecimal($this->amount), 'type' => $this->type,
            'due_date' => $this->date,
            'competence_month' => $item->series?->recurrence === 'monthly' ? $item->competence_month : Carbon::parse($this->date)->startOfMonth(),
            'financial_account_id' => $this->accountId ?: null, 'category_id' => $this->categoryId ?: null, 'notes' => $this->notes ?: null,
        ]);
        $this->editingId = null;
        $this->showForm = false;
        session()->flash('message', 'Lançamento atualizado.');
    }

    public function editFutureSeries(int $id): void
    {
        $series = auth()->user()->transactionSeries()->findOrFail($id);
        $this->resetValidation();
        $this->editingSeriesId = $series->id;
        $this->description = $series->description;
        $this->amount = $series->amount;
        $this->type = $series->type;
        $this->categoryId = (string) ($series->category_id ?? '');
        $this->day = (string) ($series->recurrence_day ?: $series->starts_on->day);
        $this->showForm = true;
    }

    public function saveFutureSeries(): void
    {
        $this->validate([
            'description' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:income,expense'],
            'amount' => ['required', 'regex:/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:[,.]\d{1,2})?$/', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->moneyToCents((string) $value) <= 0) {
                    $fail('O valor deve ser maior que zero.');
                }
            }],
            'day' => ['required', 'integer', 'between:1,31'],
            'categoryId' => ['nullable', 'integer'],
        ]);
        $user = auth()->user();
        if ($this->categoryId !== '' && ! $user->categories()->whereKey($this->categoryId)->where('type', $this->type)->where('is_archived', false)->exists()) {
            $this->addError('categoryId', 'Selecione uma categoria válida.');

            return;
        }
        $series = $user->transactionSeries()->findOrFail($this->editingSeriesId);
        DB::transaction(function () use ($series): void {
            $series = $series->newQuery()->lockForUpdate()->findOrFail($series->id);
            $amount = $this->moneyToDecimal($this->amount);
            $series->update(['description' => $this->description, 'amount' => $amount, 'type' => $this->type, 'category_id' => $this->categoryId ?: null] + ($series->recurrence === 'monthly' ? ['recurrence_day' => $this->day] : []));
            $future = $series->occurrences()->where('status', 'pending')->whereDate('due_date', '>=', today())->get();
            foreach ($future as $occurrence) {
                $changes = ['description' => $this->description, 'amount' => $amount, 'type' => $this->type, 'category_id' => $this->categoryId ?: null];
                if ($series->recurrence === 'monthly') {
                    $dueDate = ($series->credit_card_id ? $occurrence->due_date : $occurrence->competence_month)->copy()->startOfMonth();
                    $dueDate->day(min((int) $this->day, $dueDate->daysInMonth));
                    $changes['due_date'] = $dueDate;
                }
                $occurrence->update($changes);
            }
        });
        $this->editingSeriesId = null;
        $this->showForm = false;
        session()->flash('message', 'Dados atualizados para as próximas competências.');
    }

    public function endSeries(int $id): void
    {
        $series = auth()->user()->transactionSeries()->findOrFail($id);
        $series->update(['is_active' => false]);
        $series->occurrences()->where('status', 'pending')->whereDate('due_date', '>', today())->update(['status' => 'canceled']);
        session()->flash('message', $series->recurrence === 'monthly' ? 'Recorrência desativada; histórico preservado.' : 'Parcelamento encerrado. Parcelas já pagas foram preservadas.');
    }

    public function setPaymentStatus(int $id, bool $paid): void
    {
        $item = auth()->user()->transactions()->findOrFail($id);
        $item->newQuery()->whereKey($item->id)
            ->where('status', $paid ? 'pending' : 'settled')
            ->update(['status' => $paid ? 'settled' : 'pending', 'settled_at' => $paid ? now()->toDateString() : null]);
        session()->flash('message', $paid ? 'Pagamento confirmado.' : 'Pagamento desfeito.');
    }

    public function delete(int $id): void
    {
        $item = auth()->user()->transactions()->with('series')->findOrFail($id);
        // Keep a canceled occurrence so the generator cannot recreate a deleted bill.
        $item->update(['status' => 'canceled', 'settled_at' => null]);
        session()->flash('message', 'Lançamento excluído.');
    }

    public function render(RecurrenceService $recurrence, TransactionReviewService $review)
    {
        $user = auth()->user();
        $start = Carbon::createFromFormat('Y-m', $this->month)->startOfMonth();
        foreach ($user->transactionSeries()->where('recurrence', 'monthly')->where('is_active', true)->get() as $recurring) {
            $recurrence->materializeMonth($recurring, $start);
        }
        $items = $user->transactions()->with(['account', 'creditCard', 'category', 'series'])->where('status', '!=', 'canceled')->whereBetween('due_date', [$start, $start->copy()->endOfMonth()])->get();
        $reviewIssues = $review->issues($items);
        $search = trim($this->search);
        $filteredItems = $items->filter(function ($item) use ($search, $reviewIssues): bool {
            $source = $item->credit_card_id !== null ? 'card-'.$item->credit_card_id
                : ($item->financial_account_id !== null ? 'account-'.$item->financial_account_id : 'none');
            if ($this->transactionSource !== '' && $source !== $this->transactionSource) {
                return false;
            }
            if (in_array($this->transactionRecurrence, ['installment', 'monthly', 'one_time'], true)
                && ($item->series?->recurrence ?? 'one_time') !== $this->transactionRecurrence) {
                return false;
            }
            if (in_array($this->transactionType, ['income', 'expense'], true) && $item->type !== $this->transactionType) {
                return false;
            }
            if ($this->transactionCategory === 'none' && $item->category_id !== null) {
                return false;
            }
            if ($this->transactionCategory !== '' && $this->transactionCategory !== 'none' && (string) $item->category_id !== $this->transactionCategory) {
                return false;
            }
            if ($this->onlyDuplicates && ! $reviewIssues->has($item->id)) {
                return false;
            }
            if (in_array($this->paymentStatus, ['pending', 'settled'], true) && $item->status !== $this->paymentStatus) {
                return false;
            }
            if ($search === '' || mb_stripos($item->description, $search) !== false) {
                return true;
            }

            $amountSearch = trim(str_ireplace('R$', '', $search));
            if ($amountSearch === '') {
                return false;
            }

            return str_contains($item->amount, $amountSearch)
                || str_contains(number_format((float) $item->amount, 2, ',', '.'), $amountSearch)
                || str_contains(number_format((float) $item->amount, 2, ',', ''), $amountSearch);
        })->sort(function ($a, $b) use ($reviewIssues): int {
            if (in_array($this->sortBy, ['description', 'due_date', 'purchase_date', 'amount'], true)) {
                if ($this->sortBy === 'purchase_date' && ($a->purchase_date === null || $b->purchase_date === null)) {
                    return (($a->purchase_date === null) <=> ($b->purchase_date === null)) ?: ($a->id <=> $b->id);
                }
                $comparison = match ($this->sortBy) {
                    'description' => strnatcmp(Str::ascii(mb_strtolower($a->description)), Str::ascii(mb_strtolower($b->description))),
                    'amount' => $this->decimalToCents($a->amount) <=> $this->decimalToCents($b->amount),
                    default => $a->{$this->sortBy} <=> $b->{$this->sortBy},
                };

                return ($this->sortDirection === 'desc' ? -$comparison : $comparison) ?: ($a->id <=> $b->id);
            }
            if ($this->onlyDuplicates) {
                return strcmp($reviewIssues->get($a->id)['sortKey'], $reviewIssues->get($b->id)['sortKey']) ?: ($a->id <=> $b->id);
            }
            $priority = fn ($item): int => match ($item->series?->recurrence) {
                'monthly' => 2, 'installment' => 1, default => 0,
            };

            return ($priority($a) <=> $priority($b))
                ?: (($b->series->created_at ?? $b->created_at) <=> ($a->series->created_at ?? $a->created_at))
                ?: (($b->transaction_series_id ?? $b->id) <=> ($a->transaction_series_id ?? $a->id))
                ?: ($b->id <=> $a->id);
        })->values();
        $perPage = 15;
        $page = max(1, min((int) $this->getPage(), (int) ceil($filteredItems->count() / $perPage)));
        if ($page !== (int) $this->getPage()) {
            $this->setPage($page);
        }
        $paginatedItems = new LengthAwarePaginator($filteredItems->forPage($page, $perPage), $filteredItems->count(), $perPage, $page);
        $creditInvoices = $user->accounts()->get()->mapWithKeys(function ($account) use ($start): array {
            $cents = $account->transactions()->where('type', 'expense')->where('status', '!=', 'canceled')->whereBetween('due_date', [$start, $start->copy()->endOfMonth()])->get()->sum(fn ($item) => $this->decimalToCents($item->amount));

            return [$account->id => $cents];
        });
        $income = $items->where('type', 'income')->sum(fn ($item) => $this->decimalToCents($item->amount));
        $expense = $items->where('type', 'expense')->sum(fn ($item) => $this->decimalToCents($item->amount));
        $query = $user->transactionSeries()->with('category')->withCount(['occurrences as paid_count' => fn ($q) => $q->where('status', 'settled'), 'occurrences as pending_count' => fn ($q) => $q->where('status', 'pending')])->withSum(['occurrences as remaining_amount' => fn ($q) => $q->where('status', 'pending')], 'amount')->latest();
        if ($this->section === 'recurring') {
            $query->where('recurrence', 'monthly');
        }
        if ($this->section === 'installments') {
            $query->where('recurrence', 'installment');
        }
        $series = $query->get();

        $previous = $user->transactions()->where('status', '!=', 'canceled')
            ->whereBetween('due_date', [$start->copy()->subMonth()->startOfMonth(), $start->copy()->subMonth()->endOfMonth()])->get();
        $previousBalance = $previous->sum(fn ($item) => ($item->type === 'income' ? 1 : -1) * $this->decimalToCents($item->amount));
        $incomeSegments = $items->where('type', 'income')->groupBy(fn ($item) => $item->category?->name ?? 'Sem categoria')
            ->map(fn ($group, $label) => ['key' => $label, 'label' => $label, 'value' => $group->sum(fn ($item) => $this->decimalToCents($item->amount)), 'color' => ['#45E3C3', '#FFAA83', '#FFD56B', '#80B8FF'][abs(crc32($label)) % 4]])->filter(fn ($segment) => $segment['value'] > 0)->values()->all();

        return view('livewire.household-finance', [
            'balanceDifference' => $income - $expense - $previousBalance,
            'incomeSegments' => $incomeSegments,
            'expenseCharts' => $this->section === 'home' ? $this->expenseCharts($items) : [],
            'expenseTypeSegments' => $this->section === 'home' ? $this->expenseTypeSegments($items) : [],
            'reviewIssues' => $reviewIssues,
            'filterSources' => $user->accounts()->get()->map(fn ($account) => ['key' => 'account-'.$account->id, 'label' => $account->name])
                ->concat($user->creditCards()->get()->map(fn ($card) => ['key' => 'card-'.$card->id, 'label' => $card->name]))
                ->sortBy('label')->values(),
            'filterCategories' => $user->categories()
                ->when(in_array($this->transactionType, ['income', 'expense'], true), fn ($query) => $query->where('type', $this->transactionType))
                ->orderBy('name')->get(),
            'items' => $paginatedItems, 'accounts' => $user->accounts()->where('is_archived', false)->orderBy('name')->get(),
            'categories' => $user->categories()->where('type', $this->type)->where('is_archived', false)->orderBy('name')->get(), 'series' => $series,
            'creditInvoices' => $creditInvoices,
            'income' => $income, 'expense' => $expense, 'balance' => $income - $expense,
            'pending' => $items->where('type', 'expense')->where('status', 'pending')->sum(fn ($i) => $this->decimalToCents($i->amount)),
            'overdue' => $items->where('type', 'expense')->where('status', 'pending')->filter(fn ($i) => $i->due_date->lt(today()))->count(),
            'monthLabel' => $start->locale('pt_BR')->translatedFormat('F Y'),
        ])->layout('layouts.app');
    }

    private function expenseTypeSegments(Collection $items): array
    {
        $expenses = $items->where('type', 'expense')->groupBy(fn ($item) => $item->series?->recurrence ?? 'one_time');

        return collect([
            ['key' => 'installment', 'label' => 'Parcelados', 'color' => '#80B8FF'],
            ['key' => 'monthly', 'label' => 'Recorrentes', 'color' => '#FFAA83'],
            ['key' => 'one_time', 'label' => 'Compras avulsas', 'color' => '#45E3C3'],
        ])->map(fn (array $segment): array => $segment + [
            'value' => $expenses->get($segment['key'], collect())->sum(fn ($item) => $this->decimalToCents($item->amount)),
        ])->all();
    }

    private function expenseCharts(Collection $items): array
    {
        $groups = ['accounts' => [], 'categories' => []];
        $palette = ['#45E3C3', '#FFAA83', '#FFD56B', '#80B8FF', '#79EACF', '#FFC2A6', '#FFE49B', '#AACFFF', '#29BDA3', '#E59070', '#DBB34E', '#6596D9'];

        foreach ($items->where('type', 'expense') as $item) {
            $cents = $this->decimalToCents($item->amount);
            if ($cents <= 0) {
                continue;
            }

            $source = $item->creditCard ?? $item->account;
            $sourceKey = $item->creditCard ? 'card-'.$item->credit_card_id : 'account-'.($item->financial_account_id ?? 'none');
            $categoryKey = 'category-'.($item->category_id ?? 'none');

            foreach ([
                'accounts' => [$sourceKey, $source->name ?? 'Sem conta ou cartão', $source?->id],
                'categories' => [$categoryKey, $item->category->name ?? 'Sem categoria', $item->category_id],
            ] as $chart => [$key, $label, $id]) {
                $groups[$chart][$key] ??= [
                    'key' => $key, 'label' => $label, 'value' => 0,
                    'color' => $id === null ? '#94a3b8' : $palette[$id % count($palette)],
                ];
                $groups[$chart][$key]['value'] += $cents;
            }
        }

        return array_map(fn (array $segments): array => collect($segments)->sortByDesc('value')->values()->all(), $groups);
    }

    private function moneyToDecimal(string $value): string
    {
        $normalized = str_contains($value, ',')
            ? str_replace(',', '.', str_replace('.', '', trim($value)))
            : trim($value);
        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '0');

        return $this->centsToDecimal(((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0'));
    }

    private function moneyToCents(string $value): int
    {
        return $this->decimalToCents($this->moneyToDecimal($value));
    }

    private function decimalToCents(string|int $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function centsToDecimal(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
