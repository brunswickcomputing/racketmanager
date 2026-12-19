<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Support;

use Racketmanager\Presentation\Presenters\Auth_Error_Presenter;

/**
 * Mirrors the shortcode adapter's mapping of error codes to messages for pipeline tests.
 */
final class Login_Vars {
    /**
     * @param array<string,mixed> $vars Handler vars.
     *
     * @return array<string,mixed>
     */
    public static function with_messages( array $vars ): array {
        if ( ! empty( $vars['error_codes'] ) ) {
            $vars['errors'] = Auth_Error_Presenter::messages( $vars['error_codes'] );
        }
        return $vars;
    }
}
