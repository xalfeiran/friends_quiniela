<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Enums\RoundKind;
use App\Models\Round;
use App\Models\Season;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Lee el marcador público de ESPN. Es gratuito y sin clave, pero NO oficial: puede cambiar sin aviso.
 *
 * Todo lo específico de ESPN vive aquí. Para usar otro proveedor basta otra clase con el mismo gamesFor().
 */
class EspnScoreboard
{
    private const URL = 'https://site.api.espn.com/apis/site/v2/sports/football/nfl/scoreboard';

    /** Donde ESPN abrevia distinto que nuestra tabla teams. */
    private const ALIASES = ['WSH' => 'WAS'];

    /**
     * Partidos con los dos equipos y la hora ya definidos.
     *
     * @return list<array{external_id: string, away: string, home: string, starts_at: Carbon, status: GameStatus, away_score: ?int, home_score: ?int}>
     */
    public function gamesFor(Season $season, Round $round): array
    {
        [$type, $week] = match ($round->kind) {
            RoundKind::Regular => [2, $round->position],
            RoundKind::WildCard => [3, 1],
            RoundKind::Divisional => [3, 2],
            RoundKind::Conference => [3, 3],
            RoundKind::SuperBowl => [3, 5], // la 4 es el Pro Bowl
        };

        $events = Http::acceptJson()->timeout(10)->retry(2, 500)
            ->get(self::URL, ['seasontype' => $type, 'week' => $week, 'dates' => $season->year])
            ->throw()->json('events');
        if (! is_array($events)) {
            throw new RuntimeException('La respuesta de ESPN no tiene el formato esperado.');
        }

        return array_values(array_filter(array_map($this->parse(...), $events)));
    }

    private function parse(array $event): ?array
    {
        $competition = $event['competitions'][0] ?? [];
        $teams = collect($competition['competitors'] ?? [])->keyBy('homeAway');
        $away = $teams['away']['team']['abbreviation'] ?? 'TBD';
        $home = $teams['home']['team']['abbreviation'] ?? 'TBD';

        // Sin hora confirmada ESPN manda medianoche; importarla cerraría las predicciones antes de tiempo.
        if ($away === 'TBD' || $home === 'TBD' || ! ($competition['timeValid'] ?? $event['timeValid'] ?? true)) {
            return null;
        }

        $type = $event['status']['type'] ?? [];
        $status = match (true) {
            ($type['completed'] ?? false) === true => GameStatus::Final,
            ($type['state'] ?? '') === 'in' => GameStatus::Live,
            default => GameStatus::Scheduled,
        };
        $score = fn (string $side) => $status === GameStatus::Scheduled ? null : (int) $teams[$side]['score'];

        return [
            'external_id' => 'espn:'.$event['id'],
            'away' => self::ALIASES[$away] ?? $away,
            'home' => self::ALIASES[$home] ?? $home,
            'starts_at' => Carbon::parse($event['date'])->utc(),
            'status' => $status,
            'away_score' => $score('away'),
            'home_score' => $score('home'),
        ];
    }
}
