@extends('layouts.app')

@section('content')
<div class="card">
    <div style="display:flex; align-items:center; justify-content:space-between;">
        <h1>Users</h1>
        @can('create', App\Models\User::class)
            <a href="{{ route('users.create') }}" class="btn">New user</a>
        @endcan
    </div>

    @if (session('status'))
        <div class="alert alert--success">{{ session('status') }}</div>
    @endif

    <table style="width:100%; border-collapse:collapse; margin-top:1rem;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e3e3e0;">
                <th style="padding:0.5rem;">Name</th>
                <th style="padding:0.5rem;">Email</th>
                <th style="padding:0.5rem;">Role</th>
                <th style="padding:0.5rem;">Status</th>
                <th style="padding:0.5rem;"></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($users as $user)
                <tr style="border-bottom:1px solid #f0f0ee;">
                    <td style="padding:0.5rem;">{{ $user->name }}</td>
                    <td style="padding:0.5rem;">{{ $user->email }}</td>
                    <td style="padding:0.5rem;">{{ $user->getRoleNames()->first() ?? '—' }}</td>
                    <td style="padding:0.5rem;">
                        @if ($user->trashed())
                            <span class="form-error">Deactivated</span>
                        @else
                            Active
                        @endif
                    </td>
                    <td style="padding:0.5rem; text-align:right;">
                        @can('update', $user)
                            <a href="{{ route('users.edit', $user) }}">Edit</a>
                        @endcan

                        @if (! $user->trashed())
                            @can('delete', $user)
                                <form method="POST" action="{{ route('users.destroy', $user) }}" style="display:inline"
                                      onsubmit="return confirm('Deactivate {{ $user->name }}? They will no longer be able to log in.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn--secondary" style="padding:0.125rem 0.5rem;">Deactivate</button>
                                </form>
                            @endcan
                        @else
                            @can('restore', $user)
                                <form method="POST" action="{{ route('users.reactivate', $user) }}" style="display:inline"
                                      onsubmit="return confirm('Reactivate {{ $user->name }}?');">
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
        @if ($users->previousPageUrl())
            <a href="{{ $users->previousPageUrl() }}">&laquo; Previous</a>
        @endif
        <span class="text-muted">Page {{ $users->currentPage() }} of {{ $users->lastPage() }}</span>
        @if ($users->nextPageUrl())
            <a href="{{ $users->nextPageUrl() }}">Next &raquo;</a>
        @endif
    </div>
</div>
@endsection
