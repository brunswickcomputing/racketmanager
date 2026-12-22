<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\DTOs;

/**
 * The read model for the list of legs of a tie.
 */
final readonly class Fixture_Leg_List_Read_Model {
    /**
     * Initialise the leg list read model.
     *
     * @param string      $event_name Event name.
     * @param string      $event_url  Event URL.
     * @param string|null $heading    Round or match day heading.
     * @param string      $home_team  Home team name.
     * @param string      $home_team_url Home team URL.
     * @param string      $away_team  Away team name.
     * @param string      $away_team_url Away team URL.
     * @param array       $legs       Legs, each with leg, date and url keys.
     */
    public function __construct(
        public string $event_name,
        public string $event_url,
        public ?string $heading,
        public string $home_team,
        public string $home_team_url,
        public string $away_team,
        public string $away_team_url,
        public array $legs
    ) {}
}
