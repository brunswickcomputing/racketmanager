<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Value_Objects;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Base abstract value object for strongly-typed positive integer entity identifiers.
 */
abstract readonly class Positive_Integer_Id implements Stringable, JsonSerializable {

    /**
     * Positive_Integer_Id constructor.
     *
     * @param int $id Strictly positive identifier integer.
     * @throws InvalidArgumentException If $id is non-positive.
     */
    public function __construct( private int $id ) {
        if ( $this->id <= 0 ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( '%s must be a positive integer, got %d.', static::identifier_name(), $this->id ) );
        }
    }

    /**
     * Descriptive name of the identifier for exception messages.
     *
     * @return string
     */
    abstract protected static function identifier_name(): string;

    /**
     * Create an instance from a positive integer.
     *
     * @param int $id Positive integer identifier.
     * @return static
     * @throws InvalidArgumentException If $id is non-positive.
     */
    public static function from_int( int $id ): static {
        return new static( $id );
    }

    /**
     * Create an instance from a string representation.
     *
     * @param string $id String containing a positive integer.
     * @return static
     * @throws InvalidArgumentException If string is not a valid positive integer.
     */
    public static function from_string( string $id ): static {
        $trimmed = trim( $id );
        if ( ! ctype_digit( $trimmed ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( '%s string must contain digits only, got "%s".', static::identifier_name(), $id ) );
        }

        $unpadded = ltrim( $trimmed, '0' );
        if ( '' === $unpadded ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( '%s must be a positive integer, got 0.', static::identifier_name() ) );
        }

        $filtered = filter_var( $unpadded, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
        if ( false === $filtered ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( '%s must be a positive integer within valid range, got "%s".', static::identifier_name(), $id ) );
        }

        return new static( $filtered );
    }

    /**
     * Safely attempt to create an instance from mixed input without throwing.
     *
     * @param mixed $id Input value.
     * @return static|null
     */
    public static function try_from( mixed $id ): ?static {
        try {
            return match ( true ) {
                $id instanceof static => $id,
                is_int( $id )         => static::from_int( $id ),
                is_string( $id )      => static::from_string( $id ),
                default               => null,
            };
        } catch ( InvalidArgumentException ) {
            return null;
        }
    }

    /**
     * Get the primitive integer value.
     *
     * @return int
     */
    public function value(): int {
        return $this->id;
    }

    /**
     * Check equality with another identifier of the same type.
     *
     * @param self $other Other identifier.
     * @return bool
     */
    public function equals( self $other ): bool {
        return static::class === $other::class && $this->id === $other->id;
    }

    /**
     * Get string representation.
     *
     * @return string
     */
    public function to_string(): string {
        return (string) $this->id;
    }

    /**
     * String representation.
     *
     * @return string
     */
    public function __toString(): string {
        return (string) $this->id;
    }

    /**
     * JSON serialization.
     *
     * @return int
     */
    public function jsonSerialize(): int {
        return $this->id;
    }
}
