<?php

use App\Http\Controllers\AnswerController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\TechnicianController;
use App\Http\Middleware\OfficeOrDemo;
use App\Livewire\Board;
use Illuminate\Support\Facades\Route;

// Technicians have no account. The signed link in their message is all they need.
Route::middleware('signed')->group(function () {
    Route::get('/offers/{offer}/answer', [AnswerController::class, 'show'])->name('offers.answer');
    Route::post('/offers/{offer}/answer', [AnswerController::class, 'store']);
});

Route::middleware('guest')->group(function () {
    Route::view('/login', 'login')->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
});

Route::middleware(OfficeOrDemo::class)->group(function () {
    Route::get('/', Board::class);
    Route::get('/days/{day}', Board::class)->name('board');
    Route::get('/requests/{repairRequest}', [RequestController::class, 'show'])->whereNumber('repairRequest')->name('request');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::post('/requests/{repairRequest}/cancel', [RequestController::class, 'cancel'])->name('request.cancel');
    Route::post('/requests/{repairRequest}/again', [RequestController::class, 'again'])->name('request.again');
    Route::get('/technicians', [TechnicianController::class, 'index'])->name('technicians');
    Route::post('/technicians', [TechnicianController::class, 'store'])->name('technicians.store');
    Route::put('/technicians/{technician}', [TechnicianController::class, 'update'])->name('technicians.update');
    Route::post('/technicians/{technician}/working', [TechnicianController::class, 'working'])->name('technicians.working');
});
