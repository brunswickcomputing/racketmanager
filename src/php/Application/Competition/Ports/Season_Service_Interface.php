<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

/**
 * Port interface for season listing used by Admin screens.
 */
interface Season_Service_Interface {
    /**
     * Retrieves all available seasons.
     *
     * @return array List of season instances.
     */
    public function get_all_seasons(): array;
}
