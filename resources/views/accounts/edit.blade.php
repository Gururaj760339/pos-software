@extends('layouts.app')

@section('content')
<div class="card" style="max-width:32rem;">
    <h1>Edit account</h1>

    <form method="POST" action="{{ route('accounts.update', $account) }}">
        @csrf
        @method('PUT')

        <div class="form-group">
            <label class="form-label" for="name">Name</label>
            <input class="form-input" type="text" id="name" name="name" value="{{ old('name', $account->name) }}" required autofocus>
            @error('name')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="type">Type</label>
            <select class="form-input" id="type" name="type" required>
                @foreach (['cash' => 'Cash', 'bank' => 'Bank', 'mobile_banking' => 'Mobile Banking'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('type', $account->type) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('type')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="account_number">Account number</label>
            <input class="form-input" type="text" id="account_number" name="account_number" value="{{ old('account_number', $account->account_number) }}">
            @error('account_number')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label">Opening balance</label>
            <p>{{ number_format((float) $account->opening_balance, 2) }} <span class="text-muted">(fixed at creation, not editable here)</span></p>
        </div>

        <div class="form-group">
            <label class="form-label">Current balance</label>
            <p>{{ number_format((float) $account->balance, 2) }} <span class="text-muted">(managed via the account ledger, not editable here)</span></p>
        </div>

        <button type="submit" class="btn">Save changes</button>
        <a href="{{ route('accounts.index') }}" class="btn btn--secondary">Cancel</a>
    </form>
</div>
@endsection
