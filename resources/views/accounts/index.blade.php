@extends('layouts.app')

@section('content')
<div class="card">
    <div style="display:flex; align-items:center; justify-content:space-between;">
        <h1>Accounts</h1>
        <div>
            @can('create', App\Models\AccountTransfer::class)
                <a href="{{ route('accounts.transfer.create') }}" class="btn btn--secondary">Transfer funds</a>
            @endcan
            @can('viewAny', App\Models\Account::class)
                <a href="{{ route('accounts.cash-flow') }}" class="btn btn--secondary">Cash flow</a>
            @endcan
            @can('create', App\Models\Account::class)
                <a href="{{ route('accounts.create') }}" class="btn">New account</a>
            @endcan
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert--success">{{ session('status') }}</div>
    @endif

    <table style="width:100%; border-collapse:collapse; margin-top:1rem;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e3e3e0;">
                <th style="padding:0.5rem;">Name</th>
                <th style="padding:0.5rem;">Type</th>
                <th style="padding:0.5rem;">Account number</th>
                <th style="padding:0.5rem;">Balance</th>
                <th style="padding:0.5rem;">Status</th>
                <th style="padding:0.5rem;"></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($accounts as $account)
                <tr style="border-bottom:1px solid #f0f0ee;">
                    <td style="padding:0.5rem;">{{ $account->name }}</td>
                    <td style="padding:0.5rem;">{{ ucfirst(str_replace('_', ' ', $account->type)) }}</td>
                    <td style="padding:0.5rem;">{{ $account->account_number ?? '—' }}</td>
                    <td style="padding:0.5rem;">{{ number_format((float) $account->balance, 2) }}</td>
                    <td style="padding:0.5rem;">
                        @if ($account->trashed())
                            <span class="form-error">Deactivated</span>
                        @else
                            Active
                        @endif
                    </td>
                    <td style="padding:0.5rem; text-align:right;">
                        @if (! $account->trashed())
                            @can('update', $account)
                                <a href="{{ route('accounts.edit', $account) }}">Edit</a>
                            @endcan

                            @can('delete', $account)
                                <form method="POST" action="{{ route('accounts.destroy', $account) }}" style="display:inline"
                                      onsubmit="return confirm('Deactivate {{ $account->name }}?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn--secondary" style="padding:0.125rem 0.5rem;">Deactivate</button>
                                </form>
                            @endcan
                        @else
                            @can('restore', $account)
                                <form method="POST" action="{{ route('accounts.reactivate', $account) }}" style="display:inline"
                                      onsubmit="return confirm('Reactivate {{ $account->name }}?');">
                                    @csrf
                                    <button type="submit" class="btn btn--secondary" style="padding:0.125rem 0.5rem;">Reactivate</button>
                                </form>
                            @endcan
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div style="margin-top:1rem; display:flex; gap:1rem; align-items:center;">
        @if ($accounts->previousPageUrl())
            <a href="{{ $accounts->previousPageUrl() }}">&laquo; Previous</a>
        @endif
        <span class="text-muted">Page {{ $accounts->currentPage() }} of {{ $accounts->lastPage() }}</span>
        @if ($accounts->nextPageUrl())
            <a href="{{ $accounts->nextPageUrl() }}">Next &raquo;</a>
        @endif
    </div>
</div>
@endsection
