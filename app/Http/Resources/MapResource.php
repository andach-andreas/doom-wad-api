<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Map */
class MapResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            /** Lump name, e.g. "MAP01" or "E1M1". */
            'internal_name' => $this->internal_name,
            /** In-game title, when known. */
            'name' => $this->name ?: null,
            'things' => $this->count_things,
            'linedefs' => $this->count_linedefs,
            'sidedefs' => $this->count_sidedefs,
            'vertexes' => $this->count_vertexes,
            'sectors' => $this->count_sectors,
            /** Rendered overview of the map, when one has been generated. */
            'image_url' => $this->image_path ? $this->image_url : null,
            /** DSDA demos for this map. Only on the WAD endpoint. */
            'demos' => DemoResource::collection($this->whenLoaded('demos')),
        ];
    }
}
