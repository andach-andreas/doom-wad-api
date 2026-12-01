<?php

namespace App\Http\Controllers;

use App\Support\Idgames;
use Illuminate\Support\Facades\Storage;

/**
 * Plain HTTP downloads that mirror the idgames layout:
 *   /download/zips/doom2/megawads/scythe.zip
 *   /download/wads/doom2/megawads/scythe/SCYTHE.WAD
 */
class DownloadController extends Controller
{
    public function zip(string $path)
    {
        $path = trim($path, '/');

        // Only a .zip directly inside a known idgames directory (never a .part file).
        abort_unless(
            $this->isSafe($path, 'zip')
            && in_array(dirname($path), Idgames::directories(), true)
            && Storage::disk('zips')->exists($path),
            404,
        );

        return Storage::disk('zips')->download($path, basename($path));
    }

    public function wad(string $path)
    {
        $path = trim($path, '/');
        [$folder] = Idgames::extractionSource($path) ?? [null];

        // Only a .wad inside an extracted zip's folder (never one still being extracted).
        abort_unless(
            $this->isSafe($path, 'wad')
            && $folder !== null
            && strlen($path) > strlen($folder) + 1
            && !str_contains($path, '.__partial/')
            && Storage::disk('wads')->exists($path),
            404,
        );

        return Storage::disk('wads')->download($path, basename($path));
    }

    private function isSafe(string $path, string $extension): bool
    {
        return !str_contains($path, '\\')
            && !in_array('..', explode('/', $path), true)
            && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === $extension;
    }
}
