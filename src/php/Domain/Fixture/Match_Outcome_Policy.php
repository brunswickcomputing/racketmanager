<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture;

/**
 * Pure domain policy for resolving match/fixture outcomes (winner and loser),
 * handling points comparison, special match statuses (walkover, retired, shared, withdrawn),
 * and knockout byes / placeholders.
 *
 * @package RacketManager
 * @subpackage Domain\Fixture
 */
final class Match_Outcome_Policy {

    /**
     * Determines winning and losing team/player identifiers based on points, team IDs,
     * fixture status, and optional custom outcome flags.
     *
     * @param float      $home_points  Points scored by home team.
     * @param float      $away_points  Points scored by away team.
     * @param int|string $home_team_id Home team identifier (int, numeric string, bye '-1', or bracket placeholder).
     * @param int|string $away_team_id Away team identifier (int, numeric string, bye '-1', or bracket placeholder).
     * @param int|null   $status       Optional fixture status.
     * @param array      $custom       Optional custom outcome flags (walkover, retired, withdrawn, share).
     *
     * @return array{winner_id: int|string, loser_id: int|string}
     */
    public static function determine_winner_and_loser(
        float $home_points,
        float $away_points,
        int|string $home_team_id,
        int|string $away_team_id,
        ?int $status = null,
        array $custom = []
    ): array {
        return match ( true ) {
            self::is_withdrawn( $status, $custom )       => [
                'winner_id' => -1,
                'loser_id'  => -1,
            ],
            self::is_walkover( $status, $custom )        => self::resolve_walkover( $home_points, $away_points, $home_team_id, $away_team_id, $custom ),
            self::is_retired( $status, $custom )         => self::resolve_retired( $home_team_id, $away_team_id, $custom ),
            self::is_shared( $status, $custom )          => [
                'winner_id' => -1,
                'loser_id'  => -1,
            ],
            self::is_bye( $home_team_id, $away_team_id ) => self::resolve_bye( $home_team_id, $away_team_id ),
            default                                      => self::determine_points_outcome( $home_points, $away_points, $home_team_id, $away_team_id ),
        };
    }

    /**
     * Checks if the fixture outcome is withdrawn.
     *
     * @param int|null $status Optional fixture status.
     * @param array    $custom Custom outcome flags.
     *
     * @return bool True if withdrawn, false otherwise.
     */
    public static function is_withdrawn( ?int $status, array $custom = [] ): bool {
        return Fixture_Status_Policy::is_withdrawn( $status ) || ! empty( $custom['withdrawn'] );
    }

    /**
     * Checks if the fixture outcome is a walkover.
     *
     * @param int|null $status Optional fixture status.
     * @param array    $custom Custom outcome flags.
     *
     * @return bool True if walkover, false otherwise.
     */
    public static function is_walkover( ?int $status, array $custom = [] ): bool {
        return Fixture_Status_Policy::is_walkover( $status ) || ! empty( $custom['walkover'] );
    }

    /**
     * Checks if the fixture outcome is a retirement.
     *
     * @param int|null $status Optional fixture status.
     * @param array    $custom Custom outcome flags.
     *
     * @return bool True if retired, false otherwise.
     */
    public static function is_retired( ?int $status, array $custom = [] ): bool {
        return Fixture_Status_Policy::is_retired( $status ) || ! empty( $custom['retired'] );
    }

    /**
     * Checks if the fixture outcome is shared.
     *
     * @param int|null $status Optional fixture status.
     * @param array    $custom Custom outcome flags.
     *
     * @return bool True if shared, false otherwise.
     */
    public static function is_shared( ?int $status, array $custom = [] ): bool {
        return Fixture_Status_Policy::is_shared( $status ) || ! empty( $custom['share'] );
    }

    /**
     * Checks if either team in the fixture is a bye placeholder (-1).
     *
     * @param int|string $home_team_id Home team identifier.
     * @param int|string $away_team_id Away team identifier.
     *
     * @return bool True if either team is a bye placeholder, false otherwise.
     */
    public static function is_bye( int|string $home_team_id, int|string $away_team_id ): bool {
        return '-1' === (string) $home_team_id || '-1' === (string) $away_team_id;
    }

    /**
     * Resolves the outcome for a walkover fixture.
     *
     * @param float      $home_points  Points scored by home team.
     * @param float      $away_points  Points scored by away team.
     * @param int|string $home_team_id Home team identifier.
     * @param int|string $away_team_id Away team identifier.
     * @param array      $custom       Custom outcome flags.
     *
     * @return array{winner_id: int|string, loser_id: int|string}
     */
    public static function resolve_walkover(
        float $home_points,
        float $away_points,
        int|string $home_team_id,
        int|string $away_team_id,
        array $custom
    ): array {
        return match ( $custom['walkover'] ?? '' ) {
            'home'  => [
                'winner_id' => $home_team_id,
                'loser_id'  => $away_team_id,
            ],
            'away'  => [
                'winner_id' => $away_team_id,
                'loser_id'  => $home_team_id,
            ],
            default => self::determine_points_outcome( $home_points, $away_points, $home_team_id, $away_team_id ),
        };
    }

    /**
     * Resolves the outcome for a retired fixture.
     *
     * @param int|string $home_team_id Home team identifier.
     * @param int|string $away_team_id Away team identifier.
     * @param array      $custom       Custom outcome flags.
     *
     * @return array{winner_id: int|string, loser_id: int|string}
     */
    public static function resolve_retired(
        int|string $home_team_id,
        int|string $away_team_id,
        array $custom
    ): array {
        return match ( $custom['retired'] ?? '' ) {
            'away'  => [
                'winner_id' => $home_team_id,
                'loser_id'  => $away_team_id,
            ],
            'home'  => [
                'winner_id' => $away_team_id,
                'loser_id'  => $home_team_id,
            ],
            default => [
                'winner_id' => 0,
                'loser_id'  => 0,
            ],
        };
    }

    /**
     * Resolves the outcome for a bye fixture.
     *
     * @param int|string $home_team_id Home team identifier.
     * @param int|string $away_team_id Away team identifier.
     *
     * @return array{winner_id: int|string, loser_id: int|string}
     */
    public static function resolve_bye(
        int|string $home_team_id,
        int|string $away_team_id
    ): array {
        return match ( true ) {
            '-1' === (string) $home_team_id => [
                'winner_id' => $away_team_id,
                'loser_id'  => 0,
            ],
            default                         => [
                'winner_id' => $home_team_id,
                'loser_id'  => 0,
            ],
        };
    }

    /**
     * Determines winner and loser based on points scored.
     *
     * @param float      $home_points  Points scored by home team.
     * @param float      $away_points  Points scored by away team.
     * @param int|string $home_team_id Home team identifier.
     * @param int|string $away_team_id Away team identifier.
     *
     * @return array{winner_id: int|string, loser_id: int|string}
     */
    public static function determine_points_outcome(
        float $home_points,
        float $away_points,
        int|string $home_team_id,
        int|string $away_team_id
    ): array {
        return match ( true ) {
            $home_points > $away_points => [
                'winner_id' => $home_team_id,
                'loser_id'  => $away_team_id,
            ],
            $home_points < $away_points => [
                'winner_id' => $away_team_id,
                'loser_id'  => $home_team_id,
            ],
            default                     => [
                'winner_id' => -1,
                'loser_id'  => -1,
            ],
        };
    }
}
