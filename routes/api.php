<?php

use App\Http\Controllers\NewsAutomationController;
use App\Http\Controllers\NewsController;
use App\Http\Middleware\AuthorizeNewsAutomation;
use Illuminate\Support\Facades\Route;

Route::post('/v1/news/ingest', [NewsController::class, 'ingest'])->middleware('throttle:30,1');

Route::prefix('/v1/news/automation')->middleware(['throttle:60,1,news-automation', AuthorizeNewsAutomation::class])->group(function () {
    Route::get('/configuration', [NewsAutomationController::class, 'configuration']);
    Route::post('/locations', [NewsAutomationController::class, 'locations']);
    Route::post('/runs', [NewsAutomationController::class, 'claim']);
    Route::post('/runs/{run}/duplicates', [NewsAutomationController::class, 'duplicates'])->whereUuid('run');
    Route::post('/runs/{run}/articles', [NewsAutomationController::class, 'submit'])->whereUuid('run');
    Route::put('/runs/{run}/receipt', [NewsAutomationController::class, 'finish'])->whereUuid('run');
});
