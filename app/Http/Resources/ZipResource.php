<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Zip */
class ZipResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $available = $this->isOnServer();

        return [
            /** Full idgames path, e.g. "doom2/megawads/scythe.zip". The zip's identifier. */
            'path' => $this->zipPath(),
            /**
             * Other idgames paths holding a byte-identical copy of this zip (same MD5). Usually empty.
             * @var list<string>
             */
            'also_at' => $this->identicalCopies()->map(fn ($copy) => $copy->zipPath())->values()->all(),
            /** Lowercase name without extension, e.g. "scythe". Not unique across directories. */
            'name' => $this->name,
            'filename' => $this->filename,
            /** Idgames directory, e.g. "doom2/megawads". */
            'directory' => $this->directory,
            /** IWAD the upload targets, from its idgames directory ("doom", "doom2", ...). */
            'iwad' => $this->iwad,
            /**
             * "wad" if it contains WADs, "pk3" for pk3/pk7 packages, "other" otherwise. Only "wad" zips are analysed.
             * @var 'wad'|'pk3'|'other'|null
             */
            'kind' => $this->kind,
            /** From the idgames text file. */
            'title' => $this->title,
            'author' => $this->author,
            'release_date' => $this->release_date,
            'description' => $this->description,
            /** Zip size in bytes. */
            'size' => $this->size,
            /** MD5 of the .zip file. */
            'md5' => $this->md5,
            /** SHA-1 of the .zip file. */
            'sha1' => $this->sha1,
            /** Whether the zip is on this server right now. */
            'available' => $available,
            /** Direct download, null when not available. */
            'download_url' => $available ? $this->downloadUrl() : null,
            /** This resource's own API URL. */
            'api_url' => $this->apiUrl(),
            'wad_count' => $this->wad_count,
            /** The WADs inside, each with its maps (but not demos). */
            'wads' => WadResource::collection($this->whenLoaded('wads')),
            /**
             * Every file in the zip, with its uncompressed size in bytes.
             * @var list<array{path: string, size: int}>
             */
            'contents' => $this->contents ?? [],
            /** Name of the idgames .txt file inside the zip. */
            'textfile_name' => $this->textfile_name,
            /**
             * Every field parsed from the idgames text file, keyed by field name.
             * @var array<string, mixed>|null
             */
            'textfile' => $this->textfile,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
