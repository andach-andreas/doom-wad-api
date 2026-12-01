<?php

namespace App\Support;

use App\Models\Wad;
use App\Models\Zip;
use Throwable;

/**
 * The API reference, as data: drives the docs pages, the nav and the in-browser tester.
 * Descriptions are trusted HTML written here.
 */
class ApiDocs
{
    /**
     * @return array<string, array{
     *     title: string, method: string, path: string, summary: string, description: list<string>,
     *     params: list<array{name: string, in: 'path'|'query', required: bool, description: string, example: string}>,
     *     responses: list<array{0: int, 1: string}>
     * }>
     */
    public static function endpoints(): array
    {
        return [
            'zip' => [
                'title' => 'Get a zip',
                'method' => 'GET',
                'path' => '/api/v1/zip/{path}',
                'summary' => 'One idgames zip: its text file details, file list and the WADs inside it.',
                'description' => [
                    '<code>{path}</code> is the zip\'s full idgames path, e.g. <code>doom2/megawads/scythe.zip</code> (the <code>.zip</code> is optional). Full paths mean a name that appears in several idgames directories is never ambiguous.',
                    'Most zips hold one WAD with the zip\'s name: that is the <em>primary</em> WAD (<code>is_primary: true</code>). Otherwise the primary is the only WAD, or the one with clearly the most maps, or there is none. Zips with no WAD (<code>kind: "pk3"</code> or <code>"other"</code>) are included but not analysed.',
                    'Each WAD in <code>wads</code> has an <code>api_url</code> for its own details, including demos.',
                ],
                'params' => [
                    ['name' => 'path', 'in' => 'path', 'required' => true, 'description' => 'Full idgames path of the zip.', 'example' => 'zip_path'],
                ],
                'responses' => [
                    [200, 'The zip.'],
                    [404, 'No zip at that path.'],
                ],
            ],

            'wad' => [
                'title' => 'Get a WAD',
                'method' => 'GET',
                'path' => '/api/v1/wad/{path}',
                'summary' => 'One WAD: hashes, complevel, and its maps with their DSDA demos.',
                'description' => [
                    '<code>{path}</code> is the zip\'s path (without <code>.zip</code>) followed by the WAD\'s path inside the zip, e.g. <code>doom2/megawads/scythe/SCYTHE.WAD</code>. Use the <code>path</code> or <code>api_url</code> from a zip response.',
                    '<code>md5</code> and <code>sha1</code> are of the .wad file itself. Demos are only present for WADs that have been synced from DSDA.',
                ],
                'params' => [
                    ['name' => 'path', 'in' => 'path', 'required' => true, 'description' => 'Full path of the WAD.', 'example' => 'wad_path'],
                ],
                'responses' => [
                    [200, 'The WAD, with <code>zip</code> (its zip\'s path) and <code>maps</code>, each with <code>demos</code>.'],
                    [404, 'No WAD at that path.'],
                ],
            ],
        ];
    }

    public static function find(string $slug): ?array
    {
        return static::endpoints()[$slug] ?? null;
    }

    /**
     * Real values from the database for the tester's defaults, so "Send" works
     * first time. Falls back to plausible placeholders on an empty database.
     *
     * @return array<string, string>
     */
    public static function examples(): array
    {
        $examples = [
            'zip_path' => 'doom2/megawads/scythe.zip',
            'wad_path' => 'doom2/megawads/scythe/SCYTHE.WAD',
        ];

        try {
            $wad = Wad::query()
                ->whereNotNull('zip_id')
                ->where('is_primary', true)
                ->with('zip')
                ->inRandomOrder()
                ->first();

            if ($wad) {
                $examples['zip_path'] = $wad->zip->zipPath();
                $examples['wad_path'] = $wad->fullPath();
            } elseif ($zip = Zip::query()->inRandomOrder()->first()) {
                $examples['zip_path'] = $zip->zipPath();
            }
        } catch (Throwable) {
            // Docs must render even if the database is unavailable.
        }

        return $examples;
    }
}
