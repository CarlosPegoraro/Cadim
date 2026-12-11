<?php

namespace App\Services;

use App\Models\TransactionOccurrence;
use App\Models\TransactionSeries;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class RecurrenceService
{
    public function defaultUntil(?int $months = null): Carbon
    {
        return now()->addMonths($months ?? config('recurrence.materialization_months', 6))->endOfMonth();
    }

    public function materialize(TransactionSeries $series, ?Carbon $until = null): void
    {
        $until ??= $this->defaultUntil();

        DB::transaction(function () use ($series, $until): void {
            // Both the screen and the command lock the same series before generating rows.
            $series = TransactionSeries::query()->lockForUpdate()->findOrFail($series->id);
            if (! $series->is_active) {
                return;
            }
            $start = $series->starts_on->copy();
            $limit = $series->ends_on && $series->ends_on->lt($until) ? $series->ends_on : $until;
            if ($series->recurrence === 'one_time') {
                $limit = $start;
            }
            for ($offset = 0; ; $offset++) {
                if ($series->recurrence === 'one_time' && $offset > 0) {
                    break;
                }
                if ($series->recurrence === 'installment' && $offset >= (int) $series->installments) {
                    break;
                }
                $date = $this->dueDate($series, $start->copy()->startOfMonth()->addMonthsNoOverflow($offset));
                if ($date->gt($limit)) {
                    break;
                }
                if ($date->gte($start)) {
                    $this->createOccurrence($series, $date, $offset);
                }
            }
        });
    }

    public function materializeMonth(TransactionSeries $series, Carbon $month): void
    {
        DB::transaction(function () use ($series, $month): void {
            $series = TransactionSeries::query()->lockForUpdate()->findOrFail($series->id);
            if (! $series->is_active || $series->recurrence !== 'monthly') {
                return;
            }
            $date = $this->dueDate($series, $month);
            if ($date->lt($series->starts_on) || ($series->ends_on && $date->gt($series->ends_on))) {
                return;
            }
            $offset = (int) $series->starts_on->copy()->startOfMonth()->diffInMonths($month->copy()->startOfMonth());
            $this->createOccurrence($series, $date, $offset);
        });
    }

    private function dueDate(TransactionSeries $series, Carbon $month): Carbon
    {
        $day = $series->recurrence === 'monthly'
            ? (int) ($series->recurrence_day ?: $series->starts_on->day)
            : $series->starts_on->day;
        $date = $month->copy()->startOfMonth();

        return $date->day(min($day, $date->daysInMonth));
    }

    private function createOccurrence(TransactionSeries $series, Carbon $date, int $offset): void
    {
        $purchaseDate = ($series->purchase_date ?? $series->starts_on)->copy()->addMonthsNoOverflow($offset);
        if ($series->purchase_date && $series->type === 'expense' && $series->account?->billing_cycle_enabled) {
            $purchaseDate = $date->copy();
            $date = app(CardBillingCycle::class)->dueDate($series->account, $purchaseDate);
        }
        $competence = $series->credit_card_id ? $purchaseDate->copy()->startOfMonth() : $date->copy()->startOfMonth();
        $existing = $series->occurrences();
        if ($series->recurrence === 'monthly') {
            // A changed due date or payment status does not create another monthly bill.
            $existing->whereDate('competence_month', $competence);
        } elseif ($series->recurrence === 'installment') {
            $existing->where('installment_number', $offset + 1);
        }
        if ($existing->exists()) {
            return;
        }

        TransactionOccurrence::create([
            'transaction_series_id' => $series->id, 'user_id' => $series->user_id,
            'category_id' => $series->category_id, 'financial_account_id' => $series->financial_account_id,
            'credit_card_id' => $series->credit_card_id, 'type' => $series->type, 'amount' => $series->amount,
            'description' => $series->description, 'merchant' => $series->merchant, 'notes' => $series->notes,
            'due_date' => $date, 'purchase_date' => $purchaseDate, 'competence_month' => $competence,
            'status' => 'pending', 'settled_at' => null,
            'installment_number' => $series->recurrence === 'installment' ? $offset + 1 : null,
        ]);
    }
}
