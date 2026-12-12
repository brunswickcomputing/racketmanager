<?php
/**
 * Tournament Player Query Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Tournament\Ports;

use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\DTO\Tournament\Tournament_Player_Event_Details_DTO;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Tournament\Tournament;

/**
 * Tournament Player Query Interface.
 */
interface Tournament_Player_Query_Interface {
    /**
     * Get player entry for event.
     *
     * @param int $event_id  Event ID.
     * @param int $player_id Player ID.
     * @param int $season    Season.
     * @return Tournament_Player_Event_Details_DTO|null
     */
    public function get_player_entry_for_event( int $event_id, int $player_id, int $season ): ?Tournament_Player_Event_Details_DTO;

    /**
     * Get tournament event entry details for player.
     *
     * @param int|null $player_id     Player ID.
     * @param int|null $tournament_id Tournament ID.
     * @return array
     */
    public function get_tournament_event_entry_details_for_player( ?int $player_id, ?int $tournament_id ): array;

    /**
     * Get players for tournament.
     *
     * @param int|null    $tournament_id Tournament ID.
     * @param string|null $status        Entry status.
     * @return array|null
     */
    public function get_players_for_tournament( ?int $tournament_id, ?string $status = null ): ?array;

    /**
     * Get categorised players for tournament.
     *
     * @param int|null $tournament_id Tournament ID.
     * @return array
     */
    public function get_categorized_players_for_tournament( ?int $tournament_id ): array;

    /**
     * Get player details for tournament.
     *
     * @param Tournament      $tournament   Tournament entity.
     * @param int|string|null $player_input Player ID or name.
     * @return Player|null
     */
    public function get_player_details_for_tournament( Tournament $tournament, null|int|string $player_input ): ?Player;

    /**
     * Get statistics for a player by tournament.
     *
     * @param Player $player  Player entity.
     * @param array  $matches Matches array.
     * @return array
     */
    public function get_statistics_for_a_player_by_tournament( Player $player, array $matches ): array;
}
