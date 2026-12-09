<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use JetBrains\PhpStorm\NoReturn;

/**
 * WordPress entry point for admin AJAX actions.
 */
class Admin_Ajax_Controller {
    public function __construct(
        private Admin_Ajax_Adapter $adapter
    ) {}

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

    #[NoReturn]
    public function save_add_points(): void {
        $this->send( $this->adapter->save_add_points( $this->get_request() ) );
    }

    #[NoReturn]
    public function insert_home_stadium(): void {
        $this->send( $this->adapter->insert_home_stadium( $this->get_request() ) );
    }

    #[NoReturn]
    public function get_event_dropdown(): void {
        $this->send( $this->adapter->get_event_dropdown( $this->get_request() ) );
    }

    #[NoReturn]
    public function get_league_dropdown(): void {
        $this->send( $this->adapter->get_league_dropdown( $this->get_request() ) );
    }

    #[NoReturn]
    public function set_season_dropdown(): void {
        $this->send( $this->adapter->set_season_dropdown( $this->get_request() ) );
    }

    #[NoReturn]
    public function set_match_dropdown(): void {
        $this->send( $this->adapter->set_match_dropdown( $this->get_request() ) );
    }

    #[NoReturn]
    public function check_team_exists(): void {
        $this->send( $this->adapter->check_team_exists( $this->get_request() ) );
    }

    #[NoReturn]
    public function email_constitution(): void {
        $this->send( $this->adapter->email_constitution( $this->get_request() ) );
    }

    #[NoReturn]
    public function notify_competition_entries_open(): void {
        $this->send( $this->adapter->notify_competition_entries_open( $this->get_request() ) );
    }

    #[NoReturn]
    public function notify_tournament_entries_open(): void {
        $this->send( $this->adapter->notify_tournament_entries_open( $this->get_request() ) );
    }

    #[NoReturn]
    public function notify_teams_fixture(): void {
        $this->send( $this->adapter->notify_teams_fixture( $this->get_request() ) );
    }

    #[NoReturn]
    public function set_tournament_dates(): void {
        $this->send( $this->adapter->set_tournament_dates( $this->get_request() ) );
    }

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
        return array_merge( $_GET, $_POST );
    }

    #[NoReturn]
    private function send( $response ): void {
        $response->send();
        wp_die();
    }
}
