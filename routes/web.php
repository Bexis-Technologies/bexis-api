<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Routes for the Filament admin panel and any other web-facing pages.
|
*/

Route::get('/health', fn () => ['status' => 'ok', 'timestamp' => now()->toIso8601String()]);

Route::get('/debug-admin', function () {
    $user = \App\Domain\Identity\Models\User::where('email', 'hello.bexis@gmail.com')->first();
    if (! $user) return response()->json(['error' => 'no user found']);
    return response()->json([
        'email' => $user->email,
        'has_password' => ! empty($user->password),
        'password_starts_with' => substr($user->password, 0, 7),
        'password_length' => strlen($user->password),
        'check' => \Illuminate\Support\Facades\Hash::check('bexis-admin-2026', $user->password),
        'roles' => $user->getRoleNames()->toArray(),
    ]);
});
