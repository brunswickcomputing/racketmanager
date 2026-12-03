<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Enums;

use ValueError;

/**
 * Represents the confirmation status values available for a fixture.
 */
enum Fixture_Confirmed_Status: string {
    case PENDING    = 'P';
    case APPROVED   = 'A';
    case CHALLENGED = 'C';
    case CONFIRMED  = 'Y';

    /**
     * Checks if the status is pending (awaiting confirmation).
     *
     * @return bool True if pending, false otherwise.
     */
    public function is_pending(): bool {
        return self::PENDING === $this;
    }

    /**
     * Checks if the status is approved.
     *
     * @return bool True if approved, false otherwise.
     */
    public function is_approved(): bool {
        return self::APPROVED === $this;
    }

    /**
     * Checks if the status is challenged.
     *
     * @return bool True if challenged, false otherwise.
     */
    public function is_challenged(): bool {
        return self::CHALLENGED === $this;
    }

    /**
     * Checks if the status is confirmed.
     *
     * @return bool True if confirmed, false otherwise.
     */
    public function is_confirmed(): bool {
        return self::CONFIRMED === $this;
    }

    /**
     * Returns the raw translatable label for the current confirmation status.
     *
     * @return string Raw translatable status label.
     */
    public function label(): string {
        return match ( $this ) {
            self::PENDING    => 'Awaiting confirmation',
            self::APPROVED   => 'Approved',
            self::CHALLENGED => 'Challenged',
            self::CONFIRMED  => 'Confirmed',
        };
    }

    /**
     * Creates an enum case from a string or existing enum case.
     *
     * @param string|self $value The raw value or enum case to resolve.
     *
     * @throws ValueError If the value does not match a fixture confirmation status.
     */
    public static function from_value( string|self $value ): self {
        if ( $value instanceof self ) {
            return $value;
        }
        $status = self::try_from_value( $value );
        if ( null === $status ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This is a developer-facing exception message, not rendered output.
            throw new ValueError( sprintf( 'Invalid fixture confirmed status: "%s"', $value ) );
        }
        return $status;
    }

    /**
     * Attempts to resolve an enum case from a nullable string or enum case.
     *
     * @param string|self|null $value The raw value to normalize and match against an enum case.
     *
     * @return ?self The matching enum case, or null when the value is null, blank, or unmatched.
     */
    public static function try_from_value( string|self|null $value ): ?self {
        if ( null === $value ) {
            return null;
        }
        if ( $value instanceof self ) {
            $result = $value;
        } elseif ( '' === trim( $value ) ) {
            $result = null;
        } else {
            $result = self::tryFrom( strtoupper( trim( $value ) ) );
        }
        return $result;
    }

    /**
     * Gets the label for the given value, or an empty string if no matching value exists.
     *
     * @param string|self|null $value The value to resolve to a label.
     *
     * @return string The resolved label, or an empty string when the value cannot be resolved.
     */
    public static function label_for( string|self|null $value ): string {
        return self::try_from_value( $value )?->label() ?? '';
    }
}
