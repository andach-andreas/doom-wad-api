@extends('template')

@section('title', 'API Docs')

@section('content')
    <x-andach-card>
        <x-slot:header>How it fits together</x-slot:header>

        <x-slot:body>
            <p>Each <strong>zip</strong> is one idgames upload, uniquely identified by its path, e.g. <code>doom2/megawads/scythe.zip</code>. It carries the idgames text file details (title, author, description) and lists the <strong>WADs</strong> inside it.</p>
            <ul class="mt-4 list-disc pl-6">
                <li>Most zips contain one WAD with the same name. That WAD is the zip's <em>primary</em> WAD (<code>is_primary: true</code>).</li>
                <li>If no WAD matches the zip's name, the primary is its only WAD. If it has several, the primary is the one with clearly the most maps. If neither applies, the zip has no primary WAD.</li>
                <li>Asking the WAD endpoint for a bare name (<code>smax</code>) returns the zip's <em>main</em> WAD: the one named after the zip, or its only WAD. It doesn't use the "most maps" rule, so a zip with several WADs and none named after it returns a 300 listing them.</li>
                <li>Zips with no WAD (<code>kind: "pk3"</code> for pk3/pk7 packages, <code>"other"</code> otherwise) are listed so you can see and download them, but they are not analysed.</li>
                <li><code>available</code> says whether the file is on this server right now. <code>download_url</code> is null when it isn't.</li>
            </ul>
            <p class="mt-4">Both endpoints take a bare name (<code>scythe</code>) or a full idgames path (<code>doom2/megawads/scythe</code>). Both are unauthenticated <code>GET</code> requests that return JSON.</p>
            <ul class="mt-4 list-disc pl-6">
                <li><strong>200</strong>: found. Identical copies of a zip in several folders count as one zip.</li>
                <li><strong>300</strong>: ambiguous. Several different zips share the name, or the zip has several WADs and none is named after it. The body is <code>{"message": "...", "candidates": [...]}</code>, and each candidate has a full <code>path</code> and an <code>api_url</code> to request instead.</li>
                <li><strong>404</strong>: not found, as <code>{"message": "..."}</code>.</li>
            </ul>
            <p class="mt-4">Apps that store a WAD for later should store its full <code>path</code>, which never becomes ambiguous.</p>
        </x-slot:body>
    </x-andach-card>

    <x-andach-card>
        <x-slot:header>Downloads</x-slot:header>

        <x-slot:body>
            <p>Files are plain HTTP downloads, laid out like idgames. Use the <code>download_url</code> from an API response, or build it from the path:</p>
            <pre class="mt-4">{{ url('/download/zips/doom2/megawads/scythe.zip') }}
{{ url('/download/wads/doom2/megawads/scythe/SCYTHE.WAD') }}</pre>
            <p class="mt-4">Check downloads against the <code>md5</code>/<code>sha1</code> in the API response. A file that isn't on this server returns a 404.</p>
        </x-slot:body>
    </x-andach-card>

    <x-andach-card>
        <x-slot:header>OpenAPI spec</x-slot:header>

        <x-slot:body>
            <p>The API is also described in <a href="https://www.openapis.org/" class="underline">OpenAPI 3.1</a>, generated from the code so it is always current. Import it into Postman or Insomnia, generate a client library, or hand it to any tool that reads OpenAPI.</p>
            <ul class="mt-4 list-disc pl-6">
                <li><a href="{{ url('/docs/api.json') }}" class="underline font-mono">{{ url('/docs/api.json') }}</a>: the machine-readable spec.</li>
                <li><a href="{{ url('/docs/api') }}" class="underline font-mono">{{ url('/docs/api') }}</a>: an interactive reference generated from it.</li>
            </ul>
            <p class="mt-4">Full paths contain slashes. Send them as-is (<code>/api/v1/zip/doom2/megawads/scythe.zip</code>); clients that encode them as <code>%2F</code> work too.</p>
        </x-slot:body>
    </x-andach-card>

    <x-andach-card>
        <x-slot:header>Endpoints</x-slot:header>

        <x-slot:body>
            <p class="mb-4">Each page describes one endpoint and has a <strong>Try it</strong> panel for sending a real request from your browser.</p>

            <x-andach-table>
                <thead>
                    <tr>
                        <th>Endpoint</th>
                        <th>Request</th>
                        <th>What it does</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($endpoints as $slug => $endpoint)
                    <tr class="border-t">
                        <td class="whitespace-nowrap"><a href="{{ route('endpoints.show', $slug) }}" class="underline">{{ $endpoint['title'] }}</a></td>
                        <td class="font-mono text-sm whitespace-nowrap">{{ $endpoint['method'] }} {{ $endpoint['path'] }}</td>
                        <td>{{ $endpoint['summary'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </x-andach-table>
        </x-slot:body>
    </x-andach-card>
@endsection
