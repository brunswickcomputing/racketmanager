<?php
/**
 * Tournament_Plan_Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Tournament\Ports;

use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Application\Tournament\DTO\Tournament_Finals_Config_Request_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Finals_Request_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Details_DTO;
use Racketmanager\Domain\Tournament\Tournament;

/**
 * Finals plan use case.
 */
interface Tournament_Plan_Interface {
    /**
     * Get tournament with details.
     *
     * @param int|string|null $tournament_id Tournament ID.
     * @return Tournament_Details_DTO|null
     */
    public function get_tournament_with_details( int|string|null $tournament_id ): ?Tournament_Details_DTO;

    /**
     * Get finals matches for tournament.
     *
     * @param int|null $tournament_id Tournament ID.
     * @return array
     */
    public function get_finals_matches_for_tournament( ?int $tournament_id ): array;

    /**
     * Reset plan for tournament.
     *
     * @param int|null $tournament_id Tournament ID.
     * @return bool
     */
    public function reset_plan_for_tournament( ?int $tournament_id ): bool;

    /**
     * Save finals plan for tournament.
     *
     * @param int|null                      $tournament_id Tournament ID.
     * @param Tournament_Finals_Request_DTO $request       Finals request DTO.
     * @return bool
     */
    public function save_finals_plan_for_tournament( ?int $tournament_id, Tournament_Finals_Request_DTO $request ): bool;

    /**
     * Set finals config for tournament.
     *
     * @param int|null                             $tournament_id Tournament ID.
     * @param Tournament_Finals_Config_Request_DTO $config        Finals config DTO.
     * @return bool
     * @throws Validation_Failed_Exception When the configuration is invalid.
     */
    public function set_finals_config_for_tournament( ?int $tournament_id, Tournament_Finals_Config_Request_DTO $config ): bool;
}
