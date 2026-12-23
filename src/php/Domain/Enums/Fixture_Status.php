<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Enums;

/**
 * Backed Enum representing fixture (match) status codes stored in database.
 *
 * Rubber statuses are written by Rubber_Result_Manager using the same codes
 * (1 = walkover, 2 = retired, 3 = shared, 6 = abandoned, 8 = cancelled, 9 = invalid).
 *
 * The numeric key is the source of truth. Form/AJAX text values (e.g. 'share') are only
 * transport values translated by from_form_value() / to_form_value().
 */
enum Fixture_Status: int {
    case COMPLETE    = 0;
    case WALKOVER    = 1;
    case RETIRED     = 2;
    case SHARED      = 3;
    case RESCHEDULED = 5;
    case ABANDONED   = 6;
    case WITHDRAWN   = 7;
    case CANCELLED   = 8;
    case INVALID     = 9;

    /**
     * Whether the status is complete.
     *
     * @return bool
     */
    public function is_complete(): bool {
        return self::COMPLETE === $this;
    }

    /**
     * Whether the status is walkover.
     *
     * @return bool
     */
    public function is_walkover(): bool {
        return self::WALKOVER === $this;
    }

    /**
     * Whether the status is retired.
     *
     * @return bool
     */
    public function is_retired(): bool {
        return self::RETIRED === $this;
    }

    /**
     * Whether the status is shared.
     *
     * @return bool
     */
    public function is_shared(): bool {
        return self::SHARED === $this;
    }

    /**
     * Whether the status is rescheduled.
     *
     * @return bool
     */
    public function is_rescheduled(): bool {
        return self::RESCHEDULED === $this;
    }

    /**
     * Whether the status is abandoned.
     *
     * @return bool
     */
    public function is_abandoned(): bool {
        return self::ABANDONED === $this;
    }

    /**
     * Whether the status is withdrawn.
     *
     * @return bool
     */
    public function is_withdrawn(): bool {
        return self::WITHDRAWN === $this;
    }

    /**
     * Whether the status is cancelled.
     *
     * @return bool
     */
    public function is_cancelled(): bool {
        return self::CANCELLED === $this;
    }

    /**
     * Whether the status is invalid.
     *
     * @return bool
     */
    public function is_invalid(): bool {
        return self::INVALID === $this;
    }

    /**
     * Create safely from integer, string, or self.
     *
     * @param int|string|self $value Status value.
     *
     * @return self
     * @throws \ValueError When the value is not a valid status.
     */
    public static function from_value( int|string|self $value ): self {
        if ( $value instanceof self ) {
            return $value;
        }
        $status = self::try_from_value( $value );
        if ( null === $status ) {
            throw new \ValueError( sprintf( 'Invalid fixture status: "%s"', (string) $value ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return $status;
    }

    /**
     * Create safely from integer, string, or self, returning null when invalid.
     *
     * @param int|string|self|null $value Status value.
     *
     * @return self|null
     */
    public static function try_from_value( int|string|self|null $value ): ?self {
        if ( null === $value ) {
            return null;
        }
        if ( $value instanceof self ) {
            return $value;
        }
        if ( is_string( $value ) ) {
            $trimmed = trim( $value );
            if ( '' === $trimmed || ! preg_match( '/^-?\d+$/', $trimmed ) ) {
                return null;
            }
            return self::tryFrom( (int) $trimmed );
        }
        return self::tryFrom( $value );
    }

    /**
     * Translate a form/AJAX status value to a status key.
     *
     * Numeric keys, unknown and empty values return null. Bare 'walkover', 'retired' and
     * 'invalid' are accepted leniently.
     *
     * @param string|null $value Form value.
     *
     * @return self|null
     */
    public static function from_form_value( ?string $value ): ?self {
        return match ( null === $value ? '' : strtolower( trim( $value ) ) ) {
            'share'                                            => self::SHARED,
            'walkover', 'walkover_player1', 'walkover_player2' => self::WALKOVER,
            'retired', 'retired_player1', 'retired_player2'    => self::RETIRED,
            'abandoned'                                        => self::ABANDONED,
            'cancelled'                                        => self::CANCELLED,
            'invalid', 'invalid_player1', 'invalid_player2', 'invalid_players' => self::INVALID,
            default                                            => null,
        };
    }

    /**
     * Get the side stored in custom data ('home', 'away' or 'both') for a form value.
     *
     * @param string|null $value Form value.
     *
     * @return string|null Null when the form value carries no side.
     */
    public static function form_value_side( ?string $value ): ?string {
        return match ( null === $value ? '' : strtolower( trim( $value ) ) ) {
            'walkover_player1', 'retired_player1', 'invalid_player1' => 'home',
            'walkover_player2', 'retired_player2', 'invalid_player2' => 'away',
            'invalid_players'                                        => 'both',
            default                                                  => null,
        };
    }

    /**
     * Translate to the form value.
     *
     * @param string|null $side Side as stored in custom data: 'home', 'away' or 'both'.
     *
     * @return string|null Null for statuses without a form value.
     */
    public function to_form_value( ?string $side = null ): ?string {
        $suffix = match ( $side ) {
            'home'  => '_player1',
            'away'  => '_player2',
            default => '',
        };
        return match ( $this ) {
            self::SHARED    => 'share',
            self::WALKOVER  => 'walkover' . $suffix,
            self::RETIRED   => 'retired' . $suffix,
            self::ABANDONED => 'abandoned',
            self::CANCELLED => 'cancelled',
            self::INVALID   => 'both' === $side ? 'invalid_players' : 'invalid' . $suffix,
            default         => null,
        };
    }
}
