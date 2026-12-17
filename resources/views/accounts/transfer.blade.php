@extends('layouts.app')

@section('content')
<div class="card" style="max-width:32rem;">
    <h1>Transfer funds</h1>

    <form method="POST" action="{{ route('accounts.transfer.store') }}" data-transfer-form>
        @csrf

        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key') }}" data-idempotency-key>

        <div class="form-group">
            <label class="form-label" for="from_account_id">From account</label>
            <select class="form-input" id="from_account_id" name="from_account_id" required>
                <option value="">Select an account</option>
                @foreach ($accounts as $account)
                    <option value="{{ $account->id }}" @selected((string) old('from_account_id') === (string) $account->id)>
                        {{ $account->name }} ({{ number_format((float) $account->balance, 2) }})
                    </option>
                @endforeach
            </select>
            @error('from_account_id')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="to_account_id">To account</label>
            <select class="form-input" id="to_account_id" name="to_account_id" required>
                <option value="">Select an account</option>
                @foreach ($accounts as $account)
                    <option value="{{ $account->id }}" @selected((string) old('to_account_id') === (string) $account->id)>
                        {{ $account->name }} ({{ number_format((float) $account->balance, 2) }})
                    </option>
                @endforeach
            </select>
            @error('to_account_id')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="amount">Amount</label>
            <input class="form-input" type="number" step="0.01" min="0.01" id="amount" name="amount" value="{{ old('amount') }}" required>
            @error('amount')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="description">Description</label>
            <input class="form-input" type="text" id="description" name="description" value="{{ old('description') }}">
            @error('description')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        @error('idempotency_key')
            <div class="form-error">{{ $message }}</div>
        @enderror

        <button type="submit" class="btn">Transfer</button>
        <a href="{{ route('accounts.index') }}" class="btn btn--secondary">Cancel</a>
    </form>
</div>
@endsection

@section('scripts')
    @vite('resources/js/account-transfer.js')
@endsection
