<?php

use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified', 'onboarding'])->name('dashboard');

Route::get('/chat', function () {
    return view('chat');
})->middleware(['auth', 'verified', 'onboarding'])->name('chat');

Route::get('/skills', function () {
    return view('skills');
})->middleware(['auth', 'verified', 'onboarding'])->name('skills');

Route::middleware(['auth', 'verified', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/departments', function () {
        return view('admin.departments');
    })->name('departments');

    Route::get('/agents', function () {
        return view('admin.agents');
    })->name('agents');

    Route::get('/api-keys', function () {
        return view('admin.api-keys');
    })->name('api-keys');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/onboarding', [OnboardingController::class, 'index'])->name('onboarding.index');
    Route::post('/onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');
    Route::get('/onboarding/models', [OnboardingController::class, 'showModels'])->name('onboarding.models');
    Route::post('/onboarding/models', [OnboardingController::class, 'models'])->name('onboarding.models.check');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
