<?php

namespace App\Services;

use App\Models\AccountTransaction;
use Carbon\CarbonInterface;

/**
 * The single shared source of Cash Flow figures (POS_DEVELOPMENT_PLAN.md
 * §6.10) — used by the Cash Flow report now, and by the Dashboard once
 * Phase 8 builds it, so the two can never silently compute different
 * numbers for the same period. `AccountOpeningBalance` and `AccountTransfer`
 * rows are deliberately excluded from every figure below and reported
 * separately instead (§0.1) — moving the business's own money between its
 * own accounts, or recording what an account started with, is neither
 * income nor an expense.
 */
class CashFlowCalculator
{
    public function summary(CarbonInterface $from, CarbonInterface $to): array
    {
        $grossSales = $this->sum('Sale', 'in', $from, $to);
        $salesVoidReversals = $this->sum('SaleVoidReversal', 'out', $from, $to);
        $grossPurchases = $this->sum('Purchase', 'out', $from, $to);
        $purchaseVoidReversals = $this->sum('PurchaseVoidReversal', 'in', $from, $to);

        $netSalesIncome = $grossSales - $salesVoidReversals;
        $netPurchaseExpense = $grossPurchases - $purchaseVoidReversals;

        return [
            'gross_sales' => $grossSales,
            'sales_void_reversals' => $salesVoidReversals,
            'net_sales_income' => $netSalesIncome,
            'gross_purchases' => $grossPurchases,
            'purchase_void_reversals' => $purchaseVoidReversals,
            'net_purchase_expense' => $netPurchaseExpense,
            'net_operating_cash_flow' => $netSalesIncome - $netPurchaseExpense,
            'starting_balances' => $this->sum('AccountOpeningBalance', 'in', $from, $to),
            'internal_transfers' => $this->sum('AccountTransfer', 'in', $from, $to),
        ];
    }

    private function sum(string $referenceType, string $type, CarbonInterface $from, CarbonInterface $to): float
    {
        return (float) AccountTransaction::where('reference_type', $referenceType)
            ->where('type', $type)
            ->whereBetween('transaction_date', [$from->toDateString(), $to->toDateString()])
            ->sum('amount');
    }
}
