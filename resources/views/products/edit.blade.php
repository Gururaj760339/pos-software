@extends('layouts.app')

@section('content')
<div class="card" style="max-width:40rem;">
    <h1>Edit product</h1>

    @php $locked = $product->hasStockHistory(); @endphp

    <form method="POST" action="{{ route('products.update', $product) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="form-group">
            <label class="form-label" for="name">Name</label>
            <input class="form-input" type="text" id="name" name="name" value="{{ old('name', $product->name) }}" required autofocus>
            @error('name')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="category_id">Category</label>
            <select class="form-input" id="category_id" name="category_id">
                <option value="">None</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('category_id', $product->category_id) === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
            @error('category_id')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="sku">SKU</label>
            <input class="form-input" type="text" id="sku" name="sku" value="{{ old('sku', $product->sku) }}" required>
            @error('sku')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="barcode">Barcode</label>
            <input class="form-input" type="text" id="barcode" name="barcode" value="{{ old('barcode', $product->barcode) }}" required>
            @error('barcode')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="unit">Unit</label>
            <input class="form-input" type="text" id="unit" name="unit" value="{{ old('unit', $product->unit) }}" required @disabled($locked)>
            @if ($locked)
                <input type="hidden" name="unit" value="{{ $product->unit }}">
                <p class="text-muted">Unit is locked because stock movements already exist for this product.</p>
            @endif
            @error('unit')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="cost_price">Cost price</label>
            <input class="form-input" type="number" step="0.01" min="0" id="cost_price" name="cost_price" value="{{ old('cost_price', $product->cost_price) }}" required>
            @error('cost_price')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="selling_price">Selling price</label>
            <input class="form-input" type="number" step="0.01" min="0" id="selling_price" name="selling_price" value="{{ old('selling_price', $product->selling_price) }}" required>
            @error('selling_price')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="tax_rate">Tax rate (%)</label>
            <input class="form-input" type="number" step="0.01" min="0" max="100" id="tax_rate" name="tax_rate" value="{{ old('tax_rate', $product->tax_rate) }}">
            @error('tax_rate')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="reorder_level">Reorder level</label>
            <input class="form-input" type="number" step="0.001" min="0" id="reorder_level" name="reorder_level" value="{{ old('reorder_level', $product->reorder_level) }}">
            @error('reorder_level')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label">Current stock</label>
            <p>{{ $product->current_stock }} {{ $product->unit }} <span class="text-muted">(managed via stock movements, not editable here)</span></p>
        </div>

        <div class="form-group">
            <label class="form-label" for="description">Description</label>
            <textarea class="form-input" id="description" name="description">{{ old('description', $product->description) }}</textarea>
            @error('description')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="image">Image</label>
            @if ($product->image_path)
                <div>
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($product->image_path) }}" style="max-width:8rem; margin-bottom:0.5rem;" alt="{{ $product->name }}">
                </div>
            @endif
            <input class="form-input" type="file" id="image" name="image" accept="image/png,image/jpeg,image/webp" data-image-preview>
            <img data-image-preview-target style="display:none; max-width:8rem; margin-top:0.5rem;" alt="Preview">
            @error('image')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn">Save changes</button>
        <a href="{{ route('products.index') }}" class="btn btn--secondary">Cancel</a>
    </form>
</div>
@endsection

@section('scripts')
    @vite('resources/js/product-form.js')
@endsection
