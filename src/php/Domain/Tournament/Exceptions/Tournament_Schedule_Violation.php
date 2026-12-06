<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Tournament\Exceptions;

use InvalidArgumentException;

/**
 * Domain exception thrown when tournament schedule dates violate ordering constraints.
 */
class Tournament_Schedule_Violation extends InvalidArgumentException {

    /**
     * Creates an exception for an invalid tournament schedule date order.
     *
     * @param string $field The schedule field associated with the invalid date.
     * @param string $type The current date type being validated.
     * @param string $previous_type The previous date type that must occur before the current date.
     * @param string $date The current date value.
     * @param string $previous_date The previous date value.
     *
     * @return void
     */
    public function __construct(
        public readonly string $field,
        public readonly string $type,
        public readonly string $previous_type,
        public readonly string $date,
        public readonly string $previous_date
    ) {
        parent::__construct(
            sprintf(
                'Invalid tournament schedule: %s date "%s" cannot be on or before %s date "%s".',
                $this->type,
                $this->date,
                $this->previous_type,
                $this->previous_date
            )
        );
    }
}
