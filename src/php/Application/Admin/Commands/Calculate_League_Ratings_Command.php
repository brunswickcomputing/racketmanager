<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

/**
 * Command to calculate league ratings.
 */
final readonly class Calculate_League_Ratings_Command {
    /**
     * Constructor.
     *
     * @param int|null $competition_id Competition id.
     * @param int|null $season Season.
     */
    public function __construct(
        public ?int $competition_id,
        public ?int $season
    ) {
    }
}
