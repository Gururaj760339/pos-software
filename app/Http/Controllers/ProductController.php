<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Services\Barcode\BarcodeGeneratorInterface;
use App\Services\ProductService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $products,
        private readonly BarcodeGeneratorInterface $barcodeGenerator,
    ) {
    }

    public function index(): View
    {
        $this->authorize('viewAny', Product::class);

        $products = Product::with('category')
            ->orderBy('name')
            ->paginate(15);

        return view('products.index', compact('products'));
    }

    public function create(): View
    {
        $this->authorize('create', Product::class);

        $categories = Category::orderBy('name')->get();

        return view('products.create', compact('categories'));
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $this->products->create($request->validated(), $request->file('image'));

        return redirect()->route('products.index')->with('status', 'Product created.');
    }

    public function edit(Product $product): View
    {
        $this->authorize('update', $product);

        $categories = Category::orderBy('name')->get();

        return view('products.edit', compact('product', 'categories'));
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $this->products->update($product, $request->validated(), $request->file('image'));

        return redirect()->route('products.index')->with('status', 'Product updated.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->authorize('delete', $product);

        $this->products->deactivate($product);

        return redirect()->route('products.index')->with('status', 'Product deactivated.');
    }

    public function reactivate(Product $product): RedirectResponse
    {
        $this->authorize('restore', $product);

        $this->products->reactivate($product);

        return redirect()->route('products.index')->with('status', 'Product reactivated.');
    }

    public function barcodeLabel(Product $product): Response
    {
        $this->authorize('view', $product);

        $labels = [[
            'barcode' => $product->barcode,
            'name' => $product->name,
            'image' => $this->barcodeGenerator->renderPngBase64($product->barcode),
        ]];

        $pdf = Pdf::loadView('products.barcode-labels', compact('labels'));

        return $pdf->stream("barcode-{$product->sku}.pdf");
    }

    public function barcodeLabelsBatch(): Response
    {
        $this->authorize('viewAny', Product::class);

        $products = Product::where('is_active', true)->orderBy('name')->get();

        $labels = $products->map(fn (Product $product) => [
            'barcode' => $product->barcode,
            'name' => $product->name,
            'image' => $this->barcodeGenerator->renderPngBase64($product->barcode),
        ])->all();

        $pdf = Pdf::loadView('products.barcode-labels', compact('labels'));

        return $pdf->stream('barcode-labels.pdf');
    }
}
