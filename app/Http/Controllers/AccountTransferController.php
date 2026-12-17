<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountTransferRequest;
use App\Models\Account;
use App\Models\AccountTransfer;
use App\Services\AccountTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AccountTransferController extends Controller
{
    public function __construct(private readonly AccountTransferService $transfers)
    {
    }

    public function create(): View
    {
        $this->authorize('create', AccountTransfer::class);

        $accounts = Account::where('is_active', true)->orderBy('name')->get();

        return view('accounts.transfer', compact('accounts'));
    }

    public function store(AccountTransferRequest $request): RedirectResponse
    {
        $this->transfers->transfer($request->validated());

        return redirect()->route('accounts.index')->with('status', 'Transfer completed.');
    }
}
