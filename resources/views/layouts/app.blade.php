<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? config('app.name', 'POS Software') }}</title>

        @vite(['resources/css/base.css', 'resources/css/layout.css', 'resources/css/components.css', 'resources/js/app.js'])
    </head>
    <body>
        <div class="page">
            <header class="page__header">
                <div class="page__header-inner">
                    <strong>{{ config('app.name', 'POS Software') }}</strong>
                    <nav>
                        @auth
                            <a href="{{ route('dashboard') }}">Dashboard</a>
                            @can('viewAny', App\Models\User::class)
                                <a href="{{ route('users.index') }}">Users</a>
                            @endcan
                            @can('manage-roles')
                                <a href="{{ route('roles.index') }}">Roles</a>
                            @endcan
                            @can('viewAny', App\Models\Product::class)
                                <a href="{{ route('products.index') }}">Products</a>
                            @endcan
                            @can('viewAny', App\Models\StockAdjustment::class)
                                <a href="{{ route('stock.index') }}">Stock</a>
                            @endcan
                            @can('viewAny', App\Models\Category::class)
                                <a href="{{ route('categories.index') }}">Categories</a>
                            @endcan
                            @can('viewAny', App\Models\Account::class)
                                <a href="{{ route('accounts.index') }}">Accounts</a>
                            @endcan
                            <span class="text-muted">{{ auth()->user()->name }}</span>
                            <form method="POST" action="{{ route('logout') }}" style="display:inline">
                                @csrf
                                <button type="submit" class="btn btn--secondary">Log out</button>
                            </form>
                        @else
                            <a href="{{ route('login') }}">Log in</a>
                        @endauth
                    </nav>
                </div>
            </header>

            <main class="page__main">
                @yield('content')
            </main>
        </div>

        @yield('scripts')
    </body>
</html>
