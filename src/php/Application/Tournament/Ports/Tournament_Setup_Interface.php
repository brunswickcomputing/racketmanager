<?php
/**
 * Tournament_Setup_Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Tournament\Ports;

use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Application\Tournament\DTO\Championship_Rounds_Request_DTO;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\DTO\Tournament\Tournament_Details_DTO;
use Racketmanager\Domain\Tournament\Tournament;

/**
 * Tournament setup (dates and ratings) use case.
 */
interface Tournament_Setup_Interface {
    /**
     * Get tournament with details.
     *
     * @param int|string|null $tournament_id Tournament ID.
     * @return Tournament_Details_DTO|null
     */
    public function get_tournament_with_details( int|string|null $tournament_id ): ?Tournament_Details_DTO;

    /**
     * Calculate default match dates for tournament.
     *
     * @param Tournament  $tournament  Tournament entity.
     * @param Competition $competition Competition entity.
     * @return array
     */
    public function calculate_default_match_dates( Tournament $tournament, Competition $competition ): array;

    /**
     * Calculate player team rating for tournament.
     *
     * @param int|null $tournament_id Tournament ID.
     * @return bool
     */
    public function calculate_player_team_rating_for_tournament( ?int $tournament_id ): bool;

    /**
     * Set round dates for tournament.
     *
     * @param int|null                        $tournament_id Tournament ID.
     * @param Championship_Rounds_Request_DTO $request       Championship rounds request DTO.
     * @return bool|int
     * @throws Validation_Failed_Exception When a round date is missing or out of order.
     */
    public function set_round_dates_for_tournament( ?int $tournament_id, Championship_Rounds_Request_DTO $request ): bool|int;
}
