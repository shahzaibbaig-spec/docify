<?php

use App\Http\Controllers\PdfEditorController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('home');
})->name('home');

Route::get('/editor', function () {
    return view('editor.index');
})->name('editor');

Route::get('/dashboard', function () {
    return view('dashboard');
})->name('dashboard');

Route::prefix('editor')->name('editor.')->group(function () {
    Route::post('/upload', [PdfEditorController::class, 'upload'])->name('upload');
    Route::post('/session/save', [PdfEditorController::class, 'saveSession'])->name('session.save');
    Route::get('/session/{session}', [PdfEditorController::class, 'getSession'])->name('session.get');
    Route::get('/file/{file}', [PdfEditorController::class, 'show'])->name('file.show');
});

Route::get('/download/{file}', [PdfEditorController::class, 'download'])->name('download');
