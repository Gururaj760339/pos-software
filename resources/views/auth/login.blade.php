@extends('layouts.app')

@section('content')
<div class="auth-shell">
    <div class="auth-shell__panel">
        <div class="card">
            <h1>Log in</h1>

            @if (session('status'))
                <div class="alert alert--success">{{ session('status') }}</div>
            @endif

            <form method="POST" action="{{ route('login.store') }}">
                @csrf

                <div class="form-group">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-input" type="email" id="email" name="email" value="{{ old('email') }}" required autofocus>
                    @error('email')
                        <div class="form-error">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <input class="form-input" type="password" id="password" name="password" required>
                    @error('password')
                        <div class="form-error">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label class="form-label" style="display:flex; align-items:center; gap:0.5rem; font-weight:normal;">
                        <input type="checkbox" name="remember"> Remember me
                    </label>
                </div>

                <button type="submit" class="btn btn--block">Log in</button>
            </form>

            <p class="text-muted" style="margin-top:1rem;">
                <a href="{{ route('password.request') }}">Forgot your password?</a>
            </p>
            <p class="text-muted">
                Need an account? Ask an administrator to create one for you.
            </p>
        </div>
    </div>
</div>
@endsection
