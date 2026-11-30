{{-- Whether the extracted .wad and its source zip are on the server, linking to downloads. --}}
@php($badge = 'inline-block rounded-full px-2 py-0.5 text-xs font-semibold')

@if ($wad->wadFile())
    <a href="{{ route('wad.download.wad', $wad->id) }}" title="Extracted. Click to download the .wad"
       class="{{ $badge }} bg-green-100 text-green-800">WAD ↓</a>
@else
    <span title="Not extracted (or deleted to free space)" class="{{ $badge }} bg-red-100 text-red-800">no WAD</span>
@endif

@if ($wad->zipFile())
    <a href="{{ route('wad.download.zip', $wad->id) }}" title="On the server. Click to download the zip"
       class="{{ $badge }} bg-green-100 text-green-800">ZIP ↓</a>
@elseif ($wad->mirrorZipUrl())
    <a href="{{ $wad->mirrorZipUrl() }}" title="Not on the server. Click to download from the idgames mirror"
       class="{{ $badge }} bg-amber-100 text-amber-800">ZIP ↗</a>
@else
    <span title="Source zip unknown" class="{{ $badge }} bg-slate-200 text-slate-700">no ZIP</span>
@endif
