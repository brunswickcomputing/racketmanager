<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Infrastructure\Wordpress\Response\Response;
use JetBrains\PhpStorm\NoReturn;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Throwable;

/**
 * WordPress entry point for frontend AJAX actions.
 */
readonly class Frontend_Ajax_Controller {
    /**
     * Creates an instance with the frontend AJAX adapter and HTTP request.
     *
     * @param Frontend_Ajax_Adapter  $adapter Frontend AJAX adapter dependency.
     * @param Http_Request_Interface $request HTTP request dependency.
     *
     * @return void
     */
    public function __construct(
        private Frontend_Ajax_Adapter $adapter,
        private Http_Request_Interface $request
    ) {}

    /**
     * Registers the team-related AJAX hooks with the registry.
     *
     * This method mutates the supplied registry by adding authenticated, unauthenticated fallback, and public AJAX handlers with their nonce, capability, and failure-format policies.
     *
     * @param Ajax_Registry $registry Registry that receives the AJAX action definitions.
     *
     * @return void
     *
     * @throws Throwable If an AJAX policy cannot be created or a hook cannot be registered.
     */
    public function register_hooks( Ajax_Registry $registry ): void {
        $registry->register_with_unauthenticated(
            'update_team',
            [ $this, 'update_team' ],
            [ $this, 'logged_out' ],
            new Ajax_Action_Policy( 'team-update', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'update_player',
            [ $this, 'update_player' ],
            [ $this, 'logged_out' ],
            new Ajax_Action_Policy( 'racketmanager_update-player', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'cup_entry',
            [ $this, 'cup_entry' ],
            [ $this, 'logged_out' ],
            new Ajax_Action_Policy( 'racketmanager_cup-entry', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'league_entry',
            [ $this, 'league_entry' ],
            [ $this, 'logged_out' ],
            new Ajax_Action_Policy( 'racketmanager_league-entry', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'team_edit_modal',
            [ $this, 'show_team_edit_modal' ],
            [ $this, 'logged_out_modal' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::MODAL )
        );

        $registry->register(
            'get_team_info',
            [ $this, 'get_team_event_info' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'search_players',
            [ $this, 'search_players' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::PUBLIC ], 'security', Ajax_Failure_Format::JSON ),
            true
        );
        $registry->register(
            'get_tab_data',
            [ $this, 'tab_data' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::PUBLIC ], 'security', Ajax_Failure_Format::JSON ),
            true
        );
        $registry->register(
            'show_team_order_players',
            [ $this, 'show_team_order_players' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::PUBLIC ], 'security', Ajax_Failure_Format::JSON ),
            true
        );
        $registry->register(
            'validate_team_order',
            [ $this, 'validate_team_order' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::PUBLIC ], 'security', Ajax_Failure_Format::JSON ),
            true
        );
        $registry->register(
            'get_event_team_match_dropdown',
            [ $this, 'get_event_team_match_dropdown' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::PUBLIC ], 'security', Ajax_Failure_Format::JSON ),
            true
        );
        $registry->register(
            'get_player_details',
            [ $this, 'get_player_details' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::JSON )
        );
    }

    /**
     * Sends the logged-out response to the client.
     *
     * Delegates response generation to the adapter and passes the result to the sender, which is expected to terminate execution.
     *
     * @return void
     *
     * @throws Throwable If logged-out response generation, or response sending fails.
     */
    #[NoReturn]
    public function logged_out(): void {
        $this->send( $this->adapter->logged_out() );
    }

    /**
     * Sends the logged-out modal response to the client.
     *
     * Delegates modal generation to the adapter and passes the response to the sender, which is expected to terminate execution.
     *
     * @return void
     *
     * @throws Throwable If modal response generation, or response sending fails.
     */
    #[NoReturn]
    public function logged_out_modal(): void {
        $this->send( $this->adapter->logged_out_modal() );
    }

    /**
     * Sends the updated team response to the client.
     *
     * Delegates the current request to the adapter and passes the generated update response to the sender, which is expected to terminate execution.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, team update, or response sending fails.
     */
    #[NoReturn]
    public function update_team(): void {
        $this->send( $this->adapter->update_team( $this->get_request() ) );
    }

    /**
     * Sends the updated player response to the client.
     *
     * Delegates the current request to the adapter and passes the generated response to the sender, which is expected to terminate execution.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, player update, or response sending fails.
     */
    #[NoReturn]
    public function update_player(): void {
        $this->send( $this->adapter->update_player( $this->get_request() ) );
    }

    /**
     * Sends the team event information response to the client.
     *
     * Delegates the current request to the adapter and passes the generated response to the sender, which is expected to terminate execution.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, response generation, or response sending fails.
     */
    #[NoReturn]
    public function get_team_event_info(): void {
        $this->send( $this->adapter->get_team_event_info( $this->get_request() ) );
    }

    /**
     * Sends the cup entry response to the client.
     *
     * Delegates the current request to the adapter and passes the generated response to the sender, which is expected to terminate execution.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, cup entry response generation, or response sending fails.
     */
    #[NoReturn]
    public function cup_entry(): void {
        $this->send( $this->adapter->cup_entry( $this->get_request() ) );
    }

    /**
     * Sends the league entry response to the client.
     *
     * Delegates the current request to the adapter and passes the generated response to the sender, which is expected to terminate execution.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, league entry response generation, or response sending fails.
     */
    #[NoReturn]
    public function league_entry(): void {
        $this->send( $this->adapter->league_entry( $this->get_request() ) );
    }

    /**
     * Sends the player search response to the client.
     *
     * Delegates the current request to the adapter and passes the generated search response to the sender, which is expected to terminate execution.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, player search response generation, or response sending fails.
     */
    #[NoReturn]
    public function search_players(): void {
        $this->send( $this->adapter->search_players( $this->get_request() ) );
    }

    /**
     * Sends the tab data response to the client.
     *
     * Delegates the current request to the adapter and terminates execution through the response sender.
     *
     * @return void
     *
     * @throws Throwable If retrieving the request, generating tab data, or sending the response fails.
     */
    #[NoReturn]
    public function tab_data(): void {
        $this->send( $this->adapter->tab_data( $this->get_request() ) );
    }

    /**
     * Sends the team order players response to the client.
     *
     * Delegates the current request to the adapter and passes the generated response to the sender, which is expected to terminate execution.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, response generation, or response sending fails.
     */
    #[NoReturn]
    public function show_team_order_players(): void {
        $this->send( $this->adapter->show_team_order_players( $this->get_request() ) );
    }

    /**
     * Validates the current team order and sends the adapter response.
     *
     * This action writes the validation result to the client and is expected not to return.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, adapter validation, or response sending fails.
     */
    #[NoReturn]
    public function validate_team_order(): void {
        $this->send( $this->adapter->validate_team_order( $this->get_request() ) );
    }

    /**
     * Displays the team edit modal response.
     *
     * This endpoint sends the rendered modal response to the client and terminates execution.
     *
     * @return void
     *
     * @throws Throwable If building or sending the modal response fails.
     */
    #[NoReturn]
    public function show_team_edit_modal(): void {
        $this->send( $this->adapter->show_team_edit_modal( $this->get_request() ) );
    }

    /**
     * Outputs the event team match dropdown AJAX response and terminates the request.
     *
     * The method delegates dropdown generation to the frontend AJAX adapter using the current request, then sends the response.
     *
     * @return void
     *
     * @throws Throwable When sending the response fails.
     */
    #[NoReturn]
    public function get_event_team_match_dropdown(): void {
        $this->send( $this->adapter->get_event_team_match_dropdown( $this->get_request() ) );
    }

    /**
     * Sends the player details response for the current request.
     *
     * This action terminates execution after sending the response.
     *
     * @return void
     *
     * @throws Throwable If retrieving the request, fetching player details, or sending the response fails.
     */
    #[NoReturn]
    public function get_player_details(): void {
        $this->send( $this->adapter->get_player_details( $this->get_request() ) );
    }

    /**
     * Snapshot the current WordPress request superglobals into an array.
     *
     * @return array
     */
    public function get_request(): array {
        return $this->request->input();
    }

    /**
     * Send the response and terminate execution.
     *
     * This method emits the response through its send operation, then stops the request lifecycle via wp_die().
     *
     * @param object $response Response object that provides a send() method.
     *
     * @return void
     *
     * @throws Throwable If the response send operation throws.
     */
    #[NoReturn]
    private function send( object $response ): void {
        Response::from_result( $response )->send();
        wp_die();
    }
}
