@extends('layouts.app')
@section('title', 'Register')
@section('content')<h1>Register</h1>
<form method="POST" action="{{ url('/register') }}">
@csrf
<input name="name" value="{{ old('name') }}">
@error('name')<p class="error" id="error-name">{{ $message }}</p>@enderror
<input name="email" value="{{ old('email') }}">
@error('email')<p class="error" id="error-email">{{ $message }}</p>@enderror
@if ($errors->login->has('code'))<p class="error" id="error-login-code">{{ $errors->login->first('code') }}</p>@endif
<button>Register</button>
</form>
<p id="user-count">{{ \MockKit\Laravel\Tests\Fixtures\User::query()->count() }} users</p>
@endsection
