<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\WadResource;
use App\Models\Wad;
use App\Models\Zip;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response;

#[Group('WADs', 'Individual WAD files with their maps and DSDA demos.', weight: 2)]
class WadController extends Controller
{
    /**
     * Get a WAD
     *
     * One WAD, by any of:
     *
     * - a zip name, e.g. "smax": the main WAD of smax.zip;
     * - a zip path, e.g. "doom2/megawads/scythe": the main WAD of that zip;
     * - a full WAD path, e.g. "doom2/megawads/scythe/SCYTHE.WAD": the zip path followed by the
     *   WAD's path inside the zip.
     *
     * A zip's main WAD is the one named after the zip (smax.zip → smax.wad), or its only WAD.
     * If there isn't one, or if several different zips share the name, the response is a 300
     * listing the full paths to choose from.
     *
     * `md5` and `sha1` are of the .wad file itself. Demos are only present for WADs synced from DSDA.
     *
     * @response WadResource
     */
    #[PathParameter('wad', 'Zip name, zip path, or full WAD path.', example: 'scythe')]
    #[Response(300, 'Ambiguous: several different zips have that name, or the zip has several WADs and none is named after it. Pick one of `candidates` and request its `api_url`. Zip candidates include `title`; WAD candidates include `maps_count`.', type: 'array{message: string, candidates: list<array{path: string, api_url: string, title?: string|null, maps_count?: int|null}>}')]
    #[Response(404, 'No WAD found, the zip contains no WADs, or its WADs have not been analysed yet.', type: 'array{message: string}', examples: [['message' => 'No WAD found for [nope].']])]
    public function show(string $wad)
    {
        $input = trim(str_replace('\\', '/', $wad), '/');

        // A full WAD path.
        if (str_contains($input, '/') && $found = Wad::findByPath($input)) {
            return $this->wad($found);
        }

        // A zip name or zip path: that zip's main WAD.
        $zipInput = preg_replace('/\.(wad|zip)$/i', '', $input);
        [$zip, $candidates] = Zip::lookup($zipInput, withWadsOnly: true);

        if (!$zip && $candidates->isNotEmpty()) {
            return $this->choices("Several different zips are named [{$zipInput}]. Request one by its full path.",
                $candidates->map(fn (Zip $candidate) => [
                    'path' => $candidate->zipPath(),
                    'title' => $candidate->title,
                    'api_url' => $candidate->wadApiUrl(),
                ]));
        }

        if (!$zip) {
            [$other] = Zip::lookup($zipInput);

            return response()->json(['message' => $other
                ? "[{$other->zipPath()}] contains no WAD files (kind: {$other->kind})."
                : "No WAD found for [{$wad}]."], 404);
        }

        $zip->load('wads');

        if ($main = $zip->mainWad()) {
            return $this->wad($main->setRelation('zip', $zip));
        }

        if ($zip->wads->isEmpty()) {
            return response()->json(['message' => "The WADs in [{$zip->zipPath()}] have not been analysed yet."], 404);
        }

        return $this->choices("[{$zip->zipPath()}] contains several WADs and none is named {$zip->name}.wad. Request one by its full path.",
            $zip->wads->sortBy('path_in_zip')->map(fn (Wad $candidate) => [
                'path' => $candidate->setRelation('zip', $zip)->fullPath(),
                'maps_count' => $candidate->maps_count,
                'api_url' => $candidate->apiUrl(),
            ]));
    }

    private function wad(Wad $wad): WadResource
    {
        return new WadResource($wad->loadMissing('zip')->load('maps.demos'));
    }

    private function choices(string $message, $candidates)
    {
        return response()->json(['message' => $message, 'candidates' => $candidates->values()], 300);
    }
}
