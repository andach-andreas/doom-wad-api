<?php

namespace App\Http\Controllers;

use App\Models\Wad;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class WadController extends Controller
{
    public function index(Request $request)
    {
        $query = Wad::query();

        if ($request->filled('filename')) {
            $query->where('filename', 'like', '%' . $request->filename . '%');
        }

        if ($request->filled('title')) {
            $query->where('title', 'like', '%' . $request->title . '%');
        }

        if ($request->filled('author')) {
            $query->where('author', 'like', '%' . $request->author . '%');
        }

        if ($request->filled('maps_count_min')) {
            $query->where('maps_count', '>=', $request->maps_count_min);
        }

        if ($request->filled('maps_count_max')) {
            $query->where('maps_count', '<=', $request->maps_count_max);
        }

        if ($request->filled('complevel')) {
            $query->where('complevel', $request->complevel);
        }

        if ($request->filled('iwad')) {
            $query->where('iwad', $request->iwad);
        }

        $wads = $query->paginate(15)->appends($request->query());

        return view('wad.index', compact('wads'));
    }

    public function show($id)
    {
        $wad = Wad::findOrFail($id);

        return view('wad.show', compact('wad'));
    }

    public function downloadWad($id)
    {
        $wad = Wad::findOrFail($id);
        $path = $wad->wadFile();

        if (!$path) {
            return redirect()->route('wad.show', $wad->id)
                ->with('error', 'The .wad file is not on the server. It has not been extracted, or was deleted to free space. Run wads:unzip to extract it.');
        }

        return Storage::disk('wads')->download($path, basename($path));
    }

    public function downloadZip($id)
    {
        $wad = Wad::findOrFail($id);
        $path = $wad->zipFile();

        if ($path) {
            return Storage::disk('zips')->download($path, basename($path));
        }

        // Not stored locally: send them to the idgames mirror instead.
        if ($url = $wad->mirrorZipUrl()) {
            return redirect()->away($url);
        }

        return redirect()->route('wad.show', $wad->id)
            ->with('error', 'Could not work out which idgames zip this WAD came from.');
    }

    public function updateDemos($id)
    {
        $wad = Wad::findOrFail($id);

        return $wad->updateDemos();
    }
}
