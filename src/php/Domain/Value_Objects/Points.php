<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Value_Objects;

use InvalidArgumentException;
use Stringable;

/**
 * Represents an immutable points value backed by its original string representation.
 *
 * Numeric input is retained as a finite numeric value when possible, while non-numeric raw values remain available without being coerced.
 */
final readonly class Points implements Stringable {
    /**
     * Initialises the value object with its raw representation and optional numeric value.
     *
     * @param string     $raw The raw string representation.
     * @param float|null $number The numeric value, or null when unavailable.
     *
     * @return void
     */
    private function __construct( private string $raw, private ?float $number ) {}

    /**
     * Creates an instance from a string, integer, or float value, preserving the raw value and deriving a numeric value when possible.
     *
     * @param string|int|float $value Value to convert into an instance.
     *
     * @return self Instance containing the raw value and its numeric representation when finite and numeric.
     * @throws InvalidArgumentException When the value represents a non-finite number.
     */
    public static function from_value( string|int|float $value ): self {
        if ( is_float( $value ) && ! is_finite( $value ) ) {
            throw new InvalidArgumentException( 'Points must be finite.' );
        }
        $raw = (string) $value;
        if ( is_numeric( $raw ) ) {
            $number = (float) $raw;
            if ( ! is_finite( $number ) ) {
                throw new InvalidArgumentException( 'Points must be finite.' );
            }
            return new self( $raw, $number );
        }

        // Old result rows can carry non-numeric markers; do not silently turn them into zero.
        return new self( $raw, null );
    }

    /**
     * Returns the numeric value when available.
     *
     * @return float|null Numeric value, or null when no numeric value is available.
     */
    public function number(): ?float {
        return $this->number;
    }

    /**
     * Returns the raw value as a string.
     *
     * @return string Raw string value.
     */
    public function to_string(): string {
        return $this->raw;
    }

    public function __toString(): string {
        return $this->raw;
    }
}
