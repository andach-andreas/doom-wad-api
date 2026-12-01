<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ZipResource;
use App\Models\Zip;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response;

#[Group('Zips', 'Idgames uploads: text file details, file list and the WADs inside.', weight: 1)]
class ZipController extends Controller
{
    /**
     * Get a zip
     *
     * One idgames zip, by bare name ("scythe") or full path ("doom2/megawads/scythe"); the `.zip`
     * is optional either way. If several different zips share the name, the response is a
     * 300 listing their full paths: request one of those instead. Byte-identical copies in
     * several folders count as one zip, with the other folders listed in `also_at`.
     *
     * Most zips hold one WAD with the zip's name: that is the primary WAD (`is_primary: true`).
     * Zips with no WAD (`kind` "pk3" or "other") are included but not analysed.
     * `download_url` is null when the file is not on this server (`available: false`).
     *
     * @response ZipResource
     */
    #[PathParameter('zip', 'Zip name or full idgames path, with or without `.zip`.', example: 'scythe')]
    #[Response(300, 'Several different zips have that name. Pick one of `candidates` and request its `path`.', type: 'array{message: string, candidates: list<array{path: string, title: string|null, iwad: string|null, kind: string|null, api_url: string}>}')]
    #[Response(404, 'No zip with that name or path.', type: 'array{message: string}', examples: [['message' => 'No zip found for [nope].']])]
    public function show(string $zip)
    {
        [$found, $candidates] = Zip::lookup($zip);

        if ($found) {
            return new ZipResource($found->load('wads.maps'));
        }

        if ($candidates->isEmpty()) {
            return response()->json(['message' => "No zip found for [{$zip}]."], 404);
        }

        return response()->json([
            'message' => "Several different zips are named [{$zip}]. Request one by its full path.",
            'candidates' => $candidates->map(fn (Zip $candidate) => [
                'path' => $candidate->zipPath(),
                'title' => $candidate->title,
                'iwad' => $candidate->iwad,
                'kind' => $candidate->kind,
                'api_url' => $candidate->apiUrl(),
            ])->values(),
        ], 300);
    }
}
