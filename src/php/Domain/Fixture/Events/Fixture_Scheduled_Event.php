<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when a fixture has been scheduled.
 */
final readonly class Fixture_Scheduled_Event extends Abstract_Domain_Event {

    /**
     * @param int                    $fixture_id   Fixture ID.
     * @param int|null               $league_id    League ID.
     * @param int|null               $home_team_id Home team ID.
     * @param int|null               $away_team_id Away team ID.
     * @param string                 $match_date   Match date (YYYY-MM-DD).
     * @param string|null            $match_time   Match time (HH:MM).
     * @param string|null            $location     Venue or court location.
     * @param int|null               $match_day    Match day or round index.
     * @param DateTimeImmutable|null $occurred_on  Timestamp when event occurred.
     */
    public function __construct(
        public int $fixture_id,
        public ?int $league_id,
        public ?int $home_team_id,
        public ?int $away_team_id,
        public string $match_date,
        public ?string $match_time = null,
        public ?string $location = null,
        public ?int $match_day = null,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
    }
}
