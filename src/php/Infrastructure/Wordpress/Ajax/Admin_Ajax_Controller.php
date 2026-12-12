<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Infrastructure\Wordpress\Response\Response;
use JetBrains\PhpStorm\NoReturn;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Throwable;

/**
 * WordPress entry point for admin AJAX actions.
 */
readonly class Admin_Ajax_Controller {
    /**
     * Initialises the AJAX handler with its adapter and HTTP request dependencies.
     *
     * @param Admin_Ajax_Adapter     $adapter Adapter used to process admin AJAX interactions.
     * @param Http_Request_Interface $request Current HTTP request instance.
     *
     * @return void
     */
    public function __construct(
        private Admin_Ajax_Adapter $adapter,
        private Http_Request_Interface $request
    ) {}

    /**
     * Registers this controller's AJAX actions with the provided registry.
     *
     * This method mutates the registry by adding action callbacks with nonce validation,
     * capability checks, and JSON-formatted failure handling.
     *
     * @param Ajax_Registry $registry Registry that receives the AJAX action callbacks and policies.
     *
     * @return void
     *
     * @throws Throwable If an action policy cannot be created or an action cannot be registered.
     */
    public function register_hooks( Ajax_Registry $registry ): void {
        $registry->register(
            'save_add_points',
            [ $this, 'save_add_points' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ 'edit_leagues' ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'insert_home_stadium',
            [ $this, 'insert_home_stadium' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ 'edit_leagues' ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'get_event_dropdown',
            [ $this, 'get_event_dropdown' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ 'edit_leagues' ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'get_league_dropdown',
            [ $this, 'get_league_dropdown' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ 'edit_leagues' ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'get_season_dropdown',
            [ $this, 'set_season_dropdown' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ 'edit_leagues' ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'get_match_dropdown',
            [ $this, 'set_match_dropdown' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ 'edit_leagues' ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'check_team_exists',
            [ $this, 'check_team_exists' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ 'edit_leagues' ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'email_constitution',
            [ $this, 'email_constitution' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ 'edit_leagues' ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'notify_competition_entries_open',
            [ $this, 'notify_competition_entries_open' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ 'edit_leagues' ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'notify_tournament_entries_open',
            [ $this, 'notify_tournament_entries_open' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ 'edit_leagues' ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'notify_teams',
            [ $this, 'notify_teams_fixture' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ 'edit_matches', 'edit_leagues' ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'set_tournament_dates',
            [ $this, 'set_tournament_dates' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ 'edit_leagues', 'racketmanager_settings' ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'send_fixtures',
            [ $this, 'send_fixtures' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ 'edit_matches', 'edit_leagues' ], 'security', Ajax_Failure_Format::JSON )
        );
    }

    /**
     * Saves added points from the current request and sends the adapter response.
     *
     * This endpoint does not return to the caller; sending the response is expected to terminate execution.
     *
     * @return void
     *
     * @throws Throwable If retrieving the request, saving points, or sending the response fails.
     */
    #[NoReturn]
    public function save_add_points(): void {
        $this->send( $this->adapter->save_add_points( $this->get_request() ) );
    }

    /**
     * Inserts the home stadium using the current request and sends the adapter response.
     *
     * This method terminates execution through the response-sending workflow and does not return to the caller.
     *
     * @return void
     *
     * @throws Throwable If retrieving the request, inserting the home stadium, or sending the response fails.
     */
    #[NoReturn]
    public function insert_home_stadium(): void {
        $this->send( $this->adapter->insert_home_stadium( $this->get_request() ) );
    }

    /**
     * Sends the event dropdown response for the current request.
     *
     * This endpoint writes the adapter-generated response to the client and is not expected to return.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, event dropdown generation, or response sending fails.
     */
    #[NoReturn]
    public function get_event_dropdown(): void {
        $this->send( $this->adapter->get_event_dropdown( $this->get_request() ) );
    }

    /**
     * Sends the league dropdown response for the current request.
     *
     * This endpoint writes the adapter-generated response to the client and is not expected to return.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, league dropdown generation, or response sending fails.
     */
    #[NoReturn]
    public function get_league_dropdown(): void {
        $this->send( $this->adapter->get_league_dropdown( $this->get_request() ) );
    }

    /**
     * Sends the season dropdown update response for the current request.
     *
     * This endpoint writes the adapter-generated response to the client and is not expected to return.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, season dropdown updating, or response sending fails.
     */
    #[NoReturn]
    public function set_season_dropdown(): void {
        $this->send( $this->adapter->set_season_dropdown( $this->get_request() ) );
    }

    /**
     * Sends the match dropdown update response for the current request.
     *
     * This endpoint writes the adapter-generated response to the client and is not expected to return.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, match dropdown update generation, or response sending fails.
     */
    #[NoReturn]
    public function set_match_dropdown(): void {
        $this->send( $this->adapter->set_match_dropdown( $this->get_request() ) );
    }

    /**
     * Checks whether a team exists and sends the result for the current request.
     *
     * This endpoint writes the adapter-generated response to the client and is not expected to return.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, team existence checking, or response sending fails.
     */
    #[NoReturn]
    public function check_team_exists(): void {
        $this->send( $this->adapter->check_team_exists( $this->get_request() ) );
    }

    /**
     * Sends the constitution email response for the current request.
     *
     * This endpoint writes the adapter-generated response to the client and is not expected to return.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, constitution email generation, or response sending fails.
     */
    #[NoReturn]
    public function email_constitution(): void {
        $this->send( $this->adapter->email_constitution( $this->get_request() ) );
    }

    /**
     * Sends the competition entries-open notification response for the current request.
     *
     * This endpoint writes the adapter-generated response to the client and is not expected to return.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, notification generation, or response sending fails.
     */
    #[NoReturn]
    public function notify_competition_entries_open(): void {
        $this->send( $this->adapter->notify_competition_entries_open( $this->get_request() ) );
    }

    /**
     * Sends the tournament entries-open notification response for the current request.
     *
     * This endpoint writes the adapter-generated response to the client and is not expected to return.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, notification generation, or response sending fails.
     */
    #[NoReturn]
    public function notify_tournament_entries_open(): void {
        $this->send( $this->adapter->notify_tournament_entries_open( $this->get_request() ) );
    }

    /**
     * Notifies Teams about the fixture request and sends the adapter response.
     *
     * This method terminates execution after sending the response.
     *
     * @return void
     *
     * @throws Throwable If building the request, notifying Teams, or sending the response fails.
     */
    #[NoReturn]
    public function notify_teams_fixture(): void {
        $this->send( $this->adapter->notify_teams_fixture( $this->get_request() ) );
    }

    /**
     * Sets the tournament dates from the current request and sends the adapter response.
     *
     * @return void
     *
     * @throws Throwable If reading the request, setting the tournament dates, or sending the response fails.
     */
    #[NoReturn]
    public function set_tournament_dates(): void {
        $this->send( $this->adapter->set_tournament_dates( $this->get_request() ) );
    }

    /**
     * Sends fixture data using the current request and sends the adapter response.
     *
     * This method terminates execution after sending the response.
     *
     * @return void
     *
     * @throws Throwable If building the request, sending fixtures through the adapter, or sending the response fails.
     */
    #[NoReturn]
    public function send_fixtures(): void {
        $this->send( $this->adapter->send_fixtures( $this->get_request() ) );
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
     * Sends the response and terminates execution.
     *
     * @param object $response Response-like object that exposes a send() method.
     *
     * @return void
     *
     * @throws Throwable If sending the response fails.
     */
    #[NoReturn]
    private function send( object $response ): void {
        Response::from_result( $response )->send();
        wp_die();
    }
}
