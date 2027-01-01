<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Infrastructure\Wordpress\Response\Response;
use JetBrains\PhpStorm\NoReturn;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Throwable;

/**
 * WordPress entry point for club AJAX actions.
 */
readonly class Club_Ajax_Controller {
    /**
     * Initialises the instance with request and AJAX adapter dependencies.
     *
     * @param Club_Ajax_Adapter      $adapter Handles club AJAX interactions.
     * @param Http_Request_Interface $request Provides the current HTTP request context.
     *
     * @return void
     */
    public function __construct(
        private Club_Ajax_Adapter $adapter,
        private Http_Request_Interface $request
    ) {}

    /**
     * Registers the club AJAX hooks and their authentication policies.
     *
     * This method mutates the provided registry by adding authenticated club actions with logged-out fallback handlers.
     *
     * @param Ajax_Registry $registry The AJAX registry that receives the club hook registrations.
     *
     * @return void
     */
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
            'club_player_lookup',
            [ $this, 'club_player_lookup' ],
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

    /**
     * Sends the logged-out response and terminates execution.
     *
     * @return void
     *
     * @throws Throwable If creating the logged-out response, or sending it fails.
     */
    #[NoReturn]
    public function logged_out(): void {
        $this->send( $this->adapter->logged_out() );
    }

    /**
     * Sends the logged-out modal response to the client.
     *
     * This method terminates execution after sending the adapter-generated modal response.
     *
     * @return void
     */
    #[NoReturn]
    public function logged_out_modal(): void {
        $this->send( $this->adapter->logged_out_modal() );
    }

    /**
     * Updates the current club through the AJAX adapter and sends the response.
     *
     * @return void
     */
    #[NoReturn]
    public function update_club(): void {
        $this->send( $this->adapter->update_club( $this->get_request() ) );
    }

    /**
     * Handles the current club-player request and sends its response.
     *
     * This method delegates request processing to the club AJAX adapter and terminates execution after sending the generated response.
     *
     * @return void
     */
    #[NoReturn]
    public function club_player_request(): void {
        $this->send( $this->adapter->club_player_request( $this->get_request() ) );
    }

    /**
     * Looks up a player by LTA tennis number and sends the response.
     *
     * @return void
     */
    public function club_player_lookup(): void {
        $this->send( $this->adapter->club_player_lookup( $this->get_request() ) );
    }

    /**
     * Removes a player from the club and sends the adapter response.
     *
     * This action terminates execution after sending the response.
     *
     * @return void
     */
    #[NoReturn]
    public function club_player_remove(): void {
        $this->send( $this->adapter->club_player_remove( $this->get_request() ) );
    }

    /**
     * Sends the club role modal AJAX response and terminates execution.
     *
     * This method delegates modal rendering to the configured adapter using the current request, then sends the generated response.
     *
     * @return void
     */
    #[NoReturn]
    public function show_club_role_modal(): void {
        $this->send( $this->adapter->show_club_role_modal( $this->get_request() ) );
    }

    /**
     * Updates the club role for the current request and sends the adapter response.
     *
     * This action delegates role mutation to the club adapter and is expected not to return after sending the response.
     *
     * @return void
     *
     * @throws Throwable If retrieving dependencies, updating the club role, or sending the response fails.
     */
    #[NoReturn]
    public function set_club_role(): void {
        $this->send( $this->adapter->set_club_role( $this->get_request() ) );
    }

    /**
     * Get merged request parameters with POST precedence.
     *
     * @return array
     */
    public function get_request(): array {
        return $this->request->input();
    }

    /**
     * Sends the response and terminates execution.
     *
     * This method does not return because it ends the current request after dispatching the response.
     *
     * @param mixed $response The response object expected to provide a send() method.
     *
     * @return void
     */
    #[NoReturn]
    private function send( mixed $response ): void {
        Response::from_result( $response )->send();
        wp_die();
    }
}
