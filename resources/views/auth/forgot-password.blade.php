@extends('layouts.app')

@section('content')
<div class="auth-shell">
    <div class="auth-shell__panel">
        <div class="card">
            <h1>Forgot password</h1>
            <p class="text-muted">Enter your email and we will send you a password reset link.</p>

            @if (session('status'))
                <div class="alert alert--success">{{ session('status') }}</div>
            @endif

            <form method="POST" action="{{ route('password.email') }}">
                @csrf

                <div class="form-group">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-input" type="email" id="email" name="email" value="{{ old('email') }}" required autofocus>
                    @error('email')
                        <div class="form-error">{{ $message }}</div>
                    @enderror
                </div>

                <button type="submit" class="btn btn--block">Send password reset link</button>
            </form>

            <p class="text-muted" style="margin-top:1rem;">
                <a href="{{ route('login') }}">Back to log in</a>
            </p>
        </div>
    </div>
</div>
@endsection
