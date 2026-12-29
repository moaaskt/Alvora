<?php

use App\Livewire\Auth\AcceptInvitation;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\RegisterIndependentInstructor;
use App\Livewire\Auth\RegisterStudent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/cadastro', RegisterStudent::class)->middleware('throttle:10,1')->name('register');
    Route::get('/instrutores/cadastro', RegisterIndependentInstructor::class)->middleware('throttle:10,1')->name('instructors.register');
    Route::get('/convite/{token}', AcceptInvitation::class)->name('invitations.accept');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
