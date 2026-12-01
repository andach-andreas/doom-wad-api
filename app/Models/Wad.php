<?php

namespace App\Models;

use App\Support\Idgames;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class Wad extends Model
{
    use HasFactory;

    protected $fillable = [
        'foldername',
        'filename',
        'filename_with_extension',
        'idgames_path',
        'complevel',
        'levels_count',
        'linedefs_count',
        'sidedefs_count',
        'things_count',
        'sectors_count',
        'vertexes_count',
        'iwad',

        'archive_maintainer',
        'update_to',
        'advanced_engine_needed',
        'primary_purpose',
        'title',
        'release_date',
        'author',
        'email_address',
        'other_files_by_author',
        'misc_author_info',
        'description',
        'credits',
        'new_levels',
        'sounds',
        'music',
        'graphics',
        'dehacked_patch',
        'demos',
        'other',
        'other_files_required',
        'game',
        'map',
        'single_player',
        'coop',
        'deathmatch',
        'other_game_styles',
        'difficulty_settings',
        'base',
        'build_time',
        'editors_used',
        'known_bugs',
        'may_not_run_with',
        'tested_with',
        'where_to_get_web',
        'where_to_get_ftp',
    ];

    public function demosLink()
    {
        return $this->hasMany(Demo::class);
    }

    public function maps()
    {
        return $this->hasMany(Map::class);
    }

    public function zip()
    {
        return $this->belongsTo(Zip::class);
    }

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    /**
     * Find by full path: the zip's path plus the WAD's path inside it,
     * e.g. "doom2/megawads/scythe/SCYTHE.WAD".
     */
    public static function findByPath(string $path): ?self
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        [$folder] = Idgames::extractionSource($path) ?? [null];

        if ($folder !== null && strlen($path) > strlen($folder) + 1) {
            $zip = Zip::where('path', $folder)->first();
            $wad = $zip?->wads()->where('path_in_zip', substr($path, strlen($folder) + 1))->first();

            if ($wad) {
                return $wad;
            }
        }

        // Rows analysed before zips were tracked.
        return static::whereNull('zip_id')
            ->where('idgames_path', dirname($path))
            ->where('filename_with_extension', strtolower(basename($path)))
            ->first();
    }

    /** Full path, e.g. "doom2/megawads/scythe/SCYTHE.WAD". */
    public function fullPath(): string
    {
        if ($this->zip_id && $this->path_in_zip && $this->zip) {
            return $this->zip->path . '/' . $this->path_in_zip;
        }

        return $this->wadFile() ?? $this->relative_path;
    }

    /** Plain HTTP download link for the .wad, or null if it isn't on the server. */
    public function downloadUrl(): ?string
    {
        $file = $this->wadFile();

        return $file ? route('download.wad', ['path' => $file]) : null;
    }

    /** Plain HTTP download link for the source zip, or null if it isn't on the server. */
    public function zipDownloadUrl(): ?string
    {
        $file = $this->zipFile();

        return $file ? route('download.zip', ['path' => $file]) : null;
    }

    public function apiUrl(): string
    {
        return route('api.v1.wad', ['path' => $this->fullPath()]);
    }

    /** @var array{wad: ?string, zip: ?string, zipName: ?string}|null per-request cache of file lookups */
    private ?array $files = null;

    /**
     * Path of the extracted .wad on the wads disk, or null if it isn't there
     * (never extracted, or deleted to free space).
     */
    public function wadFile(): ?string
    {
        return $this->locateFiles()['wad'];
    }

    /** Path of the source zip on the zips disk, or null if it isn't on the server. */
    public function zipFile(): ?string
    {
        return $this->locateFiles()['zip'];
    }

    /** The zip's path on idgames, e.g. "doom/0-9/10years.zip". */
    public function zipName(): ?string
    {
        return $this->locateFiles()['zipName'];
    }

    /** Human-readable size of a file on a disk, e.g. "4.2 MB". */
    public static function humanFileSize(string $disk, string $path): string
    {
        try {
            $bytes = Storage::disk($disk)->size($path);
        } catch (\Throwable) {
            return '?';
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return ($i === 0 ? $bytes : number_format($bytes, 1)) . ' ' . $units[$i];
    }

    public function mirrorZipUrl(): ?string
    {
        $zipName = $this->zipName();

        return $zipName ? Idgames::MIRROR_URL . $zipName : null;
    }

    private function locateFiles(): array
    {
        if ($this->files !== null) {
            return $this->files;
        }

        // Analysed with zip tracking: exact paths are known.
        if ($this->zip_id && $this->path_in_zip && $this->zip) {
            $wadPath = $this->zip->extractedPath() . '/' . $this->path_in_zip;

            return $this->files = [
                'wad' => Storage::disk('wads')->exists($wadPath) ? $wadPath : null,
                'zip' => $this->zip->isOnServer() ? $this->zip->zipPath() : null,
                'zipName' => $this->zip->zipPath(),
            ];
        }

        // Older rows: work it out from idgames_path.
        $dir = trim((string) $this->idgames_path, '/');
        $name = (string) $this->filename_with_extension;
        $wad = null;

        if ($dir !== '' && $name !== '') {
            $wads = Storage::disk('wads');

            if ($wads->exists("{$dir}/{$name}")) {
                $wad = "{$dir}/{$name}";
            } else {
                // filename_with_extension is stored lowercased, but old DOS zips
                // usually extract as e.g. 10YEARS.WAD on a case-sensitive disk.
                try {
                    foreach ($wads->files($dir) as $file) {
                        if (strcasecmp(basename($file), $name) === 0) {
                            $wad = $file;
                            break;
                        }
                    }
                } catch (\Throwable) {
                    // folder missing or unreadable: treat as not extracted
                }
            }
        }

        $zipName = $dir !== '' ? (Idgames::extractionSource("{$dir}/{$name}")[1] ?? null) : null;
        $zip = $zipName && Storage::disk('zips')->exists($zipName) ? $zipName : null;

        return $this->files = ['wad' => $wad, 'zip' => $zip, 'zipName' => $zipName];
    }

    public function getRelativePathAttribute(): string
    {
        return trim($this->idgames_path, '/') . '/' . ltrim($this->filename_with_extension, '/');
    }

    public function updateDemos(): array
    {
        $url = 'https://dsdarchive.com/wads/' . urlencode($this->filename);
        $response = Http::get($url);

        if (!$response->successful()) {
            throw new \Exception('WAD not found on DSDA.');
        }

        $html = $response->body();
        $records = [];
        $levelName = '';
        $categoryName = '';
        $count = 0;

        preg_match_all('/<tr.*?>(.*?)<\/tr>/is', $html, $trMatches);

        foreach ($trMatches[1] as $trArray) {
            $tds = $this->extractTds($trArray);
            $countTds = count($tds);

            if (!$countTds) continue;
            if ($countTds === 1) {
                $records[($count - 1)]['comment'] = $this->cleanTdContent($tds[0]);
                continue;
            }

            if ($countTds === 7) {
                $levelName = $this->cleanTdContent($tds[0]);
                $categoryName = $this->cleanTdContent($tds[1]);
            }

            if ($countTds === 6) {
                $categoryName = $this->cleanTdContent($tds[0]);
            }

            $demoId = (int) $this->extractDemoId($tds[$countTds - 2]);
            $mapID = $this->maps()->where('internal_name', $levelName)->first()->id;

            $record = [
                'id' => $demoId,
                'map_id' => $mapID,
                'category' => $categoryName,
                'player' => $this->cleanTdContent($tds[$countTds - 5]),
                'engine' => $this->cleanTdContent($tds[$countTds - 4]),
                'note' => $this->extractNote($tds[$countTds - 3]),
                'time' => $this->cleanTdContent($tds[$countTds - 2]),
                'lmp_url' => $this->extractWadURL($tds[$countTds - 2]),
                'youtube_id' => $this->extractYoutubeId($tds[$countTds - 1]),
                'youtube_link' => $this->extractYoutubeLink($tds[$countTds - 1]),
                'comment' => $records[$count]['comment'] ?? null,
                'wad_id' => $this->id,
            ];

            Demo::updateOrCreate(['id' => $demoId], $record);

            // Download LMP file
            if (!empty($record['lmp_url'])) {
                $path = "{$this->idgames_path}/{$levelName}/{$demoId}.lmp";
                $lmpContent = Http::get($record['lmp_url']);
                if ($lmpContent->successful()) {
                    Storage::disk('demos')->put($path, $lmpContent->body());
                }
            }

            $records[] = $record;
            $count++;
        }

        return $records;
    }

    private function cleanTdContent(string $tdHtml): string
    {
        return trim(strip_tags($tdHtml));
    }

    private function extractTds(string $trHtml): array
    {
        preg_match_all('/<td.*?>(.*?)<\/td>/is', $trHtml, $tdMatches);
        return $tdMatches[0];
    }

    private function extractDemoId(string $tdHtml): string
    {
        if (preg_match('/href="[^"]*\/(\d+)\//', $tdHtml, $match)) {
            return $match[1];
        }
        return '';
    }

    private function extractNote(string $tdHtml): string
    {
        if (preg_match('/aria-label="([^"]+)"/i', $tdHtml, $match)) {
            return trim($match[1]);
        }
        return trim(strip_tags($tdHtml));
    }

    private function extractWadURL(string $tdHtml): string
    {
        if (preg_match('/href="(\/files\/[^"]+)"/i', $tdHtml, $match)) {
            return 'https://dsdarchive.com' . $match[1];
        }
        return '';
    }

    private function extractYoutubeId(string $tdHtml): string
    {
        if (preg_match('/href="https:\/\/www\.youtube\.com\/watch\?v=([^"&]+)"/i', $tdHtml, $match)) {
            return $match[1];
        }
        return '';
    }

    private function extractYoutubeLink(string $tdHtml): string
    {
        if (preg_match('/href="(https:\/\/www\.youtube\.com\/watch\?v=[^"]+)"/i', $tdHtml, $match)) {
            return $match[1];
        }
        return '';
    }

}
