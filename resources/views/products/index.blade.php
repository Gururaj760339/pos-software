@extends('layouts.app')

@section('content')
<div class="card">
    <div style="display:flex; align-items:center; justify-content:space-between;">
        <h1>Products</h1>
        <div>
            @can('viewAny', App\Models\Product::class)
                <a href="{{ route('products.barcode-labels.batch') }}" class="btn btn--secondary" target="_blank">Print all barcodes</a>
            @endcan
            @can('create', App\Models\Product::class)
                <a href="{{ route('products.create') }}" class="btn">New product</a>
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
                <th style="padding:0.5rem;">SKU</th>
                <th style="padding:0.5rem;">Barcode</th>
                <th style="padding:0.5rem;">Category</th>
                <th style="padding:0.5rem;">Stock</th>
                <th style="padding:0.5rem;">Price</th>
                <th style="padding:0.5rem;">Status</th>
                <th style="padding:0.5rem;"></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($products as $product)
                <tr style="border-bottom:1px solid #f0f0ee;">
                    <td style="padding:0.5rem;">{{ $product->name }}</td>
                    <td style="padding:0.5rem;">{{ $product->sku }}</td>
                    <td style="padding:0.5rem;">{{ $product->barcode }}</td>
                    <td style="padding:0.5rem;">{{ $product->category?->name ?? '—' }}</td>
                    <td style="padding:0.5rem;">{{ $product->current_stock }} {{ $product->unit }}</td>
                    <td style="padding:0.5rem;">{{ number_format((float) $product->selling_price, 2) }}</td>
                    <td style="padding:0.5rem;">
                        @if ($product->trashed())
                            <span class="form-error">Deactivated</span>
                        @else
                            Active
                        @endif
                    </td>
                    <td style="padding:0.5rem; text-align:right;">
                        @can('view', $product)
                            <a href="{{ route('products.barcode-label', $product) }}" target="_blank">Barcode</a>
                        @endcan

                        @if (! $product->trashed())
                            @can('update', $product)
                                <a href="{{ route('products.edit', $product) }}">Edit</a>
                            @endcan

                            @can('delete', $product)
                                <form method="POST" action="{{ route('products.destroy', $product) }}" style="display:inline"
                                      onsubmit="return confirm('Deactivate {{ $product->name }}?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn--secondary" style="padding:0.125rem 0.5rem;">Deactivate</button>
                                </form>
                            @endcan
                        @else
                            @can('restore', $product)
                                <form method="POST" action="{{ route('products.reactivate', $product) }}" style="display:inline"
                                      onsubmit="return confirm('Reactivate {{ $product->name }}?');">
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
