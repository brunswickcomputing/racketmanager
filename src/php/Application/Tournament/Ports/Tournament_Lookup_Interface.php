<?php
/**
 * Tournament Lookup Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Tournament\Ports;

use Racketmanager\Domain\DTO\Tournament\Tournament_Details_DTO;
use Racketmanager\Domain\Tournament\Tournament;

/**
 * Tournament Lookup Interface.
 */
interface Tournament_Lookup_Interface {
    /**
     * Get tournament with details by name.
     *
     * @param string|null $name Tournament name.
     * @return Tournament_Details_DTO|null
     */
    public function get_tournament_with_details_by_name( ?string $name ): ?Tournament_Details_DTO;

    /**
     * Get tournament by name.
     *
     * @param string|null $name Tournament name.
     * @return Tournament|null
     */
    public function get_tournament_by_name( ?string $name ): ?Tournament;

    /**
     * Get tournament by identifier.
     *
     * @param null|string|int $tournament_id Tournament identifier.
     * @param string          $search_term   Search term column.
     * @return Tournament|null
     */
    public function get_tournament( null|string|int $tournament_id, string $search_term = 'id' ): ?Tournament;

    /**
     * Get active tournament.
     *
     * @param string|null $age_group Optional age group.
     * @return Tournament|null
     */
    public function get_active_tournament( ?string $age_group = null ): ?Tournament;

    /**
     * Get tournament with details.
     *
     * @param int|string|null $tournament_id Tournament ID.
     * @return Tournament_Details_DTO|null
     */
    public function get_tournament_with_details( int|string|null $tournament_id ): ?Tournament_Details_DTO;
}
