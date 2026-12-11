@props(['chartId', 'title', 'description', 'segments'])

@php
    $total = array_sum(array_column($segments, 'value'));
    $money = fn ($cents) => 'R$ '.number_format($cents / 100, 2, ',', '.');
    $offset = 0;
@endphp

<section class="expense-chart rounded-2xl border border-slate-200 bg-white p-5" aria-labelledby="{{ $chartId }}-title" data-expense-chart="{{ $chartId }}">
    <h2 id="{{ $chartId }}-title" class="font-semibold text-slate-900">{{ $title }}</h2>
    <p class="mt-1 text-xs leading-5 text-slate-500">{{ $description }}</p>

    @if($total > 0)
        <div class="expense-chart-content">
            <div class="expense-chart-ring">
                <svg viewBox="0 0 100 100" role="img" aria-label="{{ $title }}: {{ $money($total) }}. Valores e percentuais na legenda.">
                    <circle class="expense-chart-track" cx="50" cy="50" r="40" fill="none" stroke-width="13" />
                    @foreach($segments as $segment)
                        @php($percentage = $segment['value'] / $total * 100)
                        <circle wire:key="{{ $chartId }}-slice-{{ $segment['key'] }}" class="expense-chart-slice" cx="50" cy="50" r="40" fill="none" stroke="{{ $segment['color'] }}" stroke-width="13" pathLength="100" stroke-dasharray="{{ $percentage }} {{ 100 - $percentage }}" stroke-dashoffset="{{ -$offset }}" transform="rotate(-90 50 50)">
                            <title>{{ $segment['label'] }}: {{ $money($segment['value']) }} ({{ number_format($percentage, 1, ',', '.') }}%)</title>
                        </circle>
                        @php($offset += $percentage)
                    @endforeach
                </svg>
                <div class="expense-chart-total" aria-hidden="true"><span class="text-xs text-slate-500">Total do mês</span><strong class="mt-1 block text-base font-semibold text-slate-900">{{ $money($total) }}</strong></div>
            </div>
            <ul class="expense-chart-legend rounded-lg focus-visible:outline-2 focus-visible:outline-emerald-600" tabindex="0" aria-label="Legenda de {{ $title }}">
                @foreach($segments as $segment)
                    <li wire:key="{{ $chartId }}-legend-{{ $segment['key'] }}" class="flex items-start gap-2.5 py-2">
                        <span class="mt-1 h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: {{ $segment['color'] }}" aria-hidden="true"></span>
                        <div class="min-w-0 flex-1"><span class="block wrap-break-word text-sm text-slate-700">{{ $segment['label'] }}</span><span class="text-xs text-slate-500">{{ number_format($segment['value'] / $total * 100, 1, ',', '.') }}%</span></div>
                        <span class="shrink-0 text-sm font-semibold text-slate-800">{{ $money($segment['value']) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @else
        <div class="expense-chart-empty"><div class="expense-chart-empty-ring" aria-hidden="true"></div><p class="mt-4 text-sm font-medium text-slate-600">{{ $chartId === 'income-distribution' ? 'Sem receitas neste mês' : 'Sem despesas neste mês' }}</p><p class="mt-1 text-xs text-slate-500">Os lançamentos cadastrados aparecerão aqui.</p></div>
    @endif
</section>
