<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Domain_Event_Interface;

final class Test_Named_Event implements Domain_Event_Interface {
    private DateTimeImmutable $occurred_on;

    public function __construct(
        private string $name,
        ?DateTimeImmutable $occurred_on = null
    ) {
        $this->occurred_on = $occurred_on ?? new DateTimeImmutable();
    }

    public function get_occurred_on(): DateTimeImmutable {
        return $this->occurred_on;
    }

    public function get_event_name(): string {
        return $this->name;
    }
}
