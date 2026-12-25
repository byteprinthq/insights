<?php

use Illuminate\Support\Facades\Route;
use Insights\ServerController;

// /api/client/servers/{server}/extensions/insights. The panel lets every person of a server through: each action checks its own right.
Route::get('/', [ServerController::class, 'show']);
Route::get('/box', [ServerController::class, 'box']);
