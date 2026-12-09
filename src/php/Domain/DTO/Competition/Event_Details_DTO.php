<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Competition;

use Racketmanager\Domain\Shared\Json_Column;

/**
 * Class to implement the Event Details Data Transfer Object
 */
class Event_Details_DTO {
    public int $event_id;
    public string $event_name;
    public string $format;
    public int $num_leagues;
    public int $num_teams;
    public int $num_clubs;
    public int $num_players;
    public mixed $age_limit;
    public mixed $age_offset;

    /**
     * Initialises the event summary from persisted row data.
     *
     * Decodes the settings payload and casts numeric aggregate fields to integers before assigning object state.
     *
     * @param object{settings?: string|null, event_id: int|string, event_name: string, format: string, num_leagues: int|string, num_teams: int|string, num_clubs: int|string, num_players: int|string} $data Persisted event aggregate data.
     *
     * @return void
     */
    public function __construct( object $data ) {
        $settings          = Json_Column::decode_array( $data->settings ?? null );
        $this->event_id    = (int) $data->event_id;
        $this->event_name  = $data->event_name;
        $this->format      = $data->format;
        $this->age_limit   = $settings['age_limit'] ?? null;
        $this->age_offset  = $settings['age_offset'] ?? null;
        $this->num_leagues = (int) $data->num_leagues;
        $this->num_teams   = (int) $data->num_teams;
        $this->num_clubs   = (int) $data->num_clubs;
        $this->num_players = (int) $data->num_players;
    }
}
