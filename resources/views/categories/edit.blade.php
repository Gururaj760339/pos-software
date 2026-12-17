@extends('layouts.app')

@section('content')
<div class="card" style="max-width:32rem;">
    <h1>Edit category</h1>

    <form method="POST" action="{{ route('categories.update', $category) }}">
        @csrf
        @method('PUT')

        <div class="form-group">
            <label class="form-label" for="name">Name</label>
            <input class="form-input" type="text" id="name" name="name" value="{{ old('name', $category->name) }}" required autofocus>
            @error('name')
                <div class="form-error">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn">Save changes</button>
        <a href="{{ route('categories.index') }}" class="btn btn--secondary">Cancel</a>
    </form>
</div>
@endsection
