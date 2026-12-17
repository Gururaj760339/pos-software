@extends('layouts.app')

@section('content')
<div class="card" style="max-width:32rem;">
    <h1>Adjust stock</h1>

    <form method="POST" action="{{ route('stock.adjust.store') }}" data-adjustment-form>
        @csrf

        <div class="form-group">
            <label class="form-label" for="product_id">Product</label>
            <select class="form-input" id="product_id" name="product_id" required data-adjustment-product>
                <option value="">Select a product</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}"
                            data-current-stock="{{ $product->current_stock }}"
                            data-unit="{{ $product->unit }}"
                            @selected((string) $selectedProductId === (string) $product->id)>
                        {{ $product->name }} ({{ $product->sku }}) — {{ $product->current_stock }} {{ $product->unit }}
                    </option>
                @endforeach
            </select>
            @error('product_id')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="type">Adjustment</label>
            <select class="form-input" id="type" name="type" required data-adjustment-type>
                <option value="increase" @selected(old('type', 'increase') === 'increase')>Increase stock</option>
                <option value="decrease" @selected(old('type') === 'decrease')>Decrease stock</option>
            </select>
            @error('type')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="quantity">Quantity</label>
            <input class="form-input" type="text" inputmode="decimal" id="quantity" name="quantity"
                   value="{{ old('quantity') }}" required data-adjustment-quantity>
            @error('quantity')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="reason">Reason</label>
            <input class="form-input" type="text" id="reason" name="reason" maxlength="255"
                   value="{{ old('reason') }}" required placeholder="e.g. Damaged in storage, stock count correction">
            @error('reason')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <p class="text-muted" data-adjustment-preview aria-live="polite"></p>

        <button type="submit" class="btn">Save adjustment</button>
        <a href="{{ route('stock.index') }}" class="btn btn--secondary">Cancel</a>
    </form>
</div>
@endsection

@section('scripts')
    @vite('resources/js/stock-adjustment.js')
@endsection
