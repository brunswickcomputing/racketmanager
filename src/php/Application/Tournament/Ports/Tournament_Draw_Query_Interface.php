<?php
/**
 * Tournament Draw Query Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Tournament\Ports;

use Racketmanager\Application\Tournament\DTO\Tournament_Draw_Data_DTO;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Tournament\Tournament;

/**
 * Tournament Draw Query Interface.
 */
interface Tournament_Draw_Query_Interface {
    /**
     * Get draw details for tournament.
     *
     * @param Tournament      $tournament Tournament entity.
     * @param int|string|null $event_id   Event ID.
     * @return Event|null
     */
    public function get_draw_details_for_tournament( Tournament $tournament, null|int|string $event_id ): ?Event;

    /**
     * Get leagues by event for tournament.
     *
     * @param int|null $tournament_id Tournament ID.
     * @return array
     */
    public function get_leagues_by_event_for_tournament( ?int $tournament_id ): array;

    /**
     * Calculate default match dates for tournament.
     *
     * @param Tournament  $tournament  Tournament entity.
     * @param Competition $competition Competition entity.
     * @return array
     */
    public function calculate_default_match_dates( Tournament $tournament, Competition $competition ): array;

    /**
     * Get draw data.
     *
     * @param Tournament  $tournament   Tournament entity.
     * @param object      $league       League entity/object.
     * @param array       $query        Query parameters.
     * @param array       $post         Post parameters.
     * @param string|null $tab_override Optional tab override.
     * @return Tournament_Draw_Data_DTO
     */
    public function get_draw_data( Tournament $tournament, object $league, array $query, array $post, ?string $tab_override = null ): Tournament_Draw_Data_DTO;
}
