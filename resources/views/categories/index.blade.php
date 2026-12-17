@extends('layouts.app')

@section('content')
<div class="card">
    <div style="display:flex; align-items:center; justify-content:space-between;">
        <h1>Categories</h1>
        @can('create', App\Models\Category::class)
            <a href="{{ route('categories.create') }}" class="btn">New category</a>
        @endcan
    </div>

    @if (session('status'))
        <div class="alert alert--success">{{ session('status') }}</div>
    @endif

    <table style="width:100%; border-collapse:collapse; margin-top:1rem;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e3e3e0;">
                <th style="padding:0.5rem;">Name</th>
                <th style="padding:0.5rem;">Products</th>
                <th style="padding:0.5rem;"></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($categories as $category)
                <tr style="border-bottom:1px solid #f0f0ee;">
                    <td style="padding:0.5rem;">{{ $category->name }}</td>
                    <td style="padding:0.5rem;">{{ $category->products_count }}</td>
                    <td style="padding:0.5rem; text-align:right;">
                        @can('update', $category)
                            <a href="{{ route('categories.edit', $category) }}">Edit</a>
                        @endcan

                        @can('delete', $category)
                            <form method="POST" action="{{ route('categories.destroy', $category) }}" style="display:inline"
                                  onsubmit="return confirm('Delete {{ $category->name }}?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn--secondary" style="padding:0.125rem 0.5rem;">Delete</button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div style="margin-top:1rem; display:flex; gap:1rem; align-items:center;">
        @if ($categories->previousPageUrl())
            <a href="{{ $categories->previousPageUrl() }}">&laquo; Previous</a>
        @endif
        <span class="text-muted">Page {{ $categories->currentPage() }} of {{ $categories->lastPage() }}</span>
        @if ($categories->nextPageUrl())
            <a href="{{ $categories->nextPageUrl() }}">Next &raquo;</a>
        @endif
    </div>
</div>
@endsection
