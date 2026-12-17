@extends('layouts.app')

@section('content')
<div class="card">
    <h1>Cash Flow</h1>

    <form method="GET" action="{{ route('accounts.cash-flow') }}" style="display:flex; gap:1rem; align-items:flex-end; margin-bottom:1rem;">
        <div class="form-group" style="margin-bottom:0;">
            <label class="form-label" for="from">From</label>
            <input class="form-input" type="date" id="from" name="from" value="{{ $from->toDateString() }}">
        </div>
        <div class="form-group" style="margin-bottom:0;">
            <label class="form-label" for="to">To</label>
            <input class="form-input" type="date" id="to" name="to" value="{{ $to->toDateString() }}">
        </div>
        <button type="submit" class="btn">Apply</button>
    </form>

    <table style="width:100%; border-collapse:collapse;">
        <tbody>
            <tr style="border-bottom:1px solid #f0f0ee;">
                <td style="padding:0.5rem;">Gross Sales</td>
                <td style="padding:0.5rem; text-align:right;">{{ number_format($summary['gross_sales'], 2) }}</td>
            </tr>
            <tr style="border-bottom:1px solid #f0f0ee;">
                <td style="padding:0.5rem;">Sales Void Reversals</td>
                <td style="padding:0.5rem; text-align:right;">{{ number_format($summary['sales_void_reversals'], 2) }}</td>
            </tr>
            <tr style="border-bottom:1px solid #f0f0ee; font-weight:bold;">
                <td style="padding:0.5rem;">Net Sales Income</td>
                <td style="padding:0.5rem; text-align:right;">{{ number_format($summary['net_sales_income'], 2) }}</td>
            </tr>
            <tr style="border-bottom:1px solid #f0f0ee;">
                <td style="padding:0.5rem;">Gross Purchases</td>
                <td style="padding:0.5rem; text-align:right;">{{ number_format($summary['gross_purchases'], 2) }}</td>
            </tr>
            <tr style="border-bottom:1px solid #f0f0ee;">
                <td style="padding:0.5rem;">Purchase Void Reversals</td>
                <td style="padding:0.5rem; text-align:right;">{{ number_format($summary['purchase_void_reversals'], 2) }}</td>
            </tr>
            <tr style="border-bottom:1px solid #f0f0ee; font-weight:bold;">
                <td style="padding:0.5rem;">Net Purchase Expense</td>
                <td style="padding:0.5rem; text-align:right;">{{ number_format($summary['net_purchase_expense'], 2) }}</td>
            </tr>
            <tr style="border-bottom:2px solid #333; font-weight:bold;">
                <td style="padding:0.5rem;">Net Operating Cash Flow</td>
                <td style="padding:0.5rem; text-align:right;">{{ number_format($summary['net_operating_cash_flow'], 2) }}</td>
            </tr>
        </tbody>
    </table>

    <h2 style="margin-top:1.5rem;">Shown separately (not part of the figures above)</h2>
    <table style="width:100%; border-collapse:collapse;">
        <tbody>
            <tr style="border-bottom:1px solid #f0f0ee;">
                <td style="padding:0.5rem;">Starting Balances</td>
                <td style="padding:0.5rem; text-align:right;">{{ number_format($summary['starting_balances'], 2) }}</td>
            </tr>
            <tr style="border-bottom:1px solid #f0f0ee;">
                <td style="padding:0.5rem;">Internal Transfers</td>
                <td style="padding:0.5rem; text-align:right;">{{ number_format($summary['internal_transfers'], 2) }}</td>
            </tr>
        </tbody>
    </table>
</div>
@endsection
