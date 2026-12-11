<?php

namespace App\Services;

use App\Models\FinancialAccount;
use Carbon\Carbon;

class CardBillingCycle
{
    public function dueDate(?FinancialAccount $account, Carbon $purchase): Carbon
    {
        if (! $account || ! $account->billing_cycle_enabled || ! $account->closing_day || ! $account->due_day) {
            return $purchase->copy();
        }

        $closing = $purchase->copy()->startOfMonth();
        $closing->day(min((int) $account->closing_day, $closing->daysInMonth));
        if ($purchase->copy()->startOfDay()->gt($closing)) {
            $closing->startOfMonth()->addMonth();
            $closing->day(min((int) $account->closing_day, $closing->daysInMonth));
        }
        $due = $closing->copy()->startOfMonth();
        $due->day(min((int) $account->due_day, $due->daysInMonth));
        if ($due->lte($closing)) {
            $due->startOfMonth()->addMonth();
            $due->day(min((int) $account->due_day, $due->daysInMonth));
        }

        return $due;
    }
}
