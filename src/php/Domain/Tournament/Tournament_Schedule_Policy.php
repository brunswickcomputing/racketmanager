<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Tournament;

use Racketmanager\Domain\Tournament\Exceptions\Tournament_Date_Format_Violation;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Schedule_Violation;
use Racketmanager\Domain\Value_Objects\Date_Range;

/**
 * Domain policy for the tournament schedule sequence.
 *
 * Enforces strict chronological ordering: open < closing < withdrawal < start < end.
 * Empty, null, and zero-date sentinels are ignored.
 */
final class Tournament_Schedule_Policy {

    /**
     * Assert that a candidate tournament date set is strictly chronologically ordered.
     *
     * @param string|null $date_open       Opening date.
     * @param string|null $date_closing    Closing date.
     * @param string|null $date_withdrawal Withdrawal date.
     * @param string|null $date_start      Start date.
     * @param string|null $date_end        End date.
     * @return void
     * @throws Tournament_Date_Format_Violation When a non-empty date value is malformed.
     * @throws Tournament_Schedule_Violation    When the candidate set violates strict chronological ordering.
     */
    public static function assert_valid(
        ?string $date_open,
        ?string $date_closing,
        ?string $date_withdrawal,
        ?string $date_start,
        ?string $date_end
    ): void {
        $sequence = array(
            'open'       => $date_open,
            'closing'    => $date_closing,
            'withdrawal' => $date_withdrawal,
            'start'      => $date_start,
            'end'        => $date_end,
        );

        $previous_type = null;
        $previous_dt   = null;

        foreach ( $sequence as $type => $value ) {
            if ( Date_Range::is_empty_sentinel( $value ) ) {
                continue;
            }
            $dt = Date_Range::try_parse_date( $value );
            if ( null === $dt ) {
                throw new Tournament_Date_Format_Violation(
                    field: 'date_' . esc_html( $type ),
                    type: esc_html( $type ),
                    date: esc_html( (string) $value )
                );
            }
            if ( null !== $previous_dt && $dt <= $previous_dt ) {
                throw new Tournament_Schedule_Violation(
                    field: 'date_' . esc_html( $type ),
                    type: esc_html( $type ),
                    previous_type: esc_html( (string) $previous_type ),
                    date: $dt->format( 'Y-m-d' ),
                    previous_date: $previous_dt->format( 'Y-m-d' )
                );
            }
            $previous_type = (string) esc_html( $type );
            $previous_dt   = $dt;
        }
    }
}
