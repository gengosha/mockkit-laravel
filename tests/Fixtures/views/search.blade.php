@extends('layouts.app')
@section('title', 'Search')
@section('content')<h1>Search</h1><p id="query">q={{ request('q') }}</p><p id="mode">mode={{ request()->header('X-Mode', 'normal') }}</p>@endsection
