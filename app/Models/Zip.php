<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/**
 * One idgames upload, e.g. "doom2/megawads/scythe" (the scythe.zip file).
 */
class Zip extends Model
{
    public const KIND_WAD = 'wad';     // contains at least one .wad
    public const KIND_PK3 = 'pk3';     // pk3/pk7/pke/ipk3 package and no .wad: kept, not analysed
    public const KIND_OTHER = 'other'; // neither (DeHackEd only, nested zips, ...)

    public const PK3_EXTENSIONS = ['pk3', 'pk7', 'pke', 'ipk3', 'ipk7'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'contents' => 'array',
            'textfile' => 'array',
            'analysed_at' => 'datetime',
            'wads_analysed_at' => 'datetime',
        ];
    }

    public function wads(): HasMany
    {
        return $this->hasMany(Wad::class);
    }

    public function primaryWad(): HasOne
    {
        return $this->hasOne(Wad::class)->where('is_primary', true);
    }

    /** Path of the zip on the zips disk, e.g. "doom2/megawads/Scythe.zip". */
    public function zipPath(): string
    {
        return "{$this->directory}/{$this->filename}";
    }

    public function isOnServer(): bool
    {
        return Storage::disk('zips')->exists($this->zipPath());
    }

    /** Folder the zip extracts to on the wads disk. */
    public function extractedPath(): string
    {
        return $this->path;
    }

    public function isExtracted(): bool
    {
        return Storage::disk('wads')->directoryExists($this->extractedPath());
    }

    /**
     * Find by full idgames path, with or without ".zip":
     * "doom2/megawads/scythe.zip" or "doom2/megawads/scythe".
     */
    public static function findByPath(string $path): ?self
    {
        $path = preg_replace('/\.zip$/i', '', trim(str_replace('\\', '/', $path), '/'));

        return static::where('path', $path)->first();
    }

    public function downloadUrl(): string
    {
        return route('download.zip', ['path' => $this->zipPath()]);
    }

    public function apiUrl(): string
    {
        return route('api.v1.zip', ['path' => $this->zipPath()]);
    }

    public static function kindFor(array $contents): string
    {
        $extensions = array_map(fn ($entry) => strtolower(pathinfo($entry['path'], PATHINFO_EXTENSION)), $contents);

        if (in_array('wad', $extensions, true)) {
            return self::KIND_WAD;
        }

        return array_intersect($extensions, self::PK3_EXTENSIONS) ? self::KIND_PK3 : self::KIND_OTHER;
    }
}
