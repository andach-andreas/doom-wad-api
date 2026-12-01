<?php

use App\Http\Controllers\Api\WadController;
use App\Http\Controllers\Api\ZipController;
use Illuminate\Support\Facades\Route;

// Each takes a bare name or a full idgames path:
//   /api/v1/zip/scythe            /api/v1/zip/doom2/megawads/scythe.zip
//   /api/v1/wad/scythe            /api/v1/wad/doom2/megawads/scythe/SCYTHE.WAD
// An ambiguous name returns 300 with the candidates' full paths.
// Downloads are plain web URLs (see routes/web.php: /download/...).
Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/zip/{zip}', [ZipController::class, 'show'])->where('zip', '.+')->name('zip');
    Route::get('/wad/{wad}', [WadController::class, 'show'])->where('wad', '.+')->name('wad');
});
