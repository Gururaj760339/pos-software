@extends('layouts.app')

@section('content')
<div class="card" style="max-width:40rem;">
    <h1>New product</h1>

    <form method="POST" action="{{ route('products.store') }}" enctype="multipart/form-data">
        @csrf

        <div class="form-group">
            <label class="form-label" for="name">Name</label>
            <input class="form-input" type="text" id="name" name="name" value="{{ old('name') }}" required autofocus>
            @error('name')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="category_id">Category</label>
            <select class="form-input" id="category_id" name="category_id">
                <option value="">None</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
            @error('category_id')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="sku">SKU</label>
            <input class="form-input" type="text" id="sku" name="sku" value="{{ old('sku') }}" required>
            @error('sku')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="barcode">Barcode (leave blank to auto-generate)</label>
            <input class="form-input" type="text" id="barcode" name="barcode" value="{{ old('barcode') }}">
            @error('barcode')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="unit">Unit</label>
            <input class="form-input" type="text" id="unit" name="unit" value="{{ old('unit') }}" placeholder="pcs, kg, box..." required>
            @error('unit')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="cost_price">Cost price</label>
            <input class="form-input" type="number" step="0.01" min="0" id="cost_price" name="cost_price" value="{{ old('cost_price') }}" required>
            @error('cost_price')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="selling_price">Selling price</label>
            <input class="form-input" type="number" step="0.01" min="0" id="selling_price" name="selling_price" value="{{ old('selling_price') }}" required>
            @error('selling_price')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="tax_rate">Tax rate (%)</label>
            <input class="form-input" type="number" step="0.01" min="0" max="100" id="tax_rate" name="tax_rate" value="{{ old('tax_rate') }}">
            @error('tax_rate')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="reorder_level">Reorder level</label>
            <input class="form-input" type="number" step="0.001" min="0" id="reorder_level" name="reorder_level" value="{{ old('reorder_level') }}">
            @error('reorder_level')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="initial_stock">Opening stock</label>
            <input class="form-input" type="number" step="0.001" min="0" id="initial_stock" name="initial_stock" value="{{ old('initial_stock') }}">
            <p class="text-muted">Recorded once as an opening stock ledger entry. Cannot be changed later.</p>
            @error('initial_stock')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="description">Description</label>
            <textarea class="form-input" id="description" name="description">{{ old('description') }}</textarea>
            @error('description')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="image">Image</label>
            <input class="form-input" type="file" id="image" name="image" accept="image/png,image/jpeg,image/webp" data-image-preview>
            <img data-image-preview-target style="display:none; max-width:8rem; margin-top:0.5rem;" alt="Preview">
            @error('image')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn">Create product</button>
        <a href="{{ route('products.index') }}" class="btn btn--secondary">Cancel</a>
    </form>
</div>
@endsection

@section('scripts')
    @vite('resources/js/product-form.js')
@endsection
