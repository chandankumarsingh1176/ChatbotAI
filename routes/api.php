<?php

use Illuminate\Http\Request;

use App\Http\Controllers\Api\ChatApiController;
use Illuminate\Support\Facades\Route;

Route::match(['get', 'post'], '/chat', [ChatApiController::class, 'handle']);
