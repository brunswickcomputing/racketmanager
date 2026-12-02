<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Export;

/**
 * Defines filter criteria used to scope exported data by league, competition,
 * season, club, team, date range, and output format.
 */
class Export_Criteria {
    public ?int $league_id;
    public ?int $competition_id;
    public mixed $season;
    public ?int $club_id;
    public ?int $team_id;
    public mixed $date_from;
    public mixed $date_to;
    public mixed $format;

    /**
     * Initialises the instance with optional filtering arguments.
     *
     * @param array $args Optional arguments used to populate the instance.
     *
     * @return void
     */
    public function __construct( array $args = array() ) {
        $this->league_id      = isset( $args['league_id'] ) ? (int) $args['league_id'] : null;
        $this->competition_id = isset( $args['competition_id'] ) ? (int) $args['competition_id'] : null;
        $this->season         = isset( $args['season'] ) && is_scalar( $args['season'] ) ? trim( (string) $args['season'] ) : null;
        $this->club_id        = isset( $args['club_id'] ) ? (int) $args['club_id'] : null;
        $this->team_id        = isset( $args['team_id'] ) ? (int) $args['team_id'] : null;
        $this->date_from      = isset( $args['date_from'] ) && is_scalar( $args['date_from'] ) ? trim( (string) $args['date_from'] ) : null;
        $this->date_to        = isset( $args['date_to'] ) && is_scalar( $args['date_to'] ) ? trim( (string) $args['date_to'] ) : null;
        $this->format         = isset( $args['format'] ) && is_scalar( $args['format'] ) ? trim( (string) $args['format'] ) : null;
    }
}
