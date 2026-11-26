<?php

use App\Http\Controllers\StudentAlertController;
use App\Http\Controllers\StudentInterventionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('auth')->group(function () {
    Route::get('/students/{student}/interventions', [StudentInterventionController::class, 'index'])
        ->name('students.interventions.index');
    Route::post('/students/{student}/interventions', [StudentInterventionController::class, 'store'])
        ->name('students.interventions.store');

    Route::get('/student-interventions/{intervention}', [StudentInterventionController::class, 'show'])
        ->name('student-interventions.show');
    Route::post('/student-interventions/{intervention}/start', [StudentInterventionController::class, 'start'])
        ->name('student-interventions.start');
    Route::post('/student-interventions/{intervention}/complete', [StudentInterventionController::class, 'complete'])
        ->name('student-interventions.complete');
    Route::post('/student-interventions/{intervention}/cancel', [StudentInterventionController::class, 'cancel'])
        ->name('student-interventions.cancel');
});

Route::middleware('auth')->prefix('student-alerts')->name('student-alerts.')->group(function () {
    Route::get('/summary', [StudentAlertController::class, 'summary'])->name('summary');
    Route::get('/', [StudentAlertController::class, 'index'])->name('index');
    Route::get('/{alert}', [StudentAlertController::class, 'show'])->name('show');
    Route::post('/{alert}/read', [StudentAlertController::class, 'markRead'])->name('read');
    Route::post('/{alert}/acknowledge', [StudentAlertController::class, 'acknowledge'])->name('acknowledge');
    Route::post('/{alert}/assign', [StudentAlertController::class, 'assign'])->name('assign');
    Route::post('/{alert}/resolve', [StudentAlertController::class, 'resolve'])->name('resolve');
    Route::post('/{alert}/dismiss', [StudentAlertController::class, 'dismiss'])->name('dismiss');
    Route::post('/{alert}/reopen', [StudentAlertController::class, 'reopen'])->name('reopen');
});
