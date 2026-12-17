@extends('layouts.app')

@section('content')
<div class="card">
    <h1>Roles &amp; permissions</h1>
    <p class="text-muted">Roles and permissions are seeded by the application (RoleSeeder) and are read-only here.</p>

    <table style="width:100%; border-collapse:collapse; margin-top:1rem;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid #e3e3e0;">
                <th style="padding:0.5rem;">Role</th>
                <th style="padding:0.5rem;">Permissions</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($roles as $role)
                <tr style="border-bottom:1px solid #f0f0ee;">
                    <td style="padding:0.5rem; vertical-align:top;">{{ ucfirst($role->name) }}</td>
                    <td style="padding:0.5rem;">
                        @forelse ($role->permissions as $permission)
                            <span class="text-muted">{{ $permission->name }}</span>@if (! $loop->last), @endif
                        @empty
                            <span class="text-muted">None</span>
                        @endforelse
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
