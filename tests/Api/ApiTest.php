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

    private Zip $zip;
    private Wad $wad;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('zips');
        Storage::fake('wads');

        $this->zip = Zip::create([
            'path' => 'doom2/megawads/Scythe',
            'directory' => 'doom2/megawads',
            'name' => 'scythe',
            'filename' => 'Scythe.zip',
            'iwad' => 'doom2',
            'kind' => Zip::KIND_WAD,
            'wad_count' => 1,
            'contents' => [['path' => 'SCYTHE.WAD', 'size' => 4], ['path' => 'scythe.txt', 'size' => 10]],
            'title' => 'Scythe',
        ]);

        // Same name in another directory must never be confused with it.
        Zip::create([
            'path' => 'doom/megawads/scythe',
            'directory' => 'doom/megawads',
            'name' => 'scythe',
            'filename' => 'scythe.zip',
            'kind' => Zip::KIND_OTHER,
        ]);

        $this->wad = Wad::factory()->create(['foldername' => 'scythe', 'idgames_path' => 'doom2/megawads']);
        $this->wad->forceFill(['zip_id' => $this->zip->id, 'path_in_zip' => 'SCYTHE.WAD', 'is_primary' => true])->save();

        $map = Map::factory()->create(['wad_id' => $this->wad->id, 'internal_name' => 'MAP01']);

        Demo::create([
            'id' => 12345, 'map_id' => $map->id, 'wad_id' => $this->wad->id,
            'category' => 'UV Max', 'player' => 'someone', 'engine' => 'PrBoom+',
            'time' => '1:23', 'lmp_url_zip' => 'https://dsdarchive.com/x.zip',
        ]);
    }

    public function test_zip_by_full_path(): void
    {
        foreach (['doom2/megawads/Scythe.zip', 'doom2/megawads/Scythe', 'doom2%2Fmegawads%2FScythe.zip'] as $path) {
            $this->getJson("/api/v1/zip/{$path}")
                ->assertOk()
                ->assertJsonPath('data.path', 'doom2/megawads/Scythe.zip')
                ->assertJsonPath('data.kind', 'wad')
                ->assertJsonPath('data.available', false)
                ->assertJsonPath('data.download_url', null)
                ->assertJsonPath('data.wads.0.path', 'doom2/megawads/Scythe/SCYTHE.WAD')
                ->assertJsonPath('data.wads.0.is_primary', true)
                ->assertJsonMissingPath('data.wads.0.maps.0.demos');
        }

        $this->getJson('/api/v1/zip/doom/megawads/scythe.zip')->assertOk()->assertJsonPath('data.kind', 'other');
    }

    public function test_zip_not_found(): void
    {
        $this->getJson('/api/v1/zip/scythe')
            ->assertNotFound()
            ->assertExactJson(['message' => 'No zip found at [scythe].']);
    }

    public function test_wad_by_full_path_includes_demos(): void
    {
        $this->getJson('/api/v1/wad/doom2/megawads/Scythe/SCYTHE.WAD')
            ->assertOk()
            ->assertJsonPath('data.path', 'doom2/megawads/Scythe/SCYTHE.WAD')
            ->assertJsonPath('data.zip', 'doom2/megawads/Scythe.zip')
            ->assertJsonPath('data.maps.0.internal_name', 'MAP01')
            ->assertJsonPath('data.maps.0.demos.0.id', 12345)
            ->assertJsonPath('data.maps.0.demos.0.category', 'UV Max');
    }

    public function test_wad_not_found(): void
    {
        $this->getJson('/api/v1/wad/doom2/megawads/Scythe/NOPE.WAD')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }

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
