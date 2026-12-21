<div class="finance-page mx-auto max-w-6xl">
    @php
        $titles = ['home' => 'Seu mês, sem complicação', 'transactions' => 'Lançamentos', 'recurring' => 'Contas recorrentes', 'installments' => 'Compras parceladas', 'accounts' => 'Contas'];
        $money = fn ($cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
        $toCents = function ($amount) { [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '0'); return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0'); };
        $forms = ['home' => 'Novo lançamento', 'transactions' => 'Novo lançamento', 'recurring' => 'Nova recorrência', 'installments' => 'Nova compra parcelada', 'accounts' => 'Nova conta'];
    @endphp
    <div class="finance-page-heading flex flex-wrap items-start justify-between gap-4">
        <div><p class="text-xs font-semibold uppercase tracking-[.16em] text-emerald-700">FINANÇAS DA CASA</p><h1 class="mt-2 text-3xl font-semibold tracking-tight text-slate-900">{{ $titles[$section] ?? 'Lançamentos' }}</h1><p class="mt-1 text-sm text-slate-500">Tudo que entra e sai, em um só lugar.</p></div>
        <button wire:click="newForm" class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800">+ {{ $forms[$section] ?? 'Novo lançamento' }}</button>
    </div>
    @if (session('message')) <div class="mt-5 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('message') }}</div> @endif

    @if(in_array($section, ['home','transactions']))
        <div @class(['home-dashboard-grid' => $section === 'home'])>
        @if($section === 'home')
            <section class="home-balance rounded-2xl border border-slate-200 bg-white p-6">
                <div><p class="text-sm text-slate-500">Saldo previsto do mês</p><strong class="home-balance-value">{{ $money($balance) }}</strong><p class="mt-2 text-xs text-slate-500">{{ $balanceDifference >= 0 ? '+' : '−' }} {{ $money(abs($balanceDifference)) }} em relação ao mês anterior</p></div>
                <div class="home-totals"><div><p class="text-xs text-slate-500">Total de receitas</p><strong class="text-emerald-700">{{ $money($income) }}</strong></div><div><p class="text-xs text-slate-500">Total de gastos</p><strong class="text-rose-600">{{ $money($expense) }}</strong></div></div>
            </section>
        @endif
        <div class="home-month">
        <section class="month-calendar rounded-2xl border border-slate-200 bg-white p-4" aria-label="Selecionar mês">
            <div class="flex items-center justify-between gap-3">
                <button type="button" wire:click="moveMonth(-12)" class="calendar-year-arrow" aria-label="Ano anterior">←</button>
                <strong>{{ substr($month, 0, 4) }}</strong>
                <button type="button" wire:click="moveMonth(12)" class="calendar-year-arrow" aria-label="Próximo ano">→</button>
            </div>
            <div class="calendar-months">
                @foreach(['Jan','Fev','Mar','Abr','Mai','Jun','Jul','Ago','Set','Out','Nov','Dez'] as $index => $label)
                    @php($monthValue = substr($month, 0, 4).'-'.str_pad($index + 1, 2, '0', STR_PAD_LEFT))
                    <button type="button" wire:key="calendar-{{ $monthValue }}" wire:click="$set('month', '{{ $monthValue }}')" @class(['calendar-month', 'is-selected' => $month === $monthValue]) aria-pressed="{{ $month === $monthValue ? 'true' : 'false' }}" aria-label="{{ \Carbon\Carbon::createFromFormat('!Y-m', $monthValue)->locale('pt_BR')->translatedFormat('F Y') }}">{{ $label }}</button>
                @endforeach
            </div>
            <button type="button" wire:click="$set('month', '{{ now()->format('Y-m') }}')" class="calendar-today">Ir para este mês</button>
        </section>
        </div>
        @if($section !== 'home')
        <div class="finance-metrics mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
            @foreach([['Receitas previstas',$money($income)],['Despesas previstas',$money($expense)],['Saldo previsto',$money($balance)]] as [$label,$value])
                <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs text-slate-500">{{ $label }}</p><p class="mt-2 text-lg font-semibold">{{ $value }}</p></div>
            @endforeach
        </div>
        @endif
        @if($section === 'home')
            <section class="home-expenses rounded-2xl border border-slate-200 bg-white p-5">
                <h2 class="font-semibold">Distribuição de gastos</h2><p class="mt-1 text-xs text-slate-500">Despesas por categoria · pagas e pendentes</p>
                @php($maximumExpense = max([1, ...array_column($expenseCharts['categories'], 'value')]))
                <div class="spending-columns" role="img" aria-label="Distribuição de gastos por categoria">
                @forelse($expenseCharts['categories'] as $segment)
                    <div class="spending-column"><span class="text-xs text-slate-500">{{ $money($segment['value']) }}</span><div class="spending-column-track"><i style="height: {{ max(2, $segment['value'] / $maximumExpense * 100) }}%; background: {{ $segment['color'] }}" title="{{ $segment['label'] }}: {{ $money($segment['value']) }}"></i></div><span class="text-xs text-slate-500">{{ $segment['label'] }}</span></div>
                @empty <p class="text-sm text-slate-500">Sem despesas neste mês</p> @endforelse
                </div>
            </section>
            <aside class="home-income"><x-expense-pie chart-id="income-distribution" title="Distribuição de receitas" description="Receitas do mês por categoria, recebidas e pendentes." :segments="$incomeSegments" /></aside>
            <div class="home-expense-types"><x-expense-pie chart-id="expense-types" title="Gastos por tipo" description="Parcelas que vencem no mês, despesas recorrentes e compras avulsas · pagas e pendentes." :segments="$expenseTypeSegments" /></div>
            <div class="home-card-expenses"><x-expense-pie chart-id="card-expenses" title="Gastos por conta e cartão" description="Despesas do mês por conta e cartão · pagas e pendentes." :segments="$expenseCharts['accounts']" /></div>
        @endif
        <div class="home-transactions">
        @if($overdue)<p class="mt-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $overdue }} despesas vencidas aguardando pagamento.</p>@endif
        <section class="mt-7 overflow-hidden rounded-2xl border border-slate-200 bg-white">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4"><h2 class="font-semibold">Lançamentos do mês</h2><span class="text-xs text-slate-400" role="status">{{ $items->total() }} itens</span></div>
            <div class="transaction-filters grid grid-cols-2 gap-3 border-b border-slate-100 px-4 py-4 sm:grid-cols-3 sm:items-end sm:px-5">
                <label class="field min-w-0 col-span-2 sm:col-span-3">Buscar por título ou valor
                    <input wire:model.live.debounce.300ms="search" type="search" placeholder="Ex.: Mercado ou 150,00" class="mt-1.5 w-full rounded-xl border-slate-200">
                </label>
                <label class="field min-w-0">Tipo
                    <select wire:model.live="transactionType" class="mt-1.5 w-full rounded-xl border-slate-200">
                        <option value="">Todos</option>
                        <option value="income">Entradas</option>
                        <option value="expense">Saídas</option>
                    </select>
                </label>
                <label class="field min-w-0">Categoria
                    <select wire:key="filter-category-{{ $transactionType }}" wire:model.live="transactionCategory" class="mt-1.5 w-full rounded-xl border-slate-200">
                        <option value="">Todas</option>
                        <option value="none">Sem categoria</option>
                        @foreach($filterCategories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}{{ $transactionType === '' ? ($category->type === 'income' ? ' · Entrada' : ' · Saída') : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field min-w-0">Pagamento
                    <select wire:model.live="paymentStatus" class="mt-1.5 w-full rounded-xl border-slate-200">
                        <option value="">Todos</option>
                        <option value="settled">Pagos / recebidos</option>
                        <option value="pending">Não pagos / não recebidos</option>
                    </select>
                </label>
                <label class="field min-w-0">Modalidade
                    <select wire:model.live="transactionRecurrence" class="mt-1.5 w-full rounded-xl border-slate-200">
                        <option value="">Todos</option>
                        <option value="installment">Parcelados</option>
                        <option value="monthly">Recorrentes</option>
                        <option value="one_time">Avulsos</option>
                    </select>
                </label>
                <label class="field min-w-0 col-span-2">Conta / cartão
                    <select wire:model.live="transactionSource" class="mt-1.5 w-full rounded-xl border-slate-200">
                        <option value="">Todas as contas e cartões</option>
                        <option value="none">Sem conta / cartão</option>
                        @foreach($filterSources as $source)
                            <option value="{{ $source['key'] }}">{{ $source['label'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field min-w-0 sm:col-span-2">Ordenar por
                    <select wire:model.live="sortBy" class="mt-1.5 w-full rounded-xl border-slate-200">
                        <option value="">Ordem padrão</option>
                        <option value="description">Ordem alfabética</option>
                        <option value="due_date">Data de vencimento</option>
                        <option value="purchase_date">Data de compra</option>
                        <option value="amount">Valor</option>
                    </select>
                </label>
                <label class="field min-w-0">Ordem
                    <select wire:model.live="sortDirection" @disabled($sortBy === '') class="mt-1.5 w-full rounded-xl border-slate-200 disabled:opacity-60">
                        <option value="asc">Crescente</option>
                        <option value="desc">Decrescente</option>
                    </select>
                </label>
                @if($sortBy === 'purchase_date')<p class="text-xs text-slate-500 col-span-2 sm:col-span-3">Lançamentos sem data de compra aparecem no final.</p>@endif
            </div>
            <div class="border-b border-slate-100 px-5 py-3">
                <label class="inline-flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input type="checkbox" wire:model.live="onlyDuplicates" class="rounded border-slate-300 text-emerald-700 focus:ring-emerald-600">
                    Somente possíveis duplicatas e parcelas inválidas
                </label>
                @if($onlyDuplicates)
                    <p class="mt-2 text-xs text-slate-500">Mostra lançamentos iguais, repetições da mesma recorrência na competência mensal, parcelas repetidas e parcelas fora do total contratado, mesmo com datas diferentes. Pode incluir o original e as cópias: confira antes de excluir. Cancelados ficam de fora; os totais acima continuam sendo do mês inteiro.</p>
                @endif
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($items as $item)
                    <article wire:key="month-item-{{ $item->id }}" class="transaction-row flex {{ $onlyDuplicates ? 'flex-wrap' : '' }} items-center gap-3 px-4 py-4 sm:px-5">
                        <div class="transaction-icon flex h-10 w-10 shrink-0 items-center justify-center rounded-full {{ $item->type === 'income' ? 'bg-emerald-50 text-emerald-700' : 'bg-orange-50 text-orange-700' }}">{{ $item->type === 'income' ? '↙' : '↗' }}</div>
                        <div class="transaction-description min-w-0 flex-1"><div class="truncate text-sm font-medium text-slate-800">{{ $item->description }} @if($item->installment_number)<span class="ml-1 text-xs text-slate-400">{{ $item->installment_number }}/{{ $item->series?->installments }}</span>@endif</div><div class="mt-1 text-xs text-slate-500">@if($item->purchase_date)Compra: {{ $item->purchase_date->format('d/m/Y') }} · @endif Vencimento: {{ $item->due_date->format('d/m/Y') }}@if($item->account) · {{ $item->account->name }}@endif</div>
                        </div>
                        <div class="transaction-amount text-right"><div class="text-sm font-semibold {{ $item->type === 'income' ? 'text-emerald-700' : 'text-slate-800' }}">{{ $money($toCents($item->amount)) }}</div><div class="mt-1 text-xs {{ $item->status === 'settled' ? 'text-emerald-700' : ($item->due_date->lt(today()) ? 'text-rose-600' : 'text-amber-700') }}">{{ $item->status === 'settled' ? ($item->type === 'income' ? 'Recebido' : 'Pago') : ($item->due_date->lt(today()) ? 'Atrasado' : 'Pendente') }}</div></div>
                        <button wire:click="editOccurrence({{ $item->id }})" class="ml-1 rounded-lg border border-slate-200 px-2.5 py-2 text-xs text-slate-600 hover:bg-slate-50" aria-label="Editar">✎</button>
                        <button type="button" wire:click="setPaymentStatus({{ $item->id }}, {{ $item->status === 'settled' ? 'false' : 'true' }})" wire:loading.attr="disabled" wire:target="setPaymentStatus" aria-label="{{ $item->status === 'settled' ? 'Desfazer pagamento' : 'Confirmar pagamento' }}" class="rounded-lg border border-slate-200 px-2.5 py-2 text-xs text-slate-600 hover:bg-slate-50" title="{{ $item->status === 'settled' ? 'Desfazer' : 'Confirmar' }}">{{ $item->status === 'settled' ? '↶' : '✓' }}</button>
                        <button wire:click="delete({{ $item->id }})" wire:confirm="Excluir este lançamento?" class="rounded-lg px-2 py-2 text-xs text-slate-400 hover:text-rose-600" aria-label="Excluir">×</button>
                        @if($onlyDuplicates)
                            <div class="transaction-issues flex basis-full flex-wrap items-center gap-1 text-xs">
                                @foreach($reviewIssues[$item->id]['reasons'] as $reason)<span class="rounded bg-amber-50 px-2 py-1 text-amber-800">{{ $reason }}</span>@endforeach
                                <span class="text-slate-500">#{{ $item->id }}</span>
                            </div>
                        @endif
                    </article>
                @empty <div class="px-5 py-14 text-center"><div class="text-3xl">☀</div><p class="mt-3 font-medium text-slate-700">{{ $onlyDuplicates ? 'Nenhuma duplicata ou parcela inválida encontrada' : (trim($search) !== '' || $paymentStatus !== '' || $transactionType !== '' || $transactionCategory !== '' || $transactionRecurrence !== '' || $transactionSource !== '' ? 'Nenhum lançamento encontrado' : 'Seu mês está livre por enquanto') }}</p><p class="mt-1 text-sm text-slate-400">{{ $onlyDuplicates ? 'Confira o mês selecionado ou ajuste os demais filtros.' : (trim($search) !== '' || $paymentStatus !== '' || $transactionType !== '' || $transactionCategory !== '' || $transactionRecurrence !== '' || $transactionSource !== '' ? 'Tente outro título, valor ou ajuste os filtros selecionados.' : 'Adicione um lançamento ou crie uma conta recorrente.') }}</p></div> @endforelse
            </div>
            @if($items->hasPages())
                <nav aria-label="Paginação dos lançamentos do mês" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4">
                    <p class="text-xs text-slate-500">{{ $items->firstItem() }}–{{ $items->lastItem() }} de {{ $items->total() }} itens · Página {{ $items->currentPage() }} de {{ $items->lastPage() }}</p>
                    <div class="flex gap-2">
                        <button wire:click="previousPage" @disabled($items->onFirstPage()) class="rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50">Anterior</button>
                        <button wire:click="nextPage" @disabled(! $items->hasMorePages()) class="rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50">Próxima</button>
                    </div>
                </nav>
            @endif
        </section>
        </div></div>
    @elseif($section === 'accounts')
        <section class="mt-7 rounded-2xl border border-slate-200 bg-white">
            <div class="border-b border-slate-100 px-5 py-4 font-semibold">Suas contas</div>
            @forelse($accounts as $account)<div class="flex items-center justify-between border-b border-slate-100 px-5 py-4 last:border-0"><div><span class="font-medium">{{ $account->name }}</span><div class="mt-1 text-xs text-slate-400">{{ $account->institution }} @if($account->due_day)· Vence dia {{ $account->due_day }}@endif</div>@if($account->closing_day || $account->due_day)<p class="mt-1 text-xs text-slate-500">Fechamento: {{ $account->closing_day ? 'dia '.$account->closing_day : 'Não definido' }} · Vencimento: {{ $account->due_day ? 'dia '.$account->due_day : 'Não definido' }}</p><div class="mt-2 text-xs text-slate-500">Fatura deste mês <strong class="ml-1 text-slate-800">{{ $money($creditInvoices[$account->id] ?? 0) }}</strong></div>@endif</div><button type="button" wire:click="editAccount({{ $account->id }})" class="ml-3 rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-600 hover:bg-slate-50" aria-label="Editar conta {{ $account->name }}">Editar</button></div>@empty<div class="px-5 py-12 text-center text-sm text-slate-400">Cadastre uma conta para associar aos seus lançamentos.</div>@endforelse
        </section>
    @else
        <section class="mt-7 grid gap-3 md:grid-cols-2">
            @forelse($series as $entry)
                <article class="rounded-2xl border border-slate-200 bg-white p-5"><div class="flex items-start justify-between"><div><h2 class="font-semibold">{{ $entry->description }}</h2><p class="mt-1 text-sm text-slate-500">{{ $entry->type === 'income' ? 'Receita' : 'Despesa' }} · {{ $entry->recurrence === 'monthly' ? 'Todo dia '.($entry->recurrence_day ?: Carbon\Carbon::parse($entry->starts_on)->format('d')) : $entry->installments.' parcelas' }}</p></div><span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs text-emerald-700">{{ $entry->is_active ? 'Ativa' : 'Encerrada' }}</span></div>
                    @if($section === 'recurring')
                        <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 text-xs">
                            <div class="col-span-2"><dt class="text-slate-500">Categoria</dt><dd class="mt-1 font-medium text-slate-700 wrap-break-word">{{ $entry->category?->name ?? 'Sem categoria' }}</dd></div>
                            <div><dt class="text-slate-500">Data de início</dt><dd class="mt-1 font-medium text-slate-700">{{ $entry->starts_on->format('d/m/Y') }}</dd></div>
                            <div><dt class="text-slate-500">Data de fim</dt><dd class="mt-1 font-medium text-slate-700">{{ $entry->ends_on?->format('d/m/Y') ?? 'Sem data de fim' }}</dd></div>
                        </dl>
                    @endif
                    <div class="mt-5 flex items-end justify-between"><strong class="text-xl">{{ $money($toCents($entry->amount)) }}{{ $entry->recurrence === 'monthly' ? '/mês' : '' }}</strong>@if($entry->installments)<div class="text-right text-xs text-slate-500">{{ $entry->paid_count }} pagas · {{ $entry->pending_count }} pendentes<br>Restante: {{ $money($toCents($entry->remaining_amount ?? 0)) }}</div>@endif</div><div class="mt-4 flex gap-2 border-t border-slate-100 pt-3">@if($entry->is_active)<button wire:click="editFutureSeries({{ $entry->id }})" class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800 transition hover:border-emerald-300 hover:bg-emerald-100"><span aria-hidden="true">✎</span>{{ $entry->recurrence === 'monthly' ? 'Ajustar' : 'Ajustar parcelas' }}</button><button wire:click="endSeries({{ $entry->id }})" wire:confirm="{{ $entry->recurrence === 'monthly' ? 'Desativar esta recorrência? O histórico será mantido.' : 'Encerrar este parcelamento e cancelar parcelas futuras pendentes?' }}" class="ml-auto text-xs text-slate-400 hover:text-rose-600">{{ $entry->recurrence === 'monthly' ? 'Desativar' : 'Encerrar' }}</button>@endif</div></article>
            @empty <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-5 py-14 text-center text-sm text-slate-400 md:col-span-2">Nada cadastrado ainda. Use o botão acima para começar.</div> @endforelse
        </section>
    @endif

    @if($showForm)
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/35 p-0 sm:items-center sm:p-5" wire:click.self="$set('showForm', false)">
            <section class="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-white p-5 shadow-xl sm:rounded-3xl sm:p-7">
                <div class="flex items-start justify-between"><div><p class="text-xs font-semibold uppercase tracking-wider text-emerald-700">{{ $editingId || $editingSeriesId || $editingAccountId ? 'EDIÇÃO' : 'NOVO REGISTRO' }}</p><h2 class="mt-1 text-xl font-semibold">{{ $editingAccountId ? 'Editar conta' : ($editingId ? 'Editar lançamento' : ($editingSeriesId ? 'Atualizar próximos valores' : ($forms[$section] ?? 'Novo lançamento'))) }}</h2></div><button wire:click="closeForm" class="text-2xl leading-none text-slate-400">×</button></div>
                <form wire:submit="{{ $editingId ? 'saveEdit' : ($editingSeriesId ? 'saveFutureSeries' : 'create') }}" novalidate class="mt-5 space-y-4">
                    @if($editingSeriesId)
                        <label class="block text-sm font-medium">Descrição<input wire:model="description" class="mt-1.5 w-full rounded-xl border-slate-200"></label>
                        @if($section === 'recurring')<label class="block text-sm font-medium">Tipo<select wire:model.live="type" class="mt-1.5 w-full rounded-xl border-slate-200"><option value="expense">Despesa</option><option value="income">Receita</option></select></label>@endif
                        <label class="block text-sm font-medium">Categoria<select wire:key="series-category-select-{{ $type }}" wire:model="categoryId" class="mt-1.5 w-full rounded-xl border-slate-200"><option value="">Sem categoria</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></label>
                        @error('categoryId')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                        <p class="text-xs text-slate-500">As alterações valem para os próximos lançamentos pendentes, incluindo os de hoje.</p>
                        <label class="block text-sm font-medium">Novo valor padrão (R$)<input wire:model="amount" inputmode="decimal" class="mt-1.5 w-full rounded-xl border-slate-200"></label>
                        @if($section === 'recurring')<label class="block text-sm font-medium">Dia do mês<input wire:model="day" type="number" min="1" max="31" class="mt-1.5 w-full rounded-xl border-slate-200"></label>@endif
                    @elseif($section === 'accounts')
                        <label class="block text-sm font-medium">Nome<input wire:model="accountName" class="mt-1.5 w-full rounded-xl border-slate-200" placeholder="Ex.: Nubank"></label>@error('accountName')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                        <label class="block text-sm font-medium">Instituição<input wire:model="institution" class="mt-1.5 w-full rounded-xl border-slate-200" placeholder="Opcional"></label>
                        @error('accountType')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                        @if($editingAccountId)<label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="billingCycleEnabled">Calcular faturas automaticamente para novas compras</label><p class="text-xs text-slate-500">Alterações não recalculam lançamentos ou parcelas já existentes.</p>@endif
                        <div class="grid grid-cols-2 gap-3"><label class="block text-sm font-medium">Dia de vencimento<input wire:model="dueDay" type="number" min="1" max="31" class="mt-1.5 w-full rounded-xl border-slate-200"></label><label class="block text-sm font-medium">Dia de fechamento<input wire:model="closingDay" type="number" min="1" max="31" class="mt-1.5 w-full rounded-xl border-slate-200"></label></div><p class="text-xs text-slate-500">Preencha fechamento e vencimento para usar o ciclo de fatura. Sem essas datas, a conta mantém os lançamentos na data informada.</p>@error('dueDay')<p class="text-xs text-rose-600">Informe um dia de vencimento entre 1 e 31.</p>@enderror @error('closingDay')<p class="text-xs text-rose-600">Informe um dia de fechamento entre 1 e 31.</p>@enderror
                    @else
                        <label class="block text-sm font-medium">Descrição<input wire:model="description" class="mt-1.5 w-full rounded-xl border-slate-200" placeholder="Ex.: Aluguel"></label>@error('description')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                        @if($section !== 'installments')<div class="grid grid-cols-2 gap-3"><label class="block text-sm font-medium">Tipo<select wire:model.live="type" class="mt-1.5 w-full rounded-xl border-slate-200"><option value="expense">Despesa</option><option value="income">Receita</option></select></label><label class="block text-sm font-medium">Valor (R$)<input wire:model="amount" inputmode="decimal" class="mt-1.5 w-full rounded-xl border-slate-200" placeholder="0,00"></label></div>@error('amount')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror @endif
                        @if($section === 'installments')<div class="grid grid-cols-2 gap-3"><label class="block text-sm font-medium">Valor total (R$)<input wire:model="total" inputmode="decimal" class="mt-1.5 w-full rounded-xl border-slate-200" placeholder="0,00"></label><label class="block text-sm font-medium">Parcelas<input wire:model="installments" type="number" min="2" max="120" class="mt-1.5 w-full rounded-xl border-slate-200"></label></div><input type="hidden" wire:model.live="type" value="expense">@error('total')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror @else @endif
                        <p class="text-xs text-slate-500">Nas contas com cálculo de fatura ativo, a data da compra define a fatura: até o fechamento, inclusive, entra no ciclo atual; depois, no próximo. Parcelas seguintes vencem nos meses seguintes.</p>
                        @if($section === 'recurring')<div class="grid grid-cols-2 gap-3"><label class="block text-sm font-medium">Dia do mês<input wire:model="day" type="number" min="1" max="31" class="mt-1.5 w-full rounded-xl border-slate-200"></label><label class="block text-sm font-medium">Começa em<input wire:model="date" type="date" class="mt-1.5 w-full rounded-xl border-slate-200"></label></div><label class="block text-sm font-medium">Termina em (opcional)<input wire:model="endDate" type="date" class="mt-1.5 w-full rounded-xl border-slate-200"></label>@else<label class="block text-sm font-medium">{{ $editingId ? 'Vencimento' : 'Data da compra / lançamento' }}<input wire:model="date" type="date" class="mt-1.5 w-full rounded-xl border-slate-200"></label>@endif
                        @error('date')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                        <div class="grid grid-cols-2 gap-3"><label class="block text-sm font-medium">Conta / cartão<select wire:model="accountId" class="mt-1.5 w-full rounded-xl border-slate-200"><option value="">Sem conta</option>@foreach($accounts as $account)<option value="{{ $account->id }}">{{ $account->name }}</option>@endforeach</select></label><label class="block text-sm font-medium">Categoria<select wire:key="category-select-{{ $type }}" wire:model="categoryId" class="mt-1.5 w-full rounded-xl border-slate-200"><option value="">Sem categoria</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></label></div>
                        @error('accountId')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                        @error('categoryId')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                        <label class="block text-sm font-medium">Observação (opcional)<textarea wire:model="notes" rows="2" class="mt-1.5 w-full rounded-xl border-slate-200"></textarea></label>
                    @endif
                    @if($errors->any())
                        <div role="alert" class="rounded-xl bg-rose-50 p-3 text-sm text-rose-700">
                            <p class="font-semibold">Não foi possível salvar. Confira os campos abaixo:</p>
                            <ul class="mt-2 list-disc space-y-1 pl-5">
                                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                            </ul>
                        </div>
                    @endif
                    <button type="submit" wire:loading.attr="disabled" wire:target="create,saveEdit,saveFutureSeries" class="w-full rounded-xl bg-emerald-700 px-4 py-3 font-semibold text-white hover:bg-emerald-800 disabled:opacity-60"><span wire:loading.remove wire:target="create,saveEdit,saveFutureSeries">Salvar</span><span wire:loading wire:target="create,saveEdit,saveFutureSeries">Salvando…</span></button>
                </form>
            </section>
        </div>
    @endif
</div>
