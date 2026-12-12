<?php
/**
 * Tournament Event Query Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Tournament\Ports;

use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\DTO\Tournament\Tournament_Event_DTO;
use Racketmanager\Domain\Tournament\Tournament;

/**
 * Tournament Event Query Interface.
 */
interface Tournament_Event_Query_Interface {
    /**
     * Get event identifiers that cannot be entered.
     *
     * @param Tournament $tournament        Tournament entity.
     * @param array      $event_identifiers Event identifiers.
     * @return array
     */
    public function get_unavailable_entry_events( Tournament $tournament, array $event_identifiers ): array;

    /**
     * Get events with details for tournament.
     *
     * @param int|null $tournament_id Tournament ID.
     * @return array
     */
    public function get_events_with_details_for_tournament( ?int $tournament_id ): array;

    /**
     * Get event details for tournament.
     *
     * @param Tournament      $tournament Tournament entity.
     * @param int|string|null $event_id   Event ID.
     * @return Tournament_Event_DTO|null
     */
    public function get_event_details_for_tournament( Tournament $tournament, null|int|string $event_id ): ?Tournament_Event_DTO;

    /**
     * Get events for tournament.
     *
     * @param int|null $tournament_id Tournament ID.
     * @return array
     */
    public function get_events_for_tournament( ?int $tournament_id ): array;
}
