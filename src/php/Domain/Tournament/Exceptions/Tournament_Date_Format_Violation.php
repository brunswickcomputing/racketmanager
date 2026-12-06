<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Tournament\Exceptions;

use InvalidArgumentException;

/**
 * Domain exception thrown when a tournament schedule date has an invalid calendar format.
 */
class Tournament_Date_Format_Violation extends InvalidArgumentException {

    /**
     * Creates an exception for an invalid date field value.
     *
     * @param string $field The field that contains the invalid date.
     * @param string $type The expected or related field type.
     * @param string $date The invalid date value.
     *
     * @return void
     */
    public function __construct(
        public readonly string $field,
        public readonly string $type,
        public readonly string $date
    ) {
        parent::__construct(
            sprintf( 'Invalid date value for %s: "%s". Must be Y-m-d format.', $this->field, $this->date )
        );
    }
}
