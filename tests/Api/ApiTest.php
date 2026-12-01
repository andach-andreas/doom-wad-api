<?php

namespace Tests\Api;

use App\Models\Demo;
use App\Models\Map;
use App\Models\Wad;
use App\Models\Zip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('zips');
        Storage::fake('wads');

        // scythe: a WAD zip, plus an unrelated non-WAD zip with the same name elsewhere.
        $scythe = $this->zip('doom2/megawads', 'Scythe.zip', md5: 'a1');
        $wad = $this->wad($scythe, 'SCYTHE.WAD');
        $this->zip('doom/megawads', 'scythe.zip', kind: Zip::KIND_OTHER, md5: 'b2');

        $map = Map::factory()->create(['wad_id' => $wad->id, 'internal_name' => 'MAP01']);
        Demo::create([
            'id' => 12345, 'map_id' => $map->id, 'wad_id' => $wad->id,
            'category' => 'UV Max', 'player' => 'someone', 'engine' => 'PrBoom+',
            'time' => '1:23', 'lmp_url_zip' => 'https://dsdarchive.com/x.zip',
        ]);

        // 30lvls: the same file in two folders.
        foreach (['doom2/0-9', 'doom2/megawads'] as $dir) {
            $this->wad($this->zip($dir, '30lvls.zip', md5: 'c3'), '30LVLS.WAD');
        }

        // abyss: two genuinely different zips.
        $this->wad($this->zip('doom/a-c', 'abyss.zip', md5: 'd4'), 'ABYSS.WAD');
        $this->wad($this->zip('doom2/a-c', 'abyss.zip', md5: 'e5'), 'ABYSS.WAD');

        // oddname: one WAD, not named after the zip.
        $this->wad($this->zip('doom2/m-o', 'oddname.zip', md5: 'f6'), 'maps/OTHER.WAD');

        // pack: several WADs, none named after the zip.
        $pack = $this->zip('doom2/p-r', 'pack.zip', md5: 'a7');
        $this->wad($pack, 'ONE.WAD');
        $this->wad($pack, 'TWO.WAD');

        // gzonly: a pk3 package, no WADs.
        $this->zip('doom2/Ports/g-i', 'gzonly.zip', kind: Zip::KIND_PK3, md5: 'b8');
    }

    private function zip(string $directory, string $filename, string $kind = Zip::KIND_WAD, ?string $md5 = null): Zip
    {
        $name = pathinfo($filename, PATHINFO_FILENAME);

        return Zip::create([
            'path' => "{$directory}/{$name}",
            'directory' => $directory,
            'name' => strtolower($name),
            'filename' => $filename,
            'kind' => $kind,
            'md5' => $md5,
            'title' => ucfirst($name),
            'wads_analysed_at' => now(),
        ]);
    }

    private function wad(Zip $zip, string $pathInZip): Wad
    {
        $wad = Wad::factory()->create(['foldername' => $zip->name, 'idgames_path' => $zip->directory]);
        $wad->forceFill(['zip_id' => $zip->id, 'path_in_zip' => $pathInZip])->save();

        return $wad;
    }

    // --- Zip endpoint ---

    public function test_zip_by_path(): void
    {
        foreach (['doom2/megawads/Scythe.zip', 'doom2/megawads/Scythe', 'doom2%2Fmegawads%2FScythe.zip'] as $path) {
            $this->getJson("/api/v1/zip/{$path}")
                ->assertOk()
                ->assertJsonPath('data.path', 'doom2/megawads/Scythe.zip')
                ->assertJsonPath('data.also_at', [])
                ->assertJsonPath('data.wads.0.path', 'doom2/megawads/Scythe/SCYTHE.WAD')
                ->assertJsonMissingPath('data.wads.0.maps.0.demos');
        }
    }

    public function test_zip_by_unique_name(): void
    {
        foreach (['pack', 'PACK', 'pack.zip'] as $name) {
            $this->getJson("/api/v1/zip/{$name}")->assertOk()->assertJsonPath('data.path', 'doom2/p-r/pack.zip');
        }
    }

    public function test_zip_by_ambiguous_name_lists_candidates(): void
    {
        $this->getJson('/api/v1/zip/abyss')
            ->assertStatus(300)
            ->assertJsonCount(2, 'candidates')
            ->assertJsonPath('candidates.0.path', 'doom/a-c/abyss.zip')
            ->assertJsonPath('candidates.1.path', 'doom2/a-c/abyss.zip')
            ->assertJsonPath('candidates.1.api_url', url('/api/v1/zip/doom2/a-c/abyss.zip'));

        // Different files, even though only one contains WADs.
        $this->getJson('/api/v1/zip/scythe')->assertStatus(300)->assertJsonCount(2, 'candidates');
    }

    public function test_identical_copies_count_as_one_zip(): void
    {
        $this->getJson('/api/v1/zip/30lvls')
            ->assertOk()
            ->assertJsonPath('data.path', 'doom2/0-9/30lvls.zip')
            ->assertJsonPath('data.also_at', ['doom2/megawads/30lvls.zip']);

        // The copy on this server is preferred.
        Storage::disk('zips')->put('doom2/megawads/30lvls.zip', 'zipdata');
        $this->getJson('/api/v1/zip/30lvls')->assertJsonPath('data.path', 'doom2/megawads/30lvls.zip');
    }

    public function test_zip_not_found(): void
    {
        $this->getJson('/api/v1/zip/nope')->assertNotFound()->assertExactJson(['message' => 'No zip found for [nope].']);
        $this->getJson('/api/v1/zip/doom2/nope/scythe')->assertNotFound();
    }

    // --- WAD endpoint ---

    public function test_wad_by_full_path_includes_demos(): void
    {
        $this->getJson('/api/v1/wad/doom2/megawads/Scythe/SCYTHE.WAD')
            ->assertOk()
            ->assertJsonPath('data.path', 'doom2/megawads/Scythe/SCYTHE.WAD')
            ->assertJsonPath('data.zip', 'doom2/megawads/Scythe.zip')
            ->assertJsonPath('data.maps.0.demos.0.id', 12345);
    }

    public function test_wad_by_name_or_zip_path_returns_main_wad(): void
    {
        // Only one "scythe" zip has WADs, so the name isn't ambiguous here.
        foreach (['scythe', 'scythe.wad', 'scythe.zip', 'doom2/megawads/Scythe', 'doom2/megawads/Scythe.zip'] as $input) {
            $this->getJson("/api/v1/wad/{$input}")
                ->assertOk()
                ->assertJsonPath('data.path', 'doom2/megawads/Scythe/SCYTHE.WAD')
                ->assertJsonPath('data.maps.0.demos.0.id', 12345);
        }

        // The zip's only WAD, even though it isn't named after the zip.
        $this->getJson('/api/v1/wad/oddname')->assertOk()->assertJsonPath('data.path', 'doom2/m-o/oddname/maps/OTHER.WAD');

        // Identical copies.
        $this->getJson('/api/v1/wad/30lvls')->assertOk()->assertJsonPath('data.path', 'doom2/0-9/30lvls/30LVLS.WAD');
    }

    public function test_wad_by_ambiguous_name_lists_zips(): void
    {
        $this->getJson('/api/v1/wad/abyss')
            ->assertStatus(300)
            ->assertJsonPath('candidates.0.path', 'doom/a-c/abyss.zip')
            ->assertJsonPath('candidates.0.api_url', url('/api/v1/wad/doom/a-c/abyss'));

        $this->getJson('/api/v1/wad/doom/a-c/abyss')->assertOk()->assertJsonPath('data.path', 'doom/a-c/abyss/ABYSS.WAD');
    }

    public function test_wad_without_obvious_main_lists_wads(): void
    {
        $this->getJson('/api/v1/wad/pack')
            ->assertStatus(300)
            ->assertJsonCount(2, 'candidates')
            ->assertJsonPath('candidates.0.path', 'doom2/p-r/pack/ONE.WAD')
            ->assertJsonPath('candidates.1.api_url', url('/api/v1/wad/doom2/p-r/pack/TWO.WAD'));

        $this->getJson('/api/v1/wad/doom2/p-r/pack/TWO.WAD')->assertOk();
    }

    public function test_wad_not_found(): void
    {
        $this->getJson('/api/v1/wad/gzonly')
            ->assertNotFound()
            ->assertExactJson(['message' => '[doom2/Ports/g-i/gzonly.zip] contains no WAD files (kind: pk3).']);

        $this->getJson('/api/v1/wad/nope')->assertNotFound()->assertExactJson(['message' => 'No WAD found for [nope].']);
        $this->getJson('/api/v1/wad/doom2/megawads/Scythe/NOPE.WAD')->assertNotFound();
    }

    // --- Downloads ---

    public function test_downloads_when_files_are_on_the_server(): void
    {
        Storage::disk('zips')->put('doom2/megawads/Scythe.zip', 'zipdata');
        Storage::disk('wads')->put('doom2/megawads/Scythe/SCYTHE.WAD', 'IWAD');

        $this->getJson('/api/v1/zip/doom2/megawads/Scythe.zip')
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.download_url', url('/download/zips/doom2/megawads/Scythe.zip'));

        $this->get('/download/zips/doom2/megawads/Scythe.zip')->assertOk()->assertDownload('Scythe.zip');
        $this->get('/download/wads/doom2/megawads/Scythe/SCYTHE.WAD')->assertOk()->assertDownload('SCYTHE.WAD');
    }

    public function test_downloads_reject_unsafe_or_missing_paths(): void
    {
        Storage::disk('zips')->put('doom2/megawads/Scythe.zip', 'zipdata');

        foreach ([
            '/download/zips/doom2/megawads/../megawads/Scythe.zip',
            '/download/zips/doom2/megawads/Scythe.zip.part',
            '/download/zips/doom2/megawads/missing.zip',
            '/download/zips/elsewhere/Scythe.zip',
            '/download/wads/doom2/megawads/Scythe/missing.wad',
        ] as $url) {
            $this->get($url)->assertNotFound();
        }
    }
}
