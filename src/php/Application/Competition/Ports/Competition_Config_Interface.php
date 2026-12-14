<?php
/**
 * Competition_Config_Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Domain\Competition\Competition;
use stdClass;

/**
 * Competition configuration editing use case.
 */
interface Competition_Config_Interface {
    /**
     * Get competition by ID.
     *
     * @param int|string|null $competition_id Competition ID.
     * @return Competition
     */
    public function get_by_id( null|string|int $competition_id ): Competition;

    /**
     * Get events for a competition.
     *
     * @param int|string|null $competition_id Competition ID.
     * @param int|string|null $season         Season identifier.
     * @return array
     */
    public function get_events_for_competition( null|int|string $competition_id, null|int|string $season = null ): array;

    /**
     * Get rules options by competition type.
     *
     * @param string $type Competition type.
     * @return array
     */
    public function get_rules_options( string $type ): array;

    /**
     * Amend competition details.
     *
     * @param int      $competition_id Competition ID.
     * @param stdClass $config         Configuration object.
     * @return int
     * @throws Validation_Failed_Exception When the configuration is invalid.
     */
    public function amend_details( int $competition_id, stdClass $config ): int;
}
