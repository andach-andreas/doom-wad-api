<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\WadResource;
use App\Models\Wad;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response;

#[Group('WADs', 'Individual WAD files with their maps and DSDA demos.', weight: 2)]
class WadController extends Controller
{
    /**
     * Get a WAD
     *
     * One WAD by its full path: the zip's path (without `.zip`) followed by the WAD's path
     * inside the zip. Use the `path` or `api_url` from a zip response. `md5` and `sha1` are of
     * the .wad file itself. Demos are only present for WADs synced from DSDA.
     *
     * @response WadResource
     */
    #[PathParameter('path', 'Full path of the WAD: zip path without `.zip`, then the path inside the zip.', example: 'doom2/megawads/scythe/SCYTHE.WAD')]
    #[Response(404, 'No WAD at that path.', type: 'array{message: string}', examples: [['message' => 'No WAD found at [doom2/nope/NOPE.WAD].']])]
    public function show(string $path)
    {
        $wad = Wad::findByPath($path);

        if (!$wad) {
            return response()->json(['message' => "No WAD found at [{$path}]."], 404);
        }

        return new WadResource($wad->load(['zip', 'maps.demos']));
    }
}
