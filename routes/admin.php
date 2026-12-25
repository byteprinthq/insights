<?php

use Illuminate\Support\Facades\Route;
use Insights\AdminController;

// /api/admin/extensions/insights, administrators only.
Route::get('/', [AdminController::class, 'index']);
Route::get('/nodes/{node:id}', [AdminController::class, 'node'])->whereNumber('node');
Route::get('/busiest', [AdminController::class, 'busiest']);
Route::get('/sizes', [AdminController::class, 'sizes']);
Route::get('/download/{what}', [AdminController::class, 'download'])->whereIn('what', ['servers', 'nodes', 'sizes']);
