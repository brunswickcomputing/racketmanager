<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Club\Ports;

use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\DTO\Club\Club_Details_DTO;

/**
 * Port interface for reading clubs.
 */
interface Club_Query_Service_Interface {
    /**
     * Get club by ID.
     *
     * @param mixed $club_id Club ID.
     * @return Club
     */
    public function get_club( mixed $club_id ): Club;

    /**
     * Get club by shortcode.
     *
     * @param mixed $club_id Club shortcode or ID.
     * @return Club
     */
    public function get_club_by_shortcode( mixed $club_id ): Club;

    /**
     * Get clubs.
     *
     * @param array $args Query arguments.
     * @return array|int
     */
    public function get_clubs( array $args = array() ): array|int;

    /**
     * Get clubs with details.
     *
     * @param array $args Query arguments.
     * @return array
     */
    public function get_clubs_with_details( array $args = array() ): array;

    /**
     * Get club details.
     *
     * @param int $club_id Club ID.
     * @return Club_Details_DTO
     */
    public function get_club_details( int $club_id ): Club_Details_DTO;
}
