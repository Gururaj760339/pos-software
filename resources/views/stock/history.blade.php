@extends('layouts.app')

@section('content')
<div class="card">
    <div style="display:flex; align-items:center; justify-content:space-between;">
        <div>
            <h1>Stock history: {{ $product->name }}</h1>
            <p class="text-muted">
                SKU {{ $product->sku }} · Current stock {{ $product->current_stock }} {{ $product->unit }}
                @if ($product->trashed())
                    · <span class="form-error">Deactivated</span>
                @endif
            </p>
        </div>
        <div>
            @if (! $product->trashed())
                @can('create', App\Models\StockAdjustment::class)
                    <a href="{{ route('stock.adjust.create', ['product_id' => $product->id]) }}" class="btn">Adjust stock</a>
                @endcan
            @endif
            <a href="{{ route('stock.index') }}" class="btn btn--secondary">Back to stock</a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert--success">{{ session('status') }}</div>
    @endif

    <table style="width:100%; border-collapse:collapse; margin-top:1rem;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e3e3e0;">
                <th style="padding:0.5rem;">Date</th>
                <th style="padding:0.5rem;">Type</th>
                <th style="padding:0.5rem; text-align:right;">Before</th>
                <th style="padding:0.5rem; text-align:right;">Change</th>
                <th style="padding:0.5rem; text-align:right;">After</th>
                <th style="padding:0.5rem;">Reason</th>
                <th style="padding:0.5rem;">By</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($movements as $movement)
                <tr style="border-bottom:1px solid #f0f0ee;">
                    <td style="padding:0.5rem;">{{ $movement->created_at?->format('Y-m-d H:i') }}</td>
                    <td style="padding:0.5rem;">{{ str_replace('_', ' ', ucfirst($movement->type)) }}</td>
                    <td style="padding:0.5rem; text-align:right;">{{ $movement->quantity_before }}</td>
                    <td style="padding:0.5rem; text-align:right;">{{ str_starts_with((string) $movement->quantity_change, '-') ? '' : '+' }}{{ $movement->quantity_change }}</td>
                    <td style="padding:0.5rem; text-align:right;">{{ $movement->quantity_after }}</td>
                    <td style="padding:0.5rem;">{{ $movement->reason ?? '—' }}</td>
                    <td style="padding:0.5rem;">{{ $movement->user?->name ?? '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" style="padding:0.5rem;" class="text-muted">No stock movements yet.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div style="margin-top:1rem; display:flex; gap:1rem; align-items:center;">
        @if ($movements->previousPageUrl())
            <a href="{{ $movements->previousPageUrl() }}">&laquo; Newer</a>
        @endif
        <span class="text-muted">Page {{ $movements->currentPage() }} of {{ $movements->lastPage() }}</span>
        @if ($movements->nextPageUrl())
            <a href="{{ $movements->nextPageUrl() }}">Older &raquo;</a>
        @endif
    </div>
</div>
@endsection
