<?php
/**
 * Match date round validator for league/event setup screens.
 *
 * @package RacketManager
 * @subpackage Application/Admin/Validation
 */

declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Validation;

use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Application\Admin\DTO\Admin_Message_List;

/**
 * Validates sequential match dates posted from the championship setup form.
 */
final class Match_Date_Round_Validator {

    /**
     * @param array<int|string, mixed> $rounds Posted `rounds` rows.
     *
     * @return array{valid:bool,dates:array<int,string>,message:?Admin_Message_List}
     */
    public static function validate( array $rounds ): array {
        $dates           = array();
        $messages        = array();
        $valid           = true;
        $next_round_date = null;

        foreach ( $rounds as $round ) {
            if ( ! is_array( $round ) ) {
                continue;
            }

            $round_number = $round['round'] ?? '';
            $match_date   = isset( $round['match_date'] ) ? strval( $round['match_date'] ) : '';

            if ( '' === $match_date ) {
                $messages[] = Admin_Message::MATCH_DATE_MISSING_FOR_ROUND->item( array( 'round' => is_scalar( $round_number ) ? $round_number : '' ) );
                $valid      = false;
            } elseif ( ! empty( $next_round_date ) && $match_date <= $next_round_date ) {
                $messages[] = Admin_Message::MATCH_DATE_AFTER_NEXT_ROUND->item( array( 'round' => is_scalar( $round_number ) ? $round_number : '' ) );
                $valid      = false;
            } else {
                $dates[]         = $match_date;
                $next_round_date = $match_date;
            }
        }

        return array(
            'valid'   => $valid,
            'dates'   => $dates,
            'message' => $valid ? null : new Admin_Message_List( $messages ),
        );
    }
}
