<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Auth;

use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;

/**
 * Redirects anonymous users on protected pages to the login screen.
 */
final readonly class Login_Redirect_Adapter {
    private const array PROTECTED_SLUGS = [
        'member-account',
        'tournament-entry',
        'league-entry',
        'cup-entry',
        'entry',
        'payment',
        'payment-complete',
    ];

    /**
     * Constructor.
     *
     * @param Http_Request_Interface $request HTTP request.
     */
    public function __construct( private Http_Request_Interface $request ) {}

    /**
     * Redirect users on certain pages to the login.
     */
    public function redirect_to_login(): void {
        if ( is_user_logged_in() ) {
            return;
        }
        $redirect_page = $this->request->server_value( 'REQUEST_URI' );
        $slug          = get_post_field( 'post_name' );
        if ( in_array( $slug, self::PROTECTED_SLUGS, true ) || ( 'match' === $slug && 'result' === get_query_var( 'action' ) ) ) {
            wp_safe_redirect( wp_login_url( $redirect_page ) );
            exit;
        }
    }
}
