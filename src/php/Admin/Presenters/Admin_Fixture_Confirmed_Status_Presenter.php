<?php
declare( strict_types=1 );
/**
 * Admin Fixture Confirmed Status Presenter
 *
 * @package RacketManager
 * @subpackage Admin/Presenters
 */

namespace Racketmanager\Admin\Presenters;

use Racketmanager\Domain\Enums\Fixture_Confirmed_Status;

/**
 * Translates fixture confirmation status values for admin presentation.
 */
final class Admin_Fixture_Confirmed_Status_Presenter {

    /**
     * Resolve a translated confirmation status label for presentation.
     *
     * @param mixed $confirmed_raw Raw confirmation value or enum case.
     *
     * @return string Translated label, or an empty string when the value is unrecognised.
     */
    public static function present( mixed $confirmed_raw ): string {
        if ( $confirmed_raw instanceof Fixture_Confirmed_Status ) {
            $status = $confirmed_raw;
        } else {
            $status = Fixture_Confirmed_Status::try_from_value( is_string( $confirmed_raw ) ? $confirmed_raw : null );
        }

        return match ( $status ) {
            Fixture_Confirmed_Status::PENDING    => __( 'Awaiting confirmation', 'racketmanager' ),
            Fixture_Confirmed_Status::APPROVED   => __( 'Approved', 'racketmanager' ),
            Fixture_Confirmed_Status::CHALLENGED => __( 'Challenged', 'racketmanager' ),
            Fixture_Confirmed_Status::CONFIRMED  => __( 'Confirmed', 'racketmanager' ),
            default                              => '',
        };
    }
}
