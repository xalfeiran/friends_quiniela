<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GameResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'round_id' => $this->round_id,
            'away_team' => $this->awayTeam,
            'home_team' => $this->homeTeam,
            'starts_at' => $this->starts_at->toIso8601ZuluString(),
            'closes_at' => $this->closesAt()->toIso8601ZuluString(),
            'status' => $this->status,
            'away_score' => $this->away_score,
            'home_score' => $this->home_score,
            'winner_team_id' => $this->winnerTeamId(),
            'auto_sync' => $this->auto_sync,
            'locked' => $this->isLocked(),
        ];
    }
}
