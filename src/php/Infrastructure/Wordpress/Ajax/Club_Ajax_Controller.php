<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Infrastructure\Wordpress\Response\Response;
use JetBrains\PhpStorm\NoReturn;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\RacketManager;
use Throwable;

/**
 * WordPress entry point for club AJAX actions.
 */
readonly class Club_Ajax_Controller {
    /**
     * Initialises the instance with racket management, request, and optional AJAX adapter dependencies.
     *
     * @param RacketManager          $racketmanager Manages racket-related operations.
     * @param Http_Request_Interface $request Provides the current HTTP request context.
     * @param Club_Ajax_Adapter|null $adapter Handles optional club AJAX interactions.
     *
     * @return void
     */
    public function __construct(
        private RacketManager $racketmanager,
        private Http_Request_Interface $request,
        private ?Club_Ajax_Adapter $adapter = null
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
     * @throws Throwable If resolving the adapter, creating the logged-out response, or sending it fails.
     */
    #[NoReturn]
    public function logged_out(): void {
        $this->send( $this->get_adapter()->logged_out() );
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
        $this->send( $this->get_adapter()->logged_out_modal() );
    }

    /**
     * Updates the current club through the AJAX adapter and sends the response.
     *
     * @return void
     */
    #[NoReturn]
    public function update_club(): void {
        $this->send( $this->get_adapter()->update_club( $this->get_request() ) );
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
        $this->send( $this->get_adapter()->club_player_request( $this->get_request() ) );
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
        $this->send( $this->get_adapter()->club_player_remove( $this->get_request() ) );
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
        $this->send( $this->get_adapter()->show_club_role_modal( $this->get_request() ) );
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
        $this->send( $this->get_adapter()->set_club_role( $this->get_request() ) );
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
     * Returns the configured club AJAX adapter.
     *
     * Resolves the adapter from the dependency container when no adapter has been explicitly provided.
     *
     * @return Club_Ajax_Adapter The available club AJAX adapter instance.
     *
     * @throws ContainerExceptionInterface If the container fails to resolve the adapter.
     * @throws NotFoundExceptionInterface If the adapter service is not registered.
     */
    protected function get_adapter(): Club_Ajax_Adapter {
        if ( null !== $this->adapter ) {
            return $this->adapter;
        }

        return $this->racketmanager->container->get( Club_Ajax_Adapter::class );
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
