<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition\Scheduling;

/**
 * Scoped mutable run state and metadata for bye match replacement across a scheduling run.
 */
final class Bye_Replacement_Run {
    /**
     * @param array $schedule       Schedule data keyed by division ID: [div_id => ['weeks' => [...]]].
     * @param array $home_counts    Home match counts keyed by division ID: [div_id => [team_id => count]].
     * @param array $meeting_counts Head-to-head meeting counts: [div_id => [pair_key => [team_id => count]]].
     * @param array $team_resources Team court resources: [div_id => [team_id => resource]].
     * @param array $match_dates    Season match dates keyed by week index.
     */
    public function __construct(
        public array $schedule,
        public array $home_counts,
        public array $meeting_counts,
        public readonly array $team_resources,
        public readonly array $match_dates,
    ) {
    }

    /**
     * Records a scheduled match fixture replacing a bye.
     *
     * @param int|string          $div_id    Division ID.
     * @param int                 $week      Week number.
     * @param int                 $match_idx Match index in the week's fixture list.
     * @param Scheduled_Match_DTO $match     Scheduled match fixture.
     */
    public function record_match( int|string $div_id, int $week, int $match_idx, Scheduled_Match_DTO $match ): void {
        $this->schedule[ $div_id ]['weeks'][ $week ][ $match_idx ] = $match;
    }

    /**
     * Increments home match count for a team in a division.
     *
     * @param int|string $div_id  Division ID.
     * @param int        $team_id Home team ID.
     */
    public function increment_home_count( int|string $div_id, int $team_id ): void {
        $this->home_counts[ $div_id ][ $team_id ] = ( $this->home_counts[ $div_id ][ $team_id ] ?? 0 ) + 1;
    }

    /**
     * Increments head-to-head meeting count for a home team in a division pair.
     *
     * @param int|string $div_id   Division ID.
     * @param string     $pair_key Normalized pair key.
     * @param int        $home_id  Home team ID.
     * @param int        $away_id  Away team ID.
     */
    public function increment_meeting_count( int|string $div_id, string $pair_key, int $home_id, int $away_id ): void {
        if ( ! isset( $this->meeting_counts[ $div_id ][ $pair_key ] ) ) {
            $this->meeting_counts[ $div_id ][ $pair_key ] = [
                $home_id => 0,
                $away_id => 0,
            ];
        }
        ++$this->meeting_counts[ $div_id ][ $pair_key ][ $home_id ];
    }

    /**
     * Removes specified match indices for a given week and re-indexes.
     *
     * @param int   $week            Week number.
     * @param array $removed_indexes Map of division ID to list of match indices to remove.
     */
    public function remove_matches( int $week, array $removed_indexes ): void {
        foreach ( $removed_indexes as $div_id => $indexes ) {
            foreach ( $indexes as $idx ) {
                unset( $this->schedule[ $div_id ]['weeks'][ $week ][ $idx ] );
            }
            $this->schedule[ $div_id ]['weeks'][ $week ] = array_values( $this->schedule[ $div_id ]['weeks'][ $week ] );
        }
    }
}
