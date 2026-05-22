<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'name' => 'Alektra Renewable ERP API',
    'version' => 'v1',
    'status' => 'ok',
]));
