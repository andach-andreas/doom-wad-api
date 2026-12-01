<?php

namespace App\Console\Commands;

use Andach\DoomWadAnalysis\TextFile;
use Andach\DoomWadAnalysis\WadAnalyser;
use App\Console\Concerns\ReportsProgress;
use App\Models\Map;
use App\Models\Wad;
use App\Models\Zip;
use App\Support\Idgames;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;
use ZipArchive;

/**
 * Works zip by zip: records every idgames zip (hashes, contents, the .txt
 * metadata), then analyses the .wad files extracted from it and picks the
 * primary one. pk3-style packages are recorded but not analysed.
 */
class AnalyseWads extends Command
{
    use ReportsProgress;

    protected $signature = 'wads:analyse
        {--force : Re-analyse zips even if they have not changed since the last run}
        {--only= : Only one zip or directory, e.g. doom2/megawads/scythe or doom2/megawads}';

    protected $description = 'Index every zip and analyse the WADs extracted from it (maps, complevel, hashes, text file)';

    private WadAnalyser $analyser;

    public function handle()
    {
        if (!$this->begin('Analyse zips and WADs', ['zips', 'wads'])) {
            return self::FAILURE;
        }

        $this->checkpoint('Listing zips and extracted folders...');
        $entries = $this->collectEntries();
        $total = count($entries);
        $this->checkpoint("Found {$total} zips/extracted folders." . ($this->option('force') ? ' (--force: re-analysing everything)' : ''));

        $this->analyser = new WadAnalyser([
            'maps' => [
                'counts' => true,
//                'images' => true,
            ],
        ]);

        foreach ($entries as $i => $entry) {
            $prefix = sprintf('[%d/%d] %s/%s', $i + 1, $total, $entry['dir'], $entry['name']);

            try {
                $this->processZip($entry, $prefix);
            } catch (Throwable $e) {
                $this->reportFailure("{$prefix}: failed", $e);
                $this->tally('failed');
            }
        }

        return $this->finish();
    }

    /**
     * Every zip on the zips disk, plus any extracted folder whose zip has gone.
     *
     * @return list<array{dir: string, name: string, zip: ?string, folder: bool}>
     */
    private function collectEntries(): array
    {
        $zips = Storage::disk('zips');
        $wads = Storage::disk('wads');
        $only = trim((string) $this->option('only'), '/');
        $entries = [];

        foreach (Idgames::directories() as $dir) {
            if ($only !== '' && $only !== $dir && !str_starts_with($only, $dir . '/')) {
                continue;
            }

            $byName = [];

            foreach ($this->listOrEmpty(fn () => $zips->files($dir)) as $file) {
                if (str_ends_with(strtolower($file), '.zip')) {
                    $name = pathinfo($file, PATHINFO_FILENAME);
                    $byName[$name] = ['dir' => $dir, 'name' => $name, 'zip' => basename($file), 'folder' => false];
                }
            }

            foreach ($this->listOrEmpty(fn () => $wads->directories($dir)) as $folder) {
                $name = basename($folder);

                if (str_ends_with($name, '.__partial')) {
                    continue; // still being extracted by wads:unzip
                }

                $byName[$name] ??= ['dir' => $dir, 'name' => $name, 'zip' => null, 'folder' => false];
                $byName[$name]['folder'] = true;
            }

            if ($only !== '' && $only !== $dir) {
                $byName = array_filter($byName, fn ($e) => "{$dir}/{$e['name']}" === $only);
            }

            ksort($byName, SORT_NATURAL | SORT_FLAG_CASE);
            array_push($entries, ...array_values($byName));
        }

        return $entries;
    }

    private function processZip(array $entry, string $prefix): void
    {
        $path = "{$entry['dir']}/{$entry['name']}";
        $zip = Zip::firstOrNew(['path' => $path]);
        $zipFull = $entry['zip'] ? Storage::disk('zips')->path("{$entry['dir']}/{$entry['zip']}") : null;
        $size = $zipFull ? filesize($zipFull) : null;
        $mtime = $zipFull ? filemtime($zipFull) : null;

        $zipUnchanged = $zip->exists && $zip->analysed_at
            && ($zipFull === null || ((int) $zip->size === $size && (int) $zip->file_mtime === $mtime));
        // pk3 packages are never analysed, so there are no WADs to wait for.
        $wadsDone = !$entry['folder'] || $zip->wads_analysed_at !== null || $zip->kind === Zip::KIND_PK3;

        if (!$this->option('force') && $zipUnchanged && $wadsDone) {
            $this->tally('unchanged');

            return;
        }

        $zip->fill([
            'directory' => $entry['dir'],
            'name' => strtolower($entry['name']),
            'filename' => $entry['zip'] ?? ($zip->filename ?: "{$entry['name']}.zip"),
            'iwad' => $this->iwadFromPath('/' . $path) ?: null,
        ]);

        $notes = [];

        if ($zipFull && (!$zipUnchanged || $this->option('force'))) {
            [$md5, $sha1] = $this->hashes($zipFull);
            $zip->fill(['size' => $size, 'file_mtime' => $mtime, 'md5' => $md5, 'sha1' => $sha1]);

            $contents = $this->listZip($zipFull);

            if ($contents === null) {
                $notes[] = 'zip unreadable, contents taken from the extracted folder';
            } else {
                $zip->contents = $contents;
            }
        }

        if (!$zip->contents && $entry['folder']) {
            $zip->contents = $this->listFolder(Storage::disk('wads')->path($path));
        }

        $contents = $zip->contents ?? [];
        $zip->kind = Zip::kindFor($contents);
        $zip->wad_count = count(array_filter($contents, fn ($c) => str_ends_with(strtolower($c['path']), '.wad')));

        [$textName, $textData] = $this->readTextFile($entry, $zipFull, $contents);

        if ($textName) {
            $zip->fill([
                'textfile_name' => $textName,
                'title' => ($textData['title'] ?? '') ?: null,
                'author' => ($textData['author'] ?? '') ?: null,
                'release_date' => ($textData['release_date'] ?? '') ?: null,
                'description' => ($textData['description'] ?? '') ?: null,
                'textfile' => $textData,
            ]);
        }

        $zip->analysed_at = now();
        $zip->save();

        $summary = sprintf(
            '%s%s | text: %s',
            $zipFull ? 'zip ' . $this->humanBytes($size) : 'zip not on server',
            $notes ? ' (' . implode('; ', $notes) . ')' : '',
            $textName ?? 'none',
        );

        if ($zip->kind === Zip::KIND_PK3) {
            $this->progress("{$prefix}: pk3 package, kept but not analysed | {$summary}");
            $this->tally('pk3 packages');

            return;
        }

        if (!$entry['folder']) {
            $this->progress("{$prefix}: not extracted yet (run wads:unzip) | {$summary}");
            $this->tally('zips not extracted');

            return;
        }

        $result = $this->analyseWads($zip, $textData, $prefix);

        if ($result === null) {
            return; // folder was deleted for re-extraction
        }

        [$analysed, $primaryId] = $result;

        $this->progress(sprintf(
            '%s: %d wad%s%s | %d maps | %s',
            $prefix,
            count($analysed),
            count($analysed) === 1 ? '' : 's',
            $primaryId ? ' (primary ' . $analysed[$primaryId]['file'] . ')' : (count($analysed) > 1 ? ' (no clear primary)' : ''),
            array_sum(array_column($analysed, 'maps')),
            $summary,
        ));
        $this->tally('zips analysed');
    }

    /**
     * Analyse every .wad in the zip's extracted folder.
     *
     * @return array{0: array<int, array{file: string, name: string, maps: int}>, 1: ?int}|null
     *         [analysed wads by id, primary id], or null if the folder was deleted for re-extraction
     */
    private function analyseWads(Zip $zip, array $textData, string $prefix): ?array
    {
        $folderRel = $zip->extractedPath();
        $folderFull = Storage::disk('wads')->path($folderRel);
        $analysed = [];

        $files = array_filter(File::allFiles($folderFull), fn ($f) => strtolower($f->getExtension()) === 'wad'
            && !str_contains($f->getRelativePathname(), '__MACOSX'));

        foreach ($files as $file) {
            $pathInZip = str_replace('\\', '/', $file->getRelativePathname());
            $filePath = "{$folderRel}/{$pathInZip}";
            $fullPath = $file->getPathname();

            // The parser library assumes a well-formed WAD and dies with an unpack()
            // error on a short file, so check the structure first.
            if ($problem = $this->wadProblem($fullPath)) {
                if ($this->handleBadWad($filePath, $fullPath, $problem, "{$prefix} {$pathInZip}")) {
                    $zip->forceFill(['wads_analysed_at' => null])->save();

                    return null;
                }

                continue;
            }

            try {
                $analysis = $this->analyser->analyse($fullPath);
                [$md5, $sha1] = $this->hashes($fullPath);

                $insert = $this->mergeBothArrays($analysis, $textData);
                $insert['zip_id'] = $zip->id;
                $insert['path_in_zip'] = $pathInZip;
                $insert['size'] = filesize($fullPath);
                $insert['md5'] = $md5;
                $insert['sha1'] = $sha1;
                $insert['filename'] = strtolower(pathinfo($fullPath, PATHINFO_FILENAME));
                $insert['filename_with_extension'] = strtolower(basename($fullPath));
                $insert['idgames_path'] = dirname($filePath);
                $insert['foldername'] = basename(dirname($filePath));
                $insert['iwad'] = $this->iwadFromPath('/' . $filePath);
                // Unique on (idgames_path, filename): one zip can hold several WADs, and
                // the same .wad name turns up in many different zips.
                Wad::upsert($insert, ['idgames_path', 'filename']);
                $wad = Wad::where('idgames_path', $insert['idgames_path'])
                    ->where('filename', $insert['filename'])
                    ->firstOrFail();

                $mapInserts = [];

                foreach ($analysis['maps'] ?? [] as $internalMapName => $mapArray) {
                    $mapInserts[] = [
                        'wad_id' => $wad->id,
                        'internal_name' => $internalMapName ?? '',
                        'name' => $mapArray['name'] ?? '',
                        'image_path' => !empty($mapArray['image'])
                            ? $this->storeMapImage($filePath, $internalMapName, $mapArray['image'])
                            : null,
                        'count_things' => $mapArray['counts']['things'] ?? 0,
                        'count_linedefs' => $mapArray['counts']['linedefs'] ?? 0,
                        'count_sidedefs' => $mapArray['counts']['sidedefs'] ?? 0,
                        'count_vertexes' => $mapArray['counts']['vertexes'] ?? 0,
                        'count_sectors' => $mapArray['counts']['sectors'] ?? 0,
                    ];
                }

                Map::upsert(
                    $mapInserts,
                    ['wad_id', 'internal_name'],
                    ['name', 'image_path', 'count_things', 'count_linedefs', 'count_sidedefs', 'count_vertexes', 'count_sectors']
                );

                $analysed[$wad->id] = ['file' => $pathInZip, 'name' => $insert['filename'], 'maps' => count($mapInserts)];
                $this->tally('wads analysed');
            } catch (Throwable $e) {
                $this->reportFailure("{$prefix} {$pathInZip}: analysis failed", $e, ['path' => $fullPath]);
                $this->tally('failed');
            }
        }

        $primaryId = $this->choosePrimary($zip, $analysed);

        Wad::where('zip_id', $zip->id)->where('is_primary', true)->update(['is_primary' => false]);

        if ($primaryId) {
            Wad::whereKey($primaryId)->update(['is_primary' => true]);
        }

        $zip->forceFill(['wads_analysed_at' => now()])->save();

        return [$analysed, $primaryId];
    }

    /**
     * The WAD named after the zip; else the only WAD; else the one with clearly
     * the most maps. Null when there's no sensible choice.
     */
    private function choosePrimary(Zip $zip, array $analysed): ?int
    {
        foreach ($analysed as $id => $wad) {
            if ($wad['name'] === $zip->name) {
                return $id;
            }
        }

        if (count($analysed) === 1) {
            return array_key_first($analysed);
        }

        $mapCounts = array_column($analysed, 'maps');
        $max = $mapCounts ? max($mapCounts) : 0;
        $withMax = array_keys(array_filter($analysed, fn ($w) => $w['maps'] === $max));

        return $max > 0 && count($withMax) === 1 ? $withMax[0] : null;
    }

    /**
     * The idgames .txt: from the extracted folder if there is one, else straight
     * out of the zip. Prefers "<zipname>.txt", then one mentioning Doom.
     *
     * @return array{0: ?string, 1: array} [text file's path in the zip, parsed fields]
     */
    private function readTextFile(array $entry, ?string $zipFull, array $contents): array
    {
        $candidates = array_values(array_filter(
            array_column($contents, 'path'),
            fn ($p) => str_ends_with(strtolower($p), '.txt') && !str_contains($p, '__MACOSX'),
        ));

        if (!$candidates) {
            return [null, []];
        }

        $folderFull = Storage::disk('wads')->path("{$entry['dir']}/{$entry['name']}");
        $texts = [];

        foreach ($candidates as $candidate) {
            $text = $entry['folder'] && is_file("{$folderFull}/{$candidate}")
                ? @file_get_contents("{$folderFull}/{$candidate}")
                : $this->readFromZip($zipFull, $candidate);

            if (is_string($text)) {
                $texts[$candidate] = $text;
            }
        }

        if (!$texts) {
            return [null, []];
        }

        $chosen = null;

        foreach (array_keys($texts) as $candidate) {
            if (strcasecmp(pathinfo($candidate, PATHINFO_FILENAME), $entry['name']) === 0) {
                $chosen = $candidate;
                break;
            }
        }

        $chosen ??= array_key_first(array_filter($texts, fn ($t) => stripos($t, 'doom') !== false))
            ?? array_key_first($texts);

        // TextFile only reads from disk.
        $temp = tempnam(sys_get_temp_dir(), 'idgtxt');

        try {
            file_put_contents($temp, $texts[$chosen]);
            $parsed = (new TextFile($temp))->parse();
        } finally {
            @unlink($temp);
        }

        return [$chosen, $this->scrub($parsed)];
    }

    private function readFromZip(?string $zipFull, string $entryPath): ?string
    {
        if (!$zipFull) {
            return null;
        }

        $zip = new ZipArchive();

        if ($zip->open($zipFull) !== true) {
            return null;
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);

                if ($name !== false && str_replace('\\', '/', mb_scrub($name, 'UTF-8')) === $entryPath) {
                    $data = $zip->getFromIndex($i); // false for legacy Implode/Shrink zips

                    return $data === false ? null : $data;
                }
            }
        } finally {
            $zip->close();
        }

        return null;
    }

    /** @return list<array{path: string, size: int}>|null null if the zip can't be opened */
    private function listZip(string $zipFull): ?array
    {
        $zip = new ZipArchive();

        if ($zip->open($zipFull) !== true) {
            return null;
        }

        $contents = [];

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = str_replace('\\', '/', mb_scrub((string) ($stat['name'] ?? ''), 'UTF-8'));

                if ($name === '' || str_ends_with($name, '/') || str_starts_with($name, '__MACOSX/')) {
                    continue;
                }

                $contents[] = ['path' => $name, 'size' => (int) $stat['size']];
            }
        } finally {
            $zip->close();
        }

        return $contents;
    }

    /** @return list<array{path: string, size: int}> */
    private function listFolder(string $folderFull): array
    {
        if (!is_dir($folderFull)) {
            return [];
        }

        $contents = [];

        foreach (File::allFiles($folderFull) as $file) {
            $contents[] = [
                'path' => mb_scrub(str_replace('\\', '/', $file->getRelativePathname()), 'UTF-8'),
                'size' => $file->getSize(),
            ];
        }

        return $contents;
    }

    /** MD5 and SHA-1 in a single read of the file. */
    private function hashes(string $path): array
    {
        $md5 = hash_init('md5');
        $sha1 = hash_init('sha1');
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new \RuntimeException("could not read {$path} to hash it");
        }

        try {
            while (!feof($handle)) {
                $chunk = fread($handle, 1 << 20);

                if ($chunk === false) {
                    throw new \RuntimeException("read error hashing {$path}");
                }

                hash_update($md5, $chunk);
                hash_update($sha1, $chunk);
            }
        } finally {
            fclose($handle);
        }

        return [hash_final($md5), hash_final($sha1)];
    }

    private function scrub(array $data): array
    {
        return array_map(fn ($v) => is_string($v) ? mb_scrub($v, 'UTF-8') : $v, $data);
    }

    private function listOrEmpty(callable $list): array
    {
        try {
            return $list();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Cheap structural check of a WAD: header type, and that the lump directory
     * fits inside the file. Returns a description of the problem, or null if OK.
     */
    protected function wadProblem(string $fullPath): ?string
    {
        $size = @filesize($fullPath);

        if ($size === false) {
            return 'file cannot be read';
        }

        if ($size < 12) {
            return "file is only {$size} bytes";
        }

        $handle = @fopen($fullPath, 'rb');

        if (!$handle) {
            return 'file cannot be opened: ' . (error_get_last()['message'] ?? 'unknown error');
        }

        $header = fread($handle, 12);
        fclose($handle);

        $type = substr($header, 0, 4);

        if ($type !== 'IWAD' && $type !== 'PWAD') {
            return 'not a WAD (header ' . bin2hex($type) . ')';
        }

        ['count' => $count, 'offset' => $offset] = unpack('Vcount/Voffset', $header, 4);
        $directoryEnd = $offset + $count * 16;

        if ($directoryEnd > $size) {
            return sprintf(
                'lump directory (%d lumps at byte %d) runs to byte %d but the file is only %d bytes',
                $count,
                $offset,
                $directoryEnd,
                $size,
            );
        }

        return null;
    }

    /**
     * Compare a bad WAD against its entry in the original zip. If the extracted copy
     * is a different size it was cut short (e.g. the disk filled mid-extraction), so
     * delete the extracted folder for wads:unzip to redo. If it matches, the upload
     * itself is broken and there's nothing to fix.
     *
     * @return string|null the wads-relative folder deleted, if any
     */
    protected function handleBadWad(string $filePath, string $fullPath, string $problem, string $logPrefix): ?string
    {
        [$folder, $zipFile] = Idgames::extractionSource($filePath) ?? [dirname($filePath), null];
        $zipFile = $zipFile && Storage::disk('zips')->exists($zipFile) ? $zipFile : null;
        $zipPath = $zipFile ? Storage::disk('zips')->path($zipFile) : null;
        $expected = $zipPath ? $this->zipEntrySize($zipPath, basename($filePath)) : null;
        $actual = @filesize($fullPath);

        if ($expected !== null && $expected !== $actual) {
            File::deleteDirectory(Storage::disk('wads')->path($folder));
            $this->warnProgress(sprintf(
                '%s TRUNCATED (%s on disk, %s in %s): deleted %s, re-run wads:unzip then wads:analyse',
                $logPrefix,
                $this->humanBytes($actual),
                $this->humanBytes($expected),
                $zipFile,
                $folder,
            ));
            $this->tally('truncated, deleted for re-extract');

            return $folder;
        }

        $why = $expected === null
            ? ($zipPath ? "couldn't compare with {$zipFile}" : 'source zip not found')
            : 'same size as in the zip, so the original upload is broken';

        $this->warnProgress("{$logPrefix} SKIPPED invalid WAD: {$problem} ({$why})");
        $this->tally('invalid wad');

        return null;
    }

    protected function zipEntrySize(string $zipPath, string $wadName): ?int
    {
        $zip = new ZipArchive();

        if ($zip->open($zipPath) !== true) {
            return null;
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $entryName = basename(str_replace('\\', '/', $stat['name'] ?? ''));

                if (strcasecmp($entryName, $wadName) === 0) {
                    return (int) $stat['size'];
                }
            }
        } finally {
            $zip->close();
        }

        return null;
    }

    protected function iwadFromPath(string $path): string
    {
        $normalizedPath = strtolower(str_replace(['\\', '/'], '/', $path));

        if (preg_match('#/(doom2)(/|$)#', $normalizedPath)) {
            return 'doom2';
        }

        if (preg_match('#/(doom)(/|$)#', $normalizedPath)) {
            return 'doom';
        }

        return '';
    }

    protected function mergeBothArrays(array $analysis, array $textData): array
    {
        $return = $textData;

        $return['complevel'] = $analysis['complevel'];
        $return['maps_count'] = $analysis['counts']['maps'];
        $return['things_count'] = $analysis['counts']['things'];
        $return['linedefs_count'] = $analysis['counts']['linedefs'];
        $return['sidedefs_count'] = $analysis['counts']['sidedefs'];
        $return['vertexes_count'] = $analysis['counts']['vertexes'];
        $return['sectors_count'] = $analysis['counts']['sectors'];

        return $return;
    }

    protected function storeMapImage(string $filePath, string $internalMapName, string $imageData): string
    {
        $relativeDir = dirname($filePath); // Get directory portion only
        $path = "{$relativeDir}/{$internalMapName}.png";

        Storage::disk('maps')->put($path, $imageData);

        return $path;
    }
}
