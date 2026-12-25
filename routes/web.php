<?php

use App\Http\Controllers\AnswerController;
use Illuminate\Support\Facades\Route;

Route::middleware('signed')->group(function () {
    Route::get('/offers/{offer}/answer', [AnswerController::class, 'show'])->name('offers.answer');
    Route::post('/offers/{offer}/answer', [AnswerController::class, 'store']);
});
