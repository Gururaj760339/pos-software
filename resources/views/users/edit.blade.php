@extends('layouts.app')

@section('content')
<div class="card" style="max-width:32rem;">
    <h1>Edit user</h1>

    <form method="POST" action="{{ route('users.update', $user) }}">
        @csrf
        @method('PUT')

        <div class="form-group">
            <label class="form-label" for="name">Name</label>
            <input class="form-input" type="text" id="name" name="name" value="{{ old('name', $user->name) }}" required autofocus>
            @error('name')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="email">Email</label>
            <input class="form-input" type="email" id="email" name="email" value="{{ old('email', $user->email) }}" required>
            @error('email')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="role">Role</label>
            <select class="form-input" id="role" name="role" required>
                @foreach ($roles as $role)
                    <option value="{{ $role->name }}" @selected(old('role', $user->getRoleNames()->first()) === $role->name)>{{ ucfirst($role->name) }}</option>
                @endforeach
            </select>
            @error('role')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="password">New password <span class="text-muted">(leave blank to keep current)</span></label>
            <input class="form-input" type="password" id="password" name="password">
            @error('password')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label class="form-label" for="password_confirmation">Confirm new password</label>
            <input class="form-input" type="password" id="password_confirmation" name="password_confirmation">
        </div>

        <button type="submit" class="btn">Save changes</button>
        <a href="{{ route('users.index') }}" class="btn btn--secondary">Cancel</a>
    </form>
</div>
@endsection
