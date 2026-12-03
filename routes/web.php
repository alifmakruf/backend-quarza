<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'ok' => true,
        'service' => 'QUARZA POS & Sales Backend API',
        'health' => '/api/health',
        'api' => '/api',
    ]);
});
