@extends('layouts.app')

@section('content')
<div class="card" style="max-width:32rem;">
    <h1>New account</h1>

    <form method="POST" action="{{ route('accounts.store') }}">
        @csrf

        <div class="form-group">
            <label class="form-label" for="name">Name</label>
            <input class="form-input" type="text" id="name" name="name" value="{{ old('name') }}" required autofocus>
            @error('name')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="type">Type</label>
            <select class="form-input" id="type" name="type" required>
                <option value="">Select a type</option>
                @foreach (['cash' => 'Cash', 'bank' => 'Bank', 'mobile_banking' => 'Mobile Banking'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('type')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="account_number">Account number</label>
            <input class="form-input" type="text" id="account_number" name="account_number" value="{{ old('account_number') }}">
            @error('account_number')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="opening_balance">Opening balance</label>
            <input class="form-input" type="number" step="0.01" min="0" id="opening_balance" name="opening_balance" value="{{ old('opening_balance', 0) }}">
            <p class="text-muted">Recorded once as an opening-balance ledger entry. Cannot be changed later.</p>
            @error('opening_balance')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn">Create account</button>
        <a href="{{ route('accounts.index') }}" class="btn btn--secondary">Cancel</a>
    </form>
</div>
@endsection
