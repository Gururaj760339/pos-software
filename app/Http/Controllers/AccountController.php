<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAccountRequest;
use App\Http\Requests\UpdateAccountRequest;
use App\Models\Account;
use App\Services\AccountService;
use App\Services\CashFlowCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function __construct(private readonly AccountService $accounts)
    {
    }

    public function index(): View
    {
        $this->authorize('viewAny', Account::class);

        $accounts = Account::orderBy('name')->paginate(15);

        return view('accounts.index', compact('accounts'));
    }

    public function create(): View
    {
        $this->authorize('create', Account::class);

        return view('accounts.create');
    }

    public function store(StoreAccountRequest $request): RedirectResponse
    {
        $this->accounts->create($request->validated());

        return redirect()->route('accounts.index')->with('status', 'Account created.');
    }

    public function edit(Account $account): View
    {
        $this->authorize('update', $account);

        return view('accounts.edit', compact('account'));
    }

    public function update(UpdateAccountRequest $request, Account $account): RedirectResponse
    {
        $this->accounts->update($account, $request->validated());

        return redirect()->route('accounts.index')->with('status', 'Account updated.');
    }

    public function destroy(Account $account): RedirectResponse
    {
        $this->authorize('delete', $account);

        $this->accounts->deactivate($account);

        return redirect()->route('accounts.index')->with('status', 'Account deactivated.');
    }

    public function reactivate(Account $account): RedirectResponse
    {
        $this->authorize('restore', $account);

        $this->accounts->reactivate($account);

        return redirect()->route('accounts.index')->with('status', 'Account reactivated.');
    }

    public function cashFlow(Request $request, CashFlowCalculator $calculator): View
    {
        $this->authorize('viewAny', Account::class);

        $from = $request->date('from') ?? now()->startOfMonth();
        $to = $request->date('to') ?? now()->endOfDay();

        $summary = $calculator->summary($from, $to);

        return view('accounts.cash-flow', [
            'summary' => $summary,
            'from' => $from,
            'to' => $to,
        ]);
    }
}
