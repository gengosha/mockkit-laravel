<?php

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use MockKit\Laravel\Tests\Fixtures\User;

Route::middleware('web')->group(function () {
    Route::get('/', function () { return view('home'); })->name('home');
    Route::get('/about', function () { return view('about'); })->name('about');
    Route::get('/login', function () { return view('about'); })->name('login');
    Route::get('/mypage', function () { return view('mypage'); })->middleware('auth')->name('mypage');
    Route::get('/flash', function () {
        session()->flash('status', 'Flashed on /flash');

        return view('about');
    });
    Route::get('/side-effects', function () {
        User::query()->create(['name' => 'Created during export', 'email' => 'created@example.com']);
        Mail::raw('Hello', function ($message) { $message->to('someone@example.com'); });

        return view('about');
    });
    Route::get('/go', function () { return redirect()->route('about'); });
    Route::get('/feed.xml', function () {
        return response('<feed><link href="' . url('/about') . '"/></feed>', 200, ['Content-Type' => 'application/xml']);
    });
    Route::get('/notes.txt', function () {
        return response()->stream(function () { echo 'streamed ' . url('/about'); }, 200, ['Content-Type' => 'text/plain']);
    });
    Route::get('/data', function () { return response()->json(['about' => url('/about')]); });
    Route::get('/broken', function () { abort(500); });
    Route::get('/register', function () { return view('register'); });
    Route::post('/register', function () {
        $data = request()->validate(['name' => 'required', 'email' => 'required|email']);
        User::query()->create($data);

        return redirect('/register/done')->with('status', "Welcome, {$data['name']}!");
    });
    Route::get('/register/done', function () { return view('about'); });
    Route::get('/search', function () { return view('search'); });
    Route::get('/back', function () { return back(); });
    Route::get('/request-info', function () {
        return response()->json(['url' => request()->fullUrl(), 'secure' => request()->secure(), 'route' => route('about')]);
    });
});
