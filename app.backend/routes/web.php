<?php

use Illuminate\Support\Facades\Route;

// This is an API host. The framework's welcome page advertised the stack and
// its version to anyone who asked; there is nothing here for a browser.
Route::get('/', fn () => response()->json([
    'name' => config('app.name'),
    'api' => url('/api/v1'),
]));
