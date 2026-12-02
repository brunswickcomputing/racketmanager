<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture;

use DateTimeImmutable;
use Stringable;

/**
 * Represents a fixture date as an immutable value object.
 *
 * Preserves the original date string while optionally exposing a parsed
 * DateTimeImmutable instance when the value matches one of the supported
 * calendar date formats.
 */
final readonly class Fixture_Date implements Stringable {
    /**
     * Initialises the instance with the raw value and optional calendar date.
     *
     * @param string                 $raw Raw value.
     * @param DateTimeImmutable|null $calendar_date Calendar date, or null when not available.
     *
     * @return void
     */
    private function __construct( private string $raw, private ?DateTimeImmutable $calendar_date ) {}

    /**
     * Creates an instance from a raw string value, parsing a calendar date when the value matches a supported date format.
     *
     * @param string $raw Raw string value to store and attempt to parse as a calendar date.
     *
     * @return self Instance containing the raw value and parsed calendar date when available.
     */
    public static function from_string( string $raw ): self {
        $calendar_date = null;
        foreach ( array( '!Y-m-d', '!Y-m-d H:i:s', '!Y-m-d H:i', '!Y-m-d\TH:i:s', '!Y-m-d\TH:i:sP', '!Y-m-d\TH:iP' ) as $format ) {
            $date = DateTimeImmutable::createFromFormat( $format, $raw );
            if ( false !== $date && false === DateTimeImmutable::getLastErrors() ) {
                $calendar_date = $date;
                break;
            }
        }
        return new self( $raw, $calendar_date );
    }

    /**
     * Returns the calendar date associated with the instance, if available.
     *
     * @return DateTimeImmutable|null Calendar date, or null when not available.
     */
    public function calendar_date(): ?DateTimeImmutable {
        return $this->calendar_date;
    }

    /**
     * Returns the raw value as a string.
     *
     * @return string Raw value.
     */
    public function to_string(): string {
        return $this->raw;
    }

    /**
     * Returns the raw string representation of this instance.
     *
     * @return string The raw value.
     */
    public function __toString(): string {
        return $this->raw;
    }
}
