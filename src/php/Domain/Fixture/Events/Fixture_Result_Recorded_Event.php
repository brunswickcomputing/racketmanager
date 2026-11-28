<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when a fixture result has been recorded.
 */
final readonly class Fixture_Result_Recorded_Event extends Abstract_Domain_Event {

    /**
     * @param int                    $fixture_id   Fixture ID.
     * @param int|null               $league_id    League ID.
     * @param string|null            $season       Season identifier.
     * @param float                  $home_points  Points awarded to home team.
     * @param float                  $away_points  Points awarded to away team.
     * @param int|null               $winner_id    Winning team or player ID.
     * @param int|null               $loser_id     Losing team or player ID.
     * @param bool                   $is_walkover  Whether the result is a walkover.
     * @param array                  $sets         Set scores array.
     * @param int|null               $home_team_id Home team ID.
     * @param int|null               $away_team_id Away team ID.
     * @param DateTimeImmutable|null $occurred_on  Timestamp when event occurred.
     */
    public function __construct(
        public int $fixture_id,
        public ?int $league_id,
        public ?string $season,
        public float $home_points,
        public float $away_points,
        public ?int $winner_id = null,
        public ?int $loser_id = null,
        public bool $is_walkover = false,
        public array $sets = array(),
        public ?int $home_team_id = null,
        public ?int $away_team_id = null,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
    }
}
