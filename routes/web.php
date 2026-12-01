<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () { return view('home'); })->name('home');

// Human-readable API guide with an in-browser tester. The generated OpenAPI reference
// is served by Scramble at /docs/api (UI) and /docs/api.json (spec).
Route::get('/endpoints', [\App\Http\Controllers\ApiDocsController::class, 'index'])->name('endpoints');
Route::get('/endpoints/{slug}', [\App\Http\Controllers\ApiDocsController::class, 'show'])->name('endpoints.show');

// Plain downloads mirroring the idgames layout, e.g. /download/zips/doom2/megawads/scythe.zip
Route::get('/download/zips/{path}', [\App\Http\Controllers\DownloadController::class, 'zip'])->where('path', '.+')->name('download.zip');
Route::get('/download/wads/{path}', [\App\Http\Controllers\DownloadController::class, 'wad'])->where('path', '.+')->name('download.wad');

Route::get('/wad', [\App\Http\Controllers\WadController::class, 'index'])->name('wad.index');
Route::get('/wad/{id}', [\App\Http\Controllers\WadController::class, 'show'])->name('wad.show');
Route::get('/wad/{id}/update-demos', [\App\Http\Controllers\WadController::class, 'updateDemos'])->name('wad.update-demos');

Route::prefix('admin/commands')->name('admin.commands.')->group(function () {
    Route::get('/', [\App\Http\Controllers\CommandRunController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\CommandRunController::class, 'store'])->name('store');
    Route::get('/{run}', [\App\Http\Controllers\CommandRunController::class, 'show'])->name('show');
    Route::get('/{run}/output', [\App\Http\Controllers\CommandRunController::class, 'output'])->name('output');
    Route::post('/{run}/cancel', [\App\Http\Controllers\CommandRunController::class, 'cancel'])->name('cancel');
    Route::post('/{run}/kill', [\App\Http\Controllers\CommandRunController::class, 'kill'])->name('kill');
});
