<!doctype html>
<html>
<head>
<title>@yield('title')</title>
<link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<nav>
<a id="home-link" href="{{ route('home') }}">Home</a>
<a id="about-link" href="{{ route('about') }}">About</a>
<a id="mypage-link" href="{{ url('/mypage') }}">My page</a>
<span id="whoami">@auth{{ auth()->user()->name }}@else guest @endauth</span>
</nav>
@if (session('status'))<p id="status">{{ session('status') }}</p>@endif
@yield('content')
<script>window.app = @json(['about' => url('/about'), 'root' => url('/')]);</script>
</body>
</html>
