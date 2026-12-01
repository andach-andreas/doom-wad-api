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
     * One idgames zip by its full path. Most zips hold one WAD with the zip's name: that is the
     * primary WAD (`is_primary: true`). Otherwise the primary is the only WAD, or the one with
     * clearly the most maps, or there is none. Zips with no WAD (`kind` "pk3" or "other") are
     * included but not analysed.
     *
     * `download_url` is null when the file is not on this server (`available: false`).
     *
     * @response ZipResource
     */
    #[PathParameter('path', 'Full idgames path of the zip. The `.zip` extension is optional.', example: 'doom2/megawads/scythe.zip')]
    #[Response(404, 'No zip at that path.', type: 'array{message: string}', examples: [['message' => 'No zip found at [doom2/nope.zip].']])]
    public function show(string $path)
    {
        $zip = Zip::findByPath($path);

        if (!$zip) {
            return response()->json(['message' => "No zip found at [{$path}]."], 404);
        }

        return new ZipResource($zip->load('wads.maps'));
    }
}
