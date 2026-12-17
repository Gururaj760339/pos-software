@extends('layouts.app')

@section('content')
<div class="card" style="max-width:32rem;">
    <h1>New category</h1>

    <form method="POST" action="{{ route('categories.store') }}">
        @csrf

        <div class="form-group">
            <label class="form-label" for="name">Name</label>
            <input class="form-input" type="text" id="name" name="name" value="{{ old('name') }}" required autofocus>
            @error('name')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn">Create category</button>
        <a href="{{ route('categories.index') }}" class="btn btn--secondary">Cancel</a>
    </form>
</div>
@endsection
