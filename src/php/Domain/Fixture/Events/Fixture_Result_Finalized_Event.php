<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when a fixture result has been finalised.
 */
final readonly class Fixture_Result_Finalized_Event extends Abstract_Domain_Event {

    /**
     * Fixture_Result_Finalized_Event constructor.
     *
     * @param int               $fixture_id                 Fixture ID.
     * @param int|null          $league_id                  League ID.
     * @param string            $season                     Season string.
     * @param string|null       $competition_type           Competition type.
     * @param bool              $standings_update_requested Whether standings update was requested.
     * @param League|null       $league                     Associated league entity.
     * @param DateTimeImmutable $occurred_on                Event occurrence timestamp.
     */
    public function __construct(
        public int $fixture_id,
        public ?int $league_id,
        public string $season,
        public ?string $competition_type,
        public bool $standings_update_requested,
        public ?League $league,
        DateTimeImmutable $occurred_on,
    ) {
        parent::__construct( $occurred_on );
    }
}
