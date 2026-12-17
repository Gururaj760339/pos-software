@extends('layouts.app')

@section('content')
<div class="card">
    <h1>Dashboard</h1>
    <p class="text-muted">Welcome, {{ auth()->user()->name }}. This is an empty placeholder shell — the real dashboard is built in Phase 8.</p>
</div>
@endsection
