<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStockAdjustmentRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Services\StockAdjustmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockController extends Controller
{
    public const STATUSES = ['all', 'low', 'out'];

    public function __construct(private readonly StockAdjustmentService $adjustments)
    {
    }

    /**
     * Stock levels are read from the cached products.current_stock, never
     * recomputed ad hoc (§2.2). The low/out boundaries match
     * Product::stockStatus().
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', StockAdjustment::class);

        $search = trim((string) $request->query('search', ''));
        $categoryId = $request->integer('category_id') ?: null;
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'all';

        $products = Product::with('category')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhere('barcode', 'like', $like));
            })
            ->when($categoryId, fn ($query) => $query->where('category_id', $categoryId))
            ->when($status === 'out', fn ($query) => $query->where('current_stock', '<=', 0))
            ->when($status === 'low', fn ($query) => $query->where('current_stock', '>', 0)
                ->whereColumn('current_stock', '<=', 'reorder_level'))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $categories = Category::orderBy('name')->get();

        return view('stock.index', compact('products', 'categories', 'search', 'categoryId', 'status'));
    }

    /**
     * Every movement with its before/after quantities, newest first (§2.2).
     * Deactivated products keep a viewable history.
     */
    public function history(Product $product): View
    {
        $this->authorize('viewAny', StockAdjustment::class);

        $movements = $product->stockMovements()
            ->with('user')
            ->orderByDesc('id')
            ->paginate(25);

        return view('stock.history', compact('product', 'movements'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', StockAdjustment::class);

        $products = Product::where('is_active', true)->orderBy('name')->get();
        $selectedProductId = old('product_id', $request->integer('product_id') ?: null);

        return view('stock.adjust', compact('products', 'selectedProductId'));
    }

    /**
     * The before → after shown afterwards comes from the paired
     * stock_movements row, never from stock_adjustments (§2.7).
     */
    public function store(StoreStockAdjustmentRequest $request): RedirectResponse
    {
        $adjustment = $this->adjustments->adjust($request->validated());
        $movement = $adjustment->stockMovement()->firstOrFail();

        return redirect()
            ->route('stock.history', $adjustment->product_id)
            ->with('status', "Stock adjusted: {$movement->quantity_before} → {$movement->quantity_after}.");
    }
}
