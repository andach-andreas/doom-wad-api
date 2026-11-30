@extends('template')

@section('content')
    <div class="container mx-auto p-4">
        @if (session('error'))
            <div class="mb-4 rounded border border-red-300 bg-red-50 p-4 text-red-800">{{ session('error') }}</div>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-4 mb-4">
            <h1 class="text-2xl font-bold">{{ $wad->title ?? $wad->filename }}</h1>

            @if ($wad->foldername)
                <form method="POST" action="{{ route('admin.commands.store') }}">
                    @csrf
                    <input type="hidden" name="command" value="dsda:sync">
                    <input type="hidden" name="argument" value="{{ $wad->foldername }}">
                    <button type="submit" class="rounded bg-slate-800 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                        Sync from DSDA
                    </button>
                </form>
            @endif
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <p><strong>Filename:</strong> {{ $wad->filename_with_extension }}</p>
                <p><strong>Author:</strong> {{ $wad->author }}</p>
                <p><strong>Release Date:</strong> {{ $wad->release_date }}</p>
                <p><strong>IWAD:</strong> {{ $wad->iwad }}</p>
                <p><strong>Primary Purpose:</strong> {{ $wad->primary_purpose }}</p>
                <p><strong>Game:</strong> {{ $wad->game }}</p>
                <p><strong>Complevel:</strong> {{ $wad->complevel }}</p>
            </div>
            <div>
                <p><strong>Maps:</strong> {{ $wad->maps_count }}</p>
                <p><strong>Linedefs:</strong> {{ $wad->linedefs_count }}</p>
                <p><strong>Sectors:</strong> {{ $wad->sectors_count }}</p>
                <p><strong>Textures:</strong> {{ $wad->textures_count }}</p>
                <p><strong>Things:</strong> {{ $wad->things_count }}</p>
            </div>
        </div>

        @php
            $wadFile = $wad->wadFile();
            $zipFile = $wad->zipFile();
        @endphp

        <div class="mt-6">
            <h2 class="text-xl font-semibold">Files</h2>

            <div class="mt-2 flex flex-wrap items-center gap-3">
                <span class="w-12 font-semibold">WAD</span>
                @if ($wadFile)
                    <span class="inline-block rounded-full px-2 py-0.5 text-xs font-semibold bg-green-100 text-green-800">extracted</span>
                    <span class="font-mono text-sm">{{ $wadFile }}</span>
                    <span class="text-sm">({{ \App\Models\Wad::humanFileSize('wads', $wadFile) }})</span>
                    <a href="{{ route('wad.download.wad', $wad->id) }}" class="rounded bg-slate-800 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                        Download WAD
                    </a>
                @else
                    <span class="inline-block rounded-full px-2 py-0.5 text-xs font-semibold bg-red-100 text-red-800">not extracted</span>
                    <span class="text-sm">Not on the server: never extracted, or deleted to free space. Run wads:unzip to extract it.</span>
                @endif
            </div>

            <div class="mt-2 flex flex-wrap items-center gap-3">
                <span class="w-12 font-semibold">ZIP</span>
                @if ($zipFile)
                    <span class="inline-block rounded-full px-2 py-0.5 text-xs font-semibold bg-green-100 text-green-800">on server</span>
                    <span class="font-mono text-sm">{{ $zipFile }}</span>
                    <span class="text-sm">({{ \App\Models\Wad::humanFileSize('zips', $zipFile) }})</span>
                    <a href="{{ route('wad.download.zip', $wad->id) }}" class="rounded bg-slate-800 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                        Download ZIP
                    </a>
                @elseif ($wad->mirrorZipUrl())
                    <span class="inline-block rounded-full px-2 py-0.5 text-xs font-semibold bg-amber-100 text-amber-800">not on server</span>
                    <span class="font-mono text-sm">{{ $wad->zipName() }}</span>
                    <a href="{{ $wad->mirrorZipUrl() }}" class="rounded bg-slate-800 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                        Download ZIP from idgames
                    </a>
                @else
                    <span class="inline-block rounded-full px-2 py-0.5 text-xs font-semibold bg-red-100 text-red-800">unknown</span>
                    <span class="text-sm">Could not work out which idgames zip this came from ({{ $wad->idgames_path }}).</span>
                @endif
            </div>
        </div>

        <div class="mt-6">
            <h2 class="text-xl font-semibold">Description</h2>
            <p class="mt-2 whitespace-pre-line">{{ $wad->description }}</p>
        </div>
    </div>
@endsection
