<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Enums;

/**
 * Backed Enum representing invoice lifecycle status stored in database.
 */
enum Invoice_Status: string {
    case DRAFT     = 'draft';
    case NEW       = 'new';
    case ISSUED    = 'issued';
    case FINAL     = 'final';
    case SENT      = 'sent';
    case PAID      = 'paid';
    case CANCELLED = 'cancelled';

    /**
     * Check if invoice status is paid.
     *
     * @return bool
     */
    public function is_paid(): bool {
        return self::PAID === $this;
    }

    /**
     * Check if invoice status is draft.
     *
     * @return bool
     */
    public function is_draft(): bool {
        return self::DRAFT === $this;
    }

    /**
     * Check if invoice status is new.
     *
     * @return bool
     */
    public function is_new(): bool {
        return self::NEW === $this;
    }

    /**
     * Check if invoice status is issued.
     *
     * @return bool
     */
    public function is_issued(): bool {
        return self::ISSUED === $this;
    }

    /**
     * Check if invoice status is final.
     *
     * @return bool
     */
    public function is_final(): bool {
        return self::FINAL === $this;
    }

    /**
     * Check if invoice status is sent.
     *
     * @return bool
     */
    public function is_sent(): bool {
        return self::SENT === $this;
    }

    /**
     * Check if invoice status is cancelled.
     *
     * @return bool
     */
    public function is_cancelled(): bool {
        return self::CANCELLED === $this;
    }

    /**
     * Check if invoice can be sent.
     *
     * @return bool
     */
    public function can_be_sent(): bool {
        return self::DRAFT === $this || self::NEW === $this || self::ISSUED === $this || self::FINAL === $this || self::SENT === $this;
    }

    /**
     * Create safely from string or self, normalising legacy action keywords like 'resend'.
     *
     * @param string|self $value Value to create status from.
     * @return self
     */
    public static function from_value( string|self $value ): self {
        if ( $value instanceof self ) {
            return $value;
        }
        $normalized = strtolower( trim( $value ) );
        if ( 'resend' === $normalized ) {
            return self::SENT;
        }
        return self::from( $normalized );
    }

    /**
     * Try to create safely from string or self, normalising legacy action keywords like 'resend'.
     *
     * @param string|self|null $value Value to create status from.
     * @return self|null
     */
    public static function try_from_value( string|self|null $value ): ?self {
        if ( null === $value || $value instanceof self ) {
            return $value;
        }

        $normalized = strtolower( trim( $value ) );

        return match ( $normalized ) {
            'resend' => self::SENT,
            default  => self::tryFrom( $normalized ),
        };
    }
}
