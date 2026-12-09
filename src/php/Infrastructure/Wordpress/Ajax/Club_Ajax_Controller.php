<?php
declare( strict_types=1 );
/**
 * AJAX front-end club controller
 *
 * @package    RacketManager
 * @subpackage Infrastructure/Wordpress/Ajax
 */

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use JetBrains\PhpStorm\NoReturn;
use Racketmanager\RacketManager;

/**
 * WordPress entry point for club AJAX actions.
 */
class Club_Ajax_Controller {
    public function __construct(
        private RacketManager $racketmanager,
        private ?Club_Ajax_Adapter $adapter = null
    ) {}

    public function register_hooks( Ajax_Registry $registry ): void {
        $registry->register_with_unauthenticated(
            'update_club',
            [ $this, 'update_club' ],
            [ $this, 'logged_out' ],
            new Ajax_Action_Policy( 'club-update', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'club_player_request',
            [ $this, 'club_player_request' ],
            [ $this, 'logged_out' ],
            new Ajax_Action_Policy( 'club-player-request', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'club_players_remove',
            [ $this, 'club_player_remove' ],
            [ $this, 'logged_out' ],
            new Ajax_Action_Policy( 'club-player-remove', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'club_role_modal',
            [ $this, 'show_club_role_modal' ],
            [ $this, 'logged_out_modal' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::MODAL )
        );
        $registry->register_with_unauthenticated(
            'set_club_role',
            [ $this, 'set_club_role' ],
            [ $this, 'logged_out_modal' ],
            new Ajax_Action_Policy( 'racketmanager_club-role-update', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
    }

    #[NoReturn]
    public function logged_out(): void {
        $this->send( $this->get_adapter()->logged_out() );
    }

    #[NoReturn]
    public function logged_out_modal(): void {
        $this->send( $this->get_adapter()->logged_out_modal() );
    }

    #[NoReturn]
    public function update_club(): void {
        $this->send( $this->get_adapter()->update_club( $this->get_request() ) );
    }

    #[NoReturn]
    public function club_player_request(): void {
        $this->send( $this->get_adapter()->club_player_request( $this->get_request() ) );
    }

    #[NoReturn]
    public function club_player_remove(): void {
        $this->send( $this->get_adapter()->club_player_remove( $this->get_request() ) );
    }

    #[NoReturn]
    public function show_club_role_modal(): void {
        $this->send( $this->get_adapter()->show_club_role_modal( $this->get_request() ) );
    }

    #[NoReturn]
    public function set_club_role(): void {
        $this->send( $this->get_adapter()->set_club_role( $this->get_request() ) );
    }

    /**
     * Get merged request parameters with POST precedence.
     *
     * @return array
     */
    public function get_request(): array {
        return array_merge( $_GET, $_POST );
    }

    protected function get_adapter(): Club_Ajax_Adapter {
        if ( $this->adapter !== null ) {
            return $this->adapter;
        }

        return $this->racketmanager->container->get( Club_Ajax_Adapter::class );
    }

    #[NoReturn]
    private function send( $response ): void {
        $response->send();
        wp_die();
    }
}
