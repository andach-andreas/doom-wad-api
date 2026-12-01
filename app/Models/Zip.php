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
     * Resolve what an API caller typed: a full path ("doom2/megawads/scythe", ".zip"
     * optional) or a bare name ("scythe"). Returns [zip, candidates]:
     *   - [Zip, ...] when it identifies one zip. Several byte-identical copies in
     *     different folders count as one; the preferred copy is returned.
     *   - [null, empty] when nothing matches.
     *   - [null, candidates] when the name matches several different zips.
     *
     * @return array{0: ?self, 1: \Illuminate\Support\Collection<int, self>}
     */
    public static function lookup(string $input, bool $withWadsOnly = false): array
    {
        $input = preg_replace('/\.zip$/i', '', trim(str_replace('\\', '/', $input), '/'));

        $query = str_contains($input, '/')
            ? static::where('path', $input)
            : static::where('name', strtolower($input));

        if ($withWadsOnly) {
            $query->where('kind', self::KIND_WAD);
        }

        $zips = $query->orderBy('path')->get();

        if ($zips->count() === 1) {
            return [$zips->first(), collect()];
        }

        if ($zips->isNotEmpty() && $zips->every(fn (self $zip) => $zip->md5 !== null && $zip->md5 === $zips->first()->md5)) {
            return [static::preferredCopy($zips), collect()];
        }

        return [null, $zips];
    }

    /** Of several identical copies: one on this server first, then the shortest (most canonical) path. */
    private static function preferredCopy($zips): self
    {
        return $zips->sortBy(fn (self $zip) => [$zip->isOnServer() ? 0 : 1, strlen($zip->path), $zip->path])->first();
    }

    /** Other folders holding a byte-identical copy of this zip. */
    public function identicalCopies()
    {
        if ($this->md5 === null) {
            return collect();
        }

        return static::where('md5', $this->md5)->whereKeyNot($this->getKey())->orderBy('path')->get();
    }

    /**
     * The WAD a bare name should mean, only when it is obvious: "name.wad"
     * (in any folder of the zip, if exactly one), else the zip's only WAD.
     */
    public function mainWad(): ?Wad
    {
        $wads = $this->relationLoaded('wads') ? $this->wads : $this->wads()->get();

        $named = $wads->filter(fn (Wad $wad) => strtolower(basename((string) $wad->path_in_zip)) === "{$this->name}.wad");

        if ($named->count() === 1) {
            return $named->first();
        }

        return $wads->count() === 1 ? $wads->first() : null;
    }

    public function downloadUrl(): string
    {
        return route('download.zip', ['path' => $this->zipPath()]);
    }

    public function apiUrl(): string
    {
        return route('api.v1.zip', ['zip' => $this->zipPath()]);
    }

    /** WAD endpoint URL that resolves to this zip's main WAD. */
    public function wadApiUrl(): string
    {
        return route('api.v1.wad', ['wad' => $this->path]);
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
