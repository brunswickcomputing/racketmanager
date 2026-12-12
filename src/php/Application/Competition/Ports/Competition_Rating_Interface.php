<?php
/**
 * Competition Rating Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Competition;

/**
 * Competition Rating Interface.
 */
interface Competition_Rating_Interface {
    /**
     * Calculate team ratings for a competition season.
     *
     * @param int|null $competition_id Competition ID.
     * @param int|null $season         Season identifier.
     * @return void
     */
    public function calculate_team_ratings( ?int $competition_id, ?int $season ): void;
}
