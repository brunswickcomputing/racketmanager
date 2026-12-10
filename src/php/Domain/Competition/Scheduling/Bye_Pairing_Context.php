<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition\Scheduling;

/**
 * Encapsulates weekly mutable scheduling state and tracking during bye match replacement.
 */
final class Bye_Pairing_Context {
    /**
     * @param array $already_playing Map of division ID to team IDs scheduled in the current week: [div_id => [team_id => true]].
     * @param array $occupied_courts Map of court resources occupied in the current week: [resource => true].
     * @param array $home_teams      Map of team IDs playing at home in the current week: [team_id => true].
     * @param int   $week            The week number being processed.
     */
    public function __construct(
        private array $already_playing,
        private array $occupied_courts,
        private array $home_teams,
        public readonly int $week,
    ) {
    }

    /**
     * Checks if a team is already playing in the specified division this week.
     *
     * @param int|string $div_id  Division ID.
     * @param int        $team_id Team ID.
     *
     * @return bool True if playing, false otherwise.
     */
    public function is_team_playing( int|string $div_id, int $team_id ): bool {
        return ! empty( $this->already_playing[ $div_id ][ $team_id ] );
    }

    /**
     * Records that a team is playing in the specified division for this week.
     *
     * @param int|string $div_id  Division ID.
     * @param int        $team_id Team ID.
     */
    public function mark_team_playing( int|string $div_id, int $team_id ): void {
        $this->already_playing[ $div_id ][ $team_id ] = true;
    }

    /**
     * Records that a team is playing at home this week.
     *
     * @param int $team_id Team ID.
     */
    public function mark_team_home( int $team_id ): void {
        $this->home_teams[ $team_id ] = true;
    }

    /**
     * Marks a court resource as occupied this week.
     *
     * @param string $court_resource Court resource identifier.
     */
    public function mark_court_occupied( string $court_resource ): void {
        if ( 'N/A' !== $court_resource && '' !== $court_resource ) {
            $this->occupied_courts[ $court_resource ] = true;
        }
    }

    /**
     * Checks if a court resource is occupied this week.
     *
     * @param string $court_resource Court resource identifier.
     *
     * @return bool True if occupied, false otherwise.
     */
    public function is_court_occupied( string $court_resource ): bool {
        return 'N/A' !== $court_resource && ! empty( $this->occupied_courts[ $court_resource ] );
    }

    /**
     * Checks if a team is already playing at home this week.
     *
     * @param int $team_id Team ID.
     *
     * @return bool True if already playing home, false otherwise.
     */
    public function is_team_home( int $team_id ): bool {
        return ! empty( $this->home_teams[ $team_id ] );
    }
}
