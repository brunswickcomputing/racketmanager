<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Events;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * Formats and parses domain event dates losslessly.
 *
 * @internal
 */
final class Domain_Event_Date_Codec {

    /**
     * Lossless date format (microseconds and offset) used for all dates.
     */
    private const string DATE_FORMAT = 'x-m-d\\TH:i:s.uP';

    /**
     * Accepted parse formats: the lossless format plus legacy ATOM timestamps.
     */
    private const array PARSE_FORMATS = array( '!x-m-d\\TH:i:s.uP', '!x-m-d\\TH:i:sP' );

    /**
     * Format a date losslessly; named timezones are appended as "[Zone/Name]" (RFC 9557 style).
     *
     * @param DateTimeInterface $date Date to format.
     * @return string
     */
    public function format( DateTimeInterface $date ): string {
        $formatted = $date->format( self::DATE_FORMAT );
        $zone      = $date->getTimezone()->getName();

        return $zone === $date->format( 'P' ) ? $formatted : $formatted . '[' . $zone . ']';
    }

    /**
     * Parse a date strictly (no relative strings, no rollover), restoring a named timezone suffix.
     *
     * The zone suffix must agree with the offset; conflicting zones are rejected.
     *
     * @param string                                   $value      Date string.
     * @param class-string<DateTime|DateTimeImmutable> $date_class Date class to create.
     * @return DateTimeInterface|null
     */
    public function parse( string $value, string $date_class ): ?DateTimeInterface {
        $matches = array();
        $zone    = 1 === preg_match( '/^(.+)\[([^]]+)]\z/', $value, $matches ) ? $matches[2] : null;
        $raw     = null === $zone ? $value : $matches[1];
        /** @var DateTime|DateTimeImmutable|null $date */
        $date    = null;
        foreach ( self::PARSE_FORMATS as $format ) {
            $date ??= $this->create_from_format( $date_class, $format, $raw );
        }

        try {
            $zoned = ( null === $zone || null === $date ) ? $date : ( clone $date )->setTimezone( new DateTimeZone( $zone ) );
        } catch ( Throwable ) {
            $zoned = null;
        }

        return null !== $zoned && $zoned->format( 'P' ) === $date->format( 'P' ) ? $zoned : null;
    }

    /**
     * Create a date from an exact format, rejecting warnings such as day rollover.
     *
     * @param class-string<DateTime|DateTimeImmutable> $date_class Date class.
     * @param string                                   $format     Format.
     * @param string                                   $raw        Date string.
     * @return DateTime|DateTimeImmutable|null
     */
    private function create_from_format( string $date_class, string $format, string $raw ): DateTime|DateTimeImmutable|null {
        $date   = $date_class::createFromFormat( $format, $raw );
        $errors = DateTime::getLastErrors();
        $clean  = false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] );

        return ( $date instanceof DateTime || $date instanceof DateTimeImmutable ) && $clean ? $date : null;
    }
}
