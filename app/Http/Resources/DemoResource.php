<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Demo */
class DemoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            /** DSDA's demo ID. */
            'id' => (int) $this->id,
            /** DSDA category, e.g. "UV Max". */
            'category' => (string) $this->category,
            'player' => (string) $this->player,
            'engine' => (string) $this->engine,
            'note' => $this->note,
            /** Run time as shown on DSDA, e.g. "1:23.45". */
            'time' => (string) $this->time,
            'lmp_file' => $this->lmp_file,
            /** DSDA link to the zipped .lmp. */
            'lmp_url_zip' => (string) $this->lmp_url_zip,
            'lmp_text_file' => $this->lmp_text_file,
            'youtube_id' => $this->youtube_id,
            'youtube_link' => $this->youtube_link,
            'comment' => $this->comment,
            'version' => $this->version,
            'skill_number' => $this->skill_number === null ? null : (int) $this->skill_number,
            'mode_number' => $this->mode_number === null ? null : (int) $this->mode_number,
            'respawn' => $this->respawn === null ? null : (bool) $this->respawn,
            'fast' => $this->fast === null ? null : (bool) $this->fast,
            'nomonsters' => $this->nomonsters === null ? null : (bool) $this->nomonsters,
            'number_of_players' => $this->number_of_players === null ? null : (int) $this->number_of_players,
            'tics' => $this->tics === null ? null : (int) $this->tics,
            'seconds' => $this->seconds === null ? null : (int) $this->seconds,
        ];
    }
}
