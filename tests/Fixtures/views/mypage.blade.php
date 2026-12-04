@extends('layouts.app')
@section('title', 'My page')
@section('content')<h1 id="email">{{ auth()->user()->email }}</h1>@endsection
