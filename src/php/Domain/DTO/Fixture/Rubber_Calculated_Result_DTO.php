<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Fixture;

/**
 * Data Transfer Object representing calculated points, winner, and loser for a rubber.
 */
readonly class Rubber_Calculated_Result_DTO {

    /**
     * Initialises the home and away values with optional winner and loser identifiers.
     *
     * @param float           $home Home points.
     * @param float           $away Away points.
     * @param int|string|null $winner Identifier of the winner.
     * @param int|string|null $loser Identifier of the loser.
     *
     * @return void
     */
    public function __construct(
        public float $home,
        public float $away,
        public int|string|null $winner,
        public int|string|null $loser
    ) {
    }
}
