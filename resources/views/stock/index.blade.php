@extends('layouts.app')

@section('content')
<div class="card">
    <div style="display:flex; align-items:center; justify-content:space-between;">
        <h1>Stock</h1>
        @can('create', App\Models\StockAdjustment::class)
            <a href="{{ route('stock.adjust.create') }}" class="btn">Adjust stock</a>
        @endcan
    </div>

    @if (session('status'))
        <div class="alert alert--success">{{ session('status') }}</div>
    @endif

    <form method="GET" action="{{ route('stock.index') }}" style="display:flex; gap:0.5rem; flex-wrap:wrap; align-items:flex-end; margin-top:1rem;">
        <div>
            <label class="form-label" for="search">Search</label>
            <input class="form-input" type="search" id="search" name="search" value="{{ $search }}" placeholder="Name, SKU or barcode">
        </div>
        <div>
            <label class="form-label" for="category_id">Category</label>
            <select class="form-input" id="category_id" name="category_id">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="status">Stock status</label>
            <select class="form-input" id="status" name="status">
                @foreach (['all' => 'All', 'low' => 'Low stock', 'out' => 'Out of stock'] as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn--secondary">Filter</button>
        <a href="{{ route('stock.index') }}">Reset</a>
    </form>

    <table style="width:100%; border-collapse:collapse; margin-top:1rem;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e3e3e0;">
                <th style="padding:0.5rem;">Product</th>
                <th style="padding:0.5rem;">SKU</th>
                <th style="padding:0.5rem;">Category</th>
                <th style="padding:0.5rem; text-align:right;">In stock</th>
                <th style="padding:0.5rem; text-align:right;">Reorder level</th>
                <th style="padding:0.5rem;">Status</th>
                <th style="padding:0.5rem;"></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($products as $product)
                @php($stockStatus = $product->stockStatus())
                <tr style="border-bottom:1px solid #f0f0ee;">
                    <td style="padding:0.5rem;">{{ $product->name }}</td>
                    <td style="padding:0.5rem;">{{ $product->sku }}</td>
                    <td style="padding:0.5rem;">{{ $product->category?->name ?? '—' }}</td>
                    <td style="padding:0.5rem; text-align:right;">{{ $product->current_stock }} {{ $product->unit }}</td>
                    <td style="padding:0.5rem; text-align:right;">{{ $product->reorder_level }}</td>
                    <td style="padding:0.5rem;">
                        @if ($stockStatus === 'out')
                            <span class="form-error">Out of stock</span>
                        @elseif ($stockStatus === 'low')
                            <span class="form-error">Low stock</span>
                        @else
                            In stock
                        @endif
                    </td>
                    <td style="padding:0.5rem; text-align:right;">
                        <a href="{{ route('stock.history', $product) }}">History</a>
                        @can('create', App\Models\StockAdjustment::class)
                            <a href="{{ route('stock.adjust.create', ['product_id' => $product->id]) }}">Adjust</a>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" style="padding:0.5rem;" class="text-muted">No products match these filters.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div style="margin-top:1rem; display:flex; gap:1rem; align-items:center;">
        @if ($products->previousPageUrl())
            <a href="{{ $products->previousPageUrl() }}">&laquo; Previous</a>
        @endif
        <span class="text-muted">Page {{ $products->currentPage() }} of {{ $products->lastPage() }}</span>
        @if ($products->nextPageUrl())
            <a href="{{ $products->nextPageUrl() }}">Next &raquo;</a>
        @endif
    </div>
</div>
@endsection
