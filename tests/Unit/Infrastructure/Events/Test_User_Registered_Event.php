<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

final readonly class Test_User_Registered_Event extends Abstract_Domain_Event {
    public function __construct(
        public int $user_id,
        ?DateTimeImmutable $occurred_on = null
    ) {
        parent::__construct( $occurred_on ?? new DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }
}
