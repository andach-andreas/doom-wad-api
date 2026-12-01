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
                'path' => '/api/v1/zip/{zip}',
                'summary' => 'One idgames zip, by name or path: its text file details, file list and the WADs inside it.',
                'description' => [
                    '<code>{zip}</code> is the zip\'s name (<code>scythe</code>) or its full idgames path (<code>doom2/megawads/scythe</code>). The <code>.zip</code> is optional either way.',
                    'A few hundred names exist in more than one idgames directory. If the name you ask for matches several different zips, you get a <code>300</code> response listing their full paths in <code>candidates</code>. Request one of those paths instead. If the copies are byte-for-byte identical (same MD5), they count as one zip: you get it with a <code>200</code>, and <code>also_at</code> lists the other folders.',
                    'Most zips hold one WAD with the zip\'s name: that is the <em>primary</em> WAD (<code>is_primary: true</code>). For the few zips with several WADs and none named after the zip, <code>is_primary</code> marks the one with clearly the most maps, if there is one. Zips with no WAD (<code>kind: "pk3"</code> or <code>"other"</code>) are included but not analysed.',
                ],
                'params' => [
                    ['name' => 'zip', 'in' => 'path', 'required' => true, 'description' => 'Zip name or full idgames path.', 'example' => 'zip'],
                ],
                'responses' => [
                    [200, 'The zip.'],
                    [300, 'Several different zips have that name: <code>{"message", "candidates": [{"path", "title", "iwad", "kind", "api_url"}]}</code>.'],
                    [404, 'No zip with that name or path.'],
                ],
            ],

            'wad' => [
                'title' => 'Get a WAD',
                'method' => 'GET',
                'path' => '/api/v1/wad/{wad}',
                'summary' => 'One WAD, by zip name or path: hashes, complevel, and its maps with their DSDA demos.',
                'description' => [
                    '<code>{wad}</code> can be:<ul class="mt-2 list-disc pl-6"><li>a zip name, e.g. <code>smax</code>: the main WAD of <code>smax.zip</code>;</li><li>a zip path, e.g. <code>doom2/megawads/scythe</code>: the main WAD of that zip;</li><li>a full WAD path, e.g. <code>doom2/megawads/scythe/SCYTHE.WAD</code>: the zip path followed by the WAD\'s path inside the zip.</li></ul>',
                    'A zip\'s <em>main</em> WAD is the one named after the zip (<code>smax.zip</code> → <code>smax.wad</code>), or its only WAD. If a zip has several WADs and none is named after it, you get a <code>300</code> listing each WAD\'s full path. You also get a <code>300</code> when several different zips share the name.',
                    'This is stricter than <code>is_primary</code> in zip responses, which also picks the WAD with clearly the most maps. A bare name never guesses: it returns the 300 listing instead.',
                    '<code>md5</code> and <code>sha1</code> are of the .wad file itself. Demos are only present for WADs that have been synced from DSDA.',
                ],
                'params' => [
                    ['name' => 'wad', 'in' => 'path', 'required' => true, 'description' => 'Zip name, zip path, or full WAD path.', 'example' => 'wad'],
                ],
                'responses' => [
                    [200, 'The WAD, with <code>zip</code> (its zip\'s path) and <code>maps</code>, each with <code>demos</code>.'],
                    [300, 'Ambiguous: <code>{"message", "candidates": [{"path", "api_url", ...}]}</code>. Request a candidate\'s <code>api_url</code>.'],
                    [404, 'No WAD found, the zip has no WADs, or its WADs haven\'t been analysed yet.'],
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
     * first time: a bare name that resolves to one zip and its main WAD.
     * Falls back to plausible placeholders on an empty database.
     *
     * @return array<string, string>
     */
    public static function examples(): array
    {
        $examples = ['zip' => 'scythe', 'wad' => 'scythe'];

        try {
            $zips = Zip::query()->where('kind', Zip::KIND_WAD)->whereNotNull('wads_analysed_at')->inRandomOrder()->limit(10)->get();

            foreach ($zips as $zip) {
                [$found] = Zip::lookup($zip->name);

                if ($found && $found->mainWad()) {
                    return ['zip' => $zip->name, 'wad' => $zip->name];
                }
            }
        } catch (Throwable) {
            // Docs must render even if the database is unavailable.
        }

        return $examples;
    }
}
