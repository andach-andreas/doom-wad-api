<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Wad */
class WadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $downloadUrl = $this->downloadUrl();

        return [
            /** Full path: zip path without ".zip", then the path inside the zip. The WAD's identifier. */
            'path' => $this->fullPath(),
            /** Path of the zip this WAD came from. Only on the WAD endpoint. */
            'zip' => $this->whenLoaded('zip', fn () => $this->zip?->zipPath()),
            'filename' => $this->path_in_zip ? basename($this->path_in_zip) : $this->filename_with_extension,
            'path_in_zip' => $this->path_in_zip,
            /**
             * Whether analysis picked this as its zip's primary WAD: the one named after the zip, else its only
             * WAD, else the one with clearly the most maps. Requesting a WAD by bare name uses only the first two rules.
             */
            'is_primary' => (bool) $this->is_primary,
            /** WAD size in bytes. */
            'size' => $this->size,
            /** MD5 of the .wad file. */
            'md5' => $this->md5,
            /** SHA-1 of the .wad file. */
            'sha1' => $this->sha1,
            'iwad' => $this->iwad ?: null,
            /** Doom compatibility level, when detected. */
            'complevel' => $this->complevel,
            'maps_count' => $this->maps_count,
            /** Whether the extracted .wad is on this server right now. */
            'available' => $downloadUrl !== null,
            /** Direct download, null when not available. */
            'download_url' => $downloadUrl,
            'api_url' => $this->apiUrl(),
            'maps' => MapResource::collection($this->whenLoaded('maps')),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
