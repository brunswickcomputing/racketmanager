<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture;

use Racketmanager\Domain\Enums\Fixture_Status;

/**
 * Typed match/rubber result status: a status code plus an optional side.
 *
 * The stored status code is the source of truth. `custom` only contributes the side
 * ('home' | 'away' | 'both') for walkover/retired/invalid. `custom['share']` is never
 * required on read. Legacy walkover/retired rows without a side load with a null side,
 * which renders as the bare form value ('walkover' / 'retired'). That bare value is not one of the
 * form options (walkover_player1/2, retired_player1/2), so presenters infer the side from the winner (see Fixture_Presenter) when possible.
 * Numeric form codes 1, 2 and 9 likewise carry no side.
 *
 * Invariant: walkover/retired take 'home'|'away'|null; invalid takes 'home'|'away'|'both'|null;
 * every other status takes null only. The constructor throws otherwise.
 */
final readonly class Fixture_Result_Status {

    /**
     * Constructor.
     *
     * @param Fixture_Status $status Status.
     * @param string|null    $side Side: 'home', 'away', 'both' or null.
     *
     * @throws \InvalidArgumentException When the side is not valid for the status.
     */
    public function __construct(
        public Fixture_Status $status,
        public ?string $side = null
    ) {
        if ( ! in_array( $side, self::allowed_sides( $status ), true ) ) {
            throw new \InvalidArgumentException( 'Side is not valid for the status.' );
        }
    }

    /**
     * Build from a form/AJAX value. Text or numeric codes are accepted.
     * Empty/unknown values mean complete.
     *
     * @param string|int|null $value Form value.
     *
     * @return self
     */
    public static function from_form_value( string|int|null $value ): self {
        if ( null === $value ) {
            return new self( Fixture_Status::COMPLETE );
        }
        $value = trim( (string) $value );
        if ( preg_match( '/^\d+$/', $value ) ) {
            $status = Fixture_Status::tryFrom( (int) $value ) ?? Fixture_Status::COMPLETE;
            if ( Fixture_Status::COMPLETE !== $status && null === $status->to_form_value( null ) && ! $status->is_walkover() && ! $status->is_retired() && ! $status->is_invalid() ) {
                $status = Fixture_Status::COMPLETE;
            }
            return new self( $status );
        }
        $status = Fixture_Status::from_form_value( $value );
        if ( null === $status ) {
            return new self( Fixture_Status::COMPLETE );
        }
        return new self( $status, self::clean_side( $status, Fixture_Status::form_value_side( $value ) ) );
    }

    /**
     * Build from stored status code and custom data.
     *
     * @param int|string|null $code Stored status code.
     * @param array|null      $custom Custom data.
     * @param string|null     $winner_side Side that won ('home'|'away') when reliably known. Used only to infer
     *                                     a missing side on legacy rows: walkover side = winner, retired side = opposite.
     *                                     An explicit stored side always wins; unknown winner leaves the side null.
     *
     * @return self
     */
    public static function from_stored( int|string|null $code, ?array $custom = null, ?string $winner_side = null ): self {
        $status = Fixture_Status::try_from_value( $code ) ?? Fixture_Status::COMPLETE;
        $custom = $custom ?? array();
        $side   = match ( $status ) {
            Fixture_Status::WALKOVER => self::clean_side( $status, $custom['walkover'] ?? null ),
            Fixture_Status::RETIRED  => self::clean_side( $status, $custom['retired'] ?? null ),
            Fixture_Status::INVALID  => self::clean_side( $status, $custom['invalid'] ?? null ),
            default                  => null,
        };
        if ( null === $side && in_array( $winner_side, array( 'home', 'away' ), true ) ) {
            $side = match ( $status ) {
                Fixture_Status::WALKOVER => $winner_side,
                Fixture_Status::RETIRED  => 'home' === $winner_side ? 'away' : 'home',
                default                  => null,
            };
        }
        return new self( $status, $side );
    }

    /**
     * Form value, or null (complete / no form value).
     *
     * @return string|null
     */
    public function to_form_value(): ?string {
        return $this->status->to_form_value( $this->side );
    }

    /**
     * Stored status code.
     *
     * @return int
     */
    public function code(): int {
        return $this->status->value;
    }

    /**
     * Return custom data with status flags rewritten for this status.
     *
     * Clears stale status keys, writes the side for walkover, retired and invalid, and the
     * compatibility flags for share, abandoned and cancelled. Unrelated keys are preserved.
     *
     * @param array $custom Existing custom data.
     *
     * @return array
     */
    public function apply_to_custom( array $custom ): array {
        foreach ( array( 'share', 'walkover', 'retired', 'abandoned', 'cancelled', 'invalid' ) as $flag ) {
            unset( $custom[ $flag ] );
        }
        switch ( $this->status ) {
            case Fixture_Status::WALKOVER:
                if ( null !== $this->side ) {
                    $custom['walkover'] = $this->side;
                }
                break;
            case Fixture_Status::RETIRED:
                if ( null !== $this->side ) {
                    $custom['retired'] = $this->side;
                }
                break;
            case Fixture_Status::INVALID:
                if ( null !== $this->side ) {
                    $custom['invalid'] = $this->side;
                }
                break;
            case Fixture_Status::SHARED:
                $custom['share'] = 'true';
                break;
            case Fixture_Status::ABANDONED:
                $custom['abandoned'] = 'true';
                break;
            case Fixture_Status::CANCELLED:
                $custom['cancelled'] = 'true';
                break;
            default:
                break;
        }
        return $custom;
    }

    /**
     * Is shared.
     *
     * @return bool
     */
    public function is_shared(): bool {
        return $this->status->is_shared();
    }

    /**
     * Is walkover.
     *
     * @return bool
     */
    public function is_walkover(): bool {
        return $this->status->is_walkover();
    }

    /**
     * Is retired.
     *
     * @return bool
     */
    public function is_retired(): bool {
        return $this->status->is_retired();
    }

    /**
     * Is abandoned.
     *
     * @return bool
     */
    public function is_abandoned(): bool {
        return $this->status->is_abandoned();
    }

    /**
     * Is cancelled.
     *
     * @return bool
     */
    public function is_cancelled(): bool {
        return $this->status->is_cancelled();
    }

    /**
     * Allowed sides for a status (null means no side).
     *
     * @param Fixture_Status $status Status.
     *
     * @return array
     */
    private static function allowed_sides( Fixture_Status $status ): array {
        return match ( $status ) {
            Fixture_Status::WALKOVER, Fixture_Status::RETIRED => array( null, 'home', 'away' ),
            Fixture_Status::INVALID => array( null, 'home', 'away', 'both' ),
            default => array( null ),
        };
    }

    /**
     * Normalise a side value for a status; anything not allowed becomes null.
     *
     * @param Fixture_Status $status Status.
     * @param mixed          $side Side.
     *
     * @return string|null
     */
    private static function clean_side( Fixture_Status $status, mixed $side ): ?string {
        return is_string( $side ) && in_array( $side, self::allowed_sides( $status ), true ) ? $side : null;
    }
}
