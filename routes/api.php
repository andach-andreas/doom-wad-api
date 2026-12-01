<?php

use App\Http\Controllers\Api\WadController;
use App\Http\Controllers\Api\ZipController;
use Illuminate\Support\Facades\Route;

// Full idgames paths, so the same name in different directories is never ambiguous:
//   /api/v1/zip/doom2/megawads/scythe.zip
//   /api/v1/wad/doom2/megawads/scythe/SCYTHE.WAD
// Downloads are plain web URLs (see routes/web.php: /download/...).
Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/zip/{path}', [ZipController::class, 'show'])->where('path', '.+')->name('zip');
    Route::get('/wad/{path}', [WadController::class, 'show'])->where('path', '.+')->name('wad');
});
