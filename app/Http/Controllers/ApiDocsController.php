<?php

namespace App\Http\Controllers;

use App\Support\ApiDocs;

class ApiDocsController extends Controller
{
    public function index()
    {
        return view('docs.api.index', ['endpoints' => ApiDocs::endpoints()]);
    }

    public function show(string $slug)
    {
        $endpoint = ApiDocs::find($slug);

        abort_unless($endpoint, 404);

        $examples = ApiDocs::examples();

        // Resolve each parameter's example key to a real value.
        $endpoint['params'] = array_map(fn ($param) => [
            ...$param,
            'value' => $examples[$param['example']] ?? $param['example'],
        ], $endpoint['params']);

        return view('docs.api.endpoint', compact('slug', 'endpoint'));
    }
}
