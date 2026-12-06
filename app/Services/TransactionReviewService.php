<?php

namespace App\Services;

use App\Models\TransactionOccurrence;
use Illuminate\Support\Collection;

class TransactionReviewService
{
    /**
     * @param  Collection<int, TransactionOccurrence>  $items
     * @return Collection<int, array{reasons: list<string>, sortKey: string}>
     */
    public function issues(Collection $items): Collection
    {
        $items = $items->where('status', '!=', 'canceled');
        $issues = collect();

        $groups = [
            [$items->groupBy(fn ($item) => $this->exactKey($item)), 'semelhantes', 'exact'],
            [$items->filter(fn ($item) => $item->series?->recurrence === 'monthly')
                ->groupBy(fn ($item) => json_encode([
                    $item->user_id, $item->transaction_series_id,
                    ($item->competence_month ?? $item->due_date)->format('Y-m'),
                ], JSON_THROW_ON_ERROR)), 'ocorrências da mesma recorrência no mês', 'monthly'],
            [$items->filter(fn ($item) => $item->series?->recurrence === 'installment' && $item->installment_number !== null)
                ->groupBy(fn ($item) => json_encode([
                    $item->user_id, $item->transaction_series_id, $item->installment_number,
                ], JSON_THROW_ON_ERROR)), 'ocorrências da mesma parcela', 'installment'],
        ];

        foreach ($groups as [$grouped, $label, $kind]) {
            foreach ($grouped as $key => $group) {
                if ($group->count() < 2) {
                    continue;
                }
                foreach ($group as $item) {
                    $issue = $issues->get($item->id, ['reasons' => [], 'sortKey' => '']);
                    $issue['reasons'][] = $group->count().' '.$label;
                    $issue['sortKey'] = $kind.':'.$key;
                    $issues->put($item->id, $issue);
                }
            }
        }

        foreach ($items as $item) {
            $total = (int) ($item->series->installments ?? 0);
            if ($item->series?->recurrence !== 'installment' || $total < 1 || $item->installment_number === null) {
                continue;
            }
            if ($item->installment_number >= 1 && $item->installment_number <= $total) {
                continue;
            }
            $issue = $issues->get($item->id, ['reasons' => [], 'sortKey' => 'invalid:'.$item->transaction_series_id]);
            $issue['reasons'][] = $item->installment_number > $total
                ? 'Parcela acima do total contratado ('.$item->installment_number.'/'.$total.')'
                : 'Número de parcela inválido';
            $issues->put($item->id, $issue);
        }

        return $issues;
    }

    private function exactKey(TransactionOccurrence $item): string
    {
        return json_encode([
            $item->user_id, mb_strtolower(trim($item->description)), $item->amount, $item->type,
            $item->due_date->toDateString(), $item->financial_account_id, $item->credit_card_id,
        ], JSON_THROW_ON_ERROR);
    }
}
