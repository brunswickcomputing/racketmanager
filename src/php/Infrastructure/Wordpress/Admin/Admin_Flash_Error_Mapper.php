<?php
/**
 * Maps error codes carried in admin flash data to display text
 *
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Admin
 */

declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Admin;

use Racketmanager\Presentation\Presenters\Admin_Message_Presenter;
use Racketmanager\Presentation\Presenters\Competition_Error_Presenter;
use Racketmanager\Presentation\Presenters\Finance_Error_Presenter;

/**
 * Translates error codes at the admin PRG boundary.
 *
 * Application handlers return enum codes and scalar context only. This mapper is the single
 * place the admin adapter resolves them to text, delegating to the presenter for each code family.
 */
final class Admin_Flash_Error_Mapper {

    /**
     * Returns the display text for an error code, or the code itself when it is not a known code.
     *
     * @param string               $code    Error code.
     * @param array<string, mixed> $context Scalar context for the code's placeholders.
     *
     * @return string
     */
    public function message( string $code, array $context = array() ): string {
        $text = Finance_Error_Presenter::message( $code, $context );

        if ( $text !== $code ) {
            return $text;
        }
        $text = Competition_Error_Presenter::message( $code, $context );

        return $text !== $code ? $text : Admin_Message_Presenter::message( $code );
    }
}
