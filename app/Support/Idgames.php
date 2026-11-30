<?php

namespace App\Support;

class Idgames
{
    public const MIRROR_URL = 'https://youfailit.net/pub/idgames/levels/';

    private const LETTERS = ['0-9', 'a-c', 'd-f', 'g-i', 'j-l', 'm-o', 'p-r', 's-u', 'v-z'];

    /**
     * Every idgames levels directory we mirror, as "main/sub" relative paths
     * (e.g. "doom2/megawads"). Used for both the remote URLs and local layout.
     *
     * @return list<string>
     */
    public static function directories(): array
    {
        $withMegawads = [...self::LETTERS, 'megawads'];

        $mainDirs = [
            'doom' => $withMegawads,
            'doom/Ports' => $withMegawads,
            'doom/deathmatch' => $withMegawads,
            'doom/deathmatch/Ports' => self::LETTERS,
            'doom2' => $withMegawads,
            'doom2/Ports' => $withMegawads,
            'doom2/deathmatch' => $withMegawads,
            'doom2/deathmatch/Ports' => self::LETTERS,
        ];

        $directories = [];

        foreach ($mainDirs as $main => $subs) {
            foreach ($subs as $sub) {
                $directories[] = "{$main}/{$sub}";
            }
        }

        return $directories;
    }

    /**
     * Work out which zip a path inside the wads disk was extracted from:
     * "doom/0-9/10years/sub/x.wad" => ['doom/0-9/10years', 'doom/0-9/10years.zip'].
     * Each zip extracts to a folder of the same name inside its idgames directory.
     *
     * @return array{0: string, 1: string}|null [extracted folder, zip path], or null if not under a known directory
     */
    public static function extractionSource(string $path): ?array
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        $best = null;

        foreach (self::directories() as $dir) {
            if (str_starts_with($path, $dir . '/') && strlen($dir) > strlen($best ?? '')) {
                $best = $dir;
            }
        }

        if ($best === null) {
            return null;
        }

        $name = explode('/', substr($path, strlen($best) + 1))[0];

        return ["{$best}/{$name}", "{$best}/{$name}.zip"];
    }
}
