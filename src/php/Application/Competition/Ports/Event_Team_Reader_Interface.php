<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Event;

/**
 * Reads the teams of an event.
 */
interface Event_Team_Reader_Interface {
    /**
     * Get teams for an event.
     *
     * @param Event $event Event entity.
     * @param array $args  Query arguments.
     * @return array|int
     */
    public function get_teams( Event $event, array $args = array() ): array|int;

    /**
     * Get team info in an event.
     *
     * @param Event $event   Event entity.
     * @param int   $team_id Team ID.
     * @return object|null
     */
    public function get_team_info( Event $event, int $team_id ): ?object;

    /**
     * Get teams info for an event.
     *
     * @param Event $event Event entity.
     * @param array $args  Query arguments.
     * @return array
     */
    public function get_teams_info( Event $event, array $args = array() ): array;
}
