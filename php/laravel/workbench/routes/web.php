<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Workbench\App\Models\User;

Route::middleware('web')->group(function () {
    Route::view('/', 'workbench::home')->name('workbench.home');
    Route::view('/orders', 'workbench::orders')->name('workbench.orders');

    // 直接登入假管理員（有回報權限）。只存在於範例站。
    Route::get('/login-as-admin', function () {
        Auth::login(User::query()->firstOrCreate(
            ['email' => 'admin@example.test'],
            ['name' => '王小明', 'is_admin' => true],
        ));
        request()->session()->regenerate();

        return redirect('/');
    });

    // 一般會員（沒有回報權限）：頁面上不會出現 widget，API 也會回 403。
    Route::get('/login-as-member', function () {
        Auth::login(User::query()->firstOrCreate(
            ['email' => 'member@example.test'],
            ['name' => '一般會員', 'is_admin' => false],
        ));
        request()->session()->regenerate();

        return redirect('/');
    });

    Route::get('/logout', function () {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect('/');
    });
});
