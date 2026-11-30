<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Match;

/**
 * Domain helper for match statistics.
 *
 * @package RacketManager
 * @subpackage Domain\Match
 */
class Match_Stats {

    /**
     * Initialise empty match statistics structure.
     *
     * @return array{
     *     rubbers: array{home: int, away: int},
     *     sets: array{home: int, away: int},
     *     games: array{home: int, away: int}
     * }
     */
    public static function initialise(): array {
        return [
            'rubbers' => [
                'home' => 0,
                'away' => 0,
            ],
            'sets'    => [
                'home' => 0,
                'away' => 0,
            ],
            'games'   => [
                'home' => 0,
                'away' => 0,
            ],
        ];
    }
}
