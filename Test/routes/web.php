<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\VoucherController;

Route::get('/', function () {
    return view('welcome');
});
 
 
// Test routes for race condition simulation
Route::get('/test/no-protection', [VoucherController::class, 'testRaceCondition']);
Route::get('/test/db-lock', function() {
    $controller = new VoucherController();
    return $controller->testRaceCondition('db-lock');
});
Route::get('/test/cache-lock', function() {
    $controller = new VoucherController();
    return $controller->testRaceCondition('cache-lock');
});


