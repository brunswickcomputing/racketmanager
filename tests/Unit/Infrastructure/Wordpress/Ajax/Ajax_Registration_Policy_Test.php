<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Ajax;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Action_Policy;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Capability;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Failure_Format;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Request_Guard;
use Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Component\Component_Coordinator;
use Racketmanager\Application\Ports\Json_Result;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use ReflectionMethod;

use function add_action;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Ajax_Registration_Policy_Test extends TestCase {
    use Manages_Wordpress_Globals;

    public const string KIND_AUTH_ONLY                   = 'auth_only';
    public const string KIND_PUBLIC                      = 'public';
    public const string KIND_NOPRIV_ONLY                 = 'nopriv_only';
    public const string KIND_AUTH_WITH_UNAUTH_COMPANION = 'auth_with_unauth_companion';

    /**
     * Authoritative per-action specification transcribed from docs/ajax-security-trace-2026-12.md.
     *
     * @var array<string, array{
     *     nonce_action: string,
     *     nonce_field: string,
     *     capabilities: list<string>,
     *     failure: Ajax_Failure_Format,
     *     kind: string
     * }>
     */
    private const array EXPECTED_POLICIES = [
        // Fixture actions: 14.
        'match_card' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::PUBLIC ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_PUBLIC,
        ],
        'match_rubber_status' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::MODAL,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'set_rubber_status' => [
            'nonce_action' => 'match-rubber-status',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'match_status' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'set_fixture_status' => [
            'nonce_action' => 'match-status',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'set_match_status' => [
            'nonce_action' => 'match-status',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'match_option' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::MODAL,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'set_fixture_date' => [
            'nonce_action' => 'match-option',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::MODAL,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'set_match_date' => [
            'nonce_action' => 'match-option',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::MODAL,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'switch_home_away' => [
            'nonce_action' => 'match-option',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'reset_fixture_result' => [
            'nonce_action' => 'match-option',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'update_fixture_header' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'update_match' => [
            'nonce_action' => 'scores-match',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'update_rubbers' => [
            'nonce_action' => 'rubbers-match',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],

        // Account actions: 8.
        'add_favourite' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'get_message' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'delete_message' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'delete_messages' => [
            'nonce_action' => 'racketmanager_delete-messages',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'deletes_message' => [
            'nonce_action' => 'racketmanager_delete-messages',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::PUBLIC ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_NOPRIV_ONLY,
        ],
        'reset_password' => [
            'nonce_action' => 'reset_password',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::PUBLIC ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_NOPRIV_ONLY,
        ],
        'login' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::PUBLIC ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_NOPRIV_ONLY,
        ],
        'update_account' => [
            'nonce_action' => 'member_account',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],

        // Club actions: 6.
        'update_club' => [
            'nonce_action' => 'club-update',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'club_player_request' => [
            'nonce_action' => 'club-player-request',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'club_player_lookup' => [
            'nonce_action' => 'club-player-request',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'club_players_remove' => [
            'nonce_action' => 'club-player-remove',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'club_role_modal' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::MODAL,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'set_club_role' => [
            'nonce_action' => 'racketmanager_club-role-update',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],

        // Finance actions: 2.
        'purchase_order_modal' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::MODAL,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'set_purchase_order' => [
            'nonce_action' => 'purchase-order-update',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],

        // Frontend actions: 12.
        'update_team' => [
            'nonce_action' => 'team-update',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'update_player' => [
            'nonce_action' => 'racketmanager_update-player',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'cup_entry' => [
            'nonce_action' => 'racketmanager_cup-entry',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'league_entry' => [
            'nonce_action' => 'racketmanager_league-entry',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'team_edit_modal' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::MODAL,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'get_team_info' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'search_players' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::PUBLIC ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_PUBLIC,
        ],
        'get_tab_data' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::PUBLIC ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_PUBLIC,
        ],
        'show_team_order_players' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::PUBLIC ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_PUBLIC,
        ],
        'validate_team_order' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::PUBLIC ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_PUBLIC,
        ],
        'get_event_team_match_dropdown' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::PUBLIC ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_PUBLIC,
        ],
        'get_player_details' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],

        // Tournament actions: 6.
        'tournament_entry' => [
            'nonce_action' => 'racketmanager_tournament-entry',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'tournament_payment_create' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'tournament_withdrawal' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::MODAL,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'confirm_tournament_withdrawal' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'team_partner' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::MODAL,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],
        'validate_partner' => [
            'nonce_action' => 'racketmanager_team-partner',
            'nonce_field'  => 'racketmanager_nonce',
            'capabilities' => [ Ajax_Capability::LOGGED_IN ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_WITH_UNAUTH_COMPANION,
        ],

        // Admin actions: 13.
        'save_add_points' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ 'edit_leagues' ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'insert_home_stadium' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ 'edit_leagues' ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'get_event_dropdown' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ 'edit_leagues' ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'get_league_dropdown' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ 'edit_leagues' ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'get_season_dropdown' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ 'edit_leagues' ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'get_match_dropdown' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ 'edit_leagues' ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'check_team_exists' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ 'edit_leagues' ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'email_constitution' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ 'edit_leagues' ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'notify_competition_entries_open' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ 'edit_leagues' ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'notify_tournament_entries_open' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ 'edit_leagues' ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'notify_teams' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ 'edit_matches', 'edit_leagues' ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'set_tournament_dates' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ 'edit_leagues', 'racketmanager_settings' ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
        'send_fixtures' => [
            'nonce_action' => 'ajax-nonce',
            'nonce_field'  => 'security',
            'capabilities' => [ 'edit_matches', 'edit_leagues' ],
            'failure'      => Ajax_Failure_Format::JSON,
            'kind'         => self::KIND_AUTH_ONLY,
        ],
    ];

    /**
     * Authoritative list of all 61 AJAX action names from docs/ajax-security-trace-2026-12.md.
     *
     * @var list<string>
     */
    private const array AUTHORITATIVE_ACTIONS = [
        // Fixture actions: 14.
        'match_card',
        'match_rubber_status',
        'set_rubber_status',
        'match_status',
        'set_fixture_status',
        'set_match_status',
        'match_option',
        'set_fixture_date',
        'set_match_date',
        'switch_home_away',
        'reset_fixture_result',
        'update_fixture_header',
        'update_match',
        'update_rubbers',

        // Account actions: 8.
        'add_favourite',
        'get_message',
        'delete_message',
        'delete_messages',
        'deletes_message',
        'reset_password',
        'login',
        'update_account',

        // Club actions: 6.
        'update_club',
        'club_player_request',
        'club_player_lookup',
        'club_players_remove',
        'club_role_modal',
        'set_club_role',

        // Finance actions: 2.
        'purchase_order_modal',
        'set_purchase_order',

        // Frontend actions: 12.
        'update_team',
        'update_player',
        'cup_entry',
        'league_entry',
        'team_edit_modal',
        'get_team_info',
        'search_players',
        'get_tab_data',
        'show_team_order_players',
        'validate_team_order',
        'get_event_team_match_dropdown',
        'get_player_details',

        // Tournament actions: 6.
        'tournament_entry',
        'tournament_payment_create',
        'tournament_withdrawal',
        'confirm_tournament_withdrawal',
        'team_partner',
        'validate_partner',

        // Admin actions: 13.
        'save_add_points',
        'insert_home_stadium',
        'get_event_dropdown',
        'get_league_dropdown',
        'get_season_dropdown',
        'get_match_dropdown',
        'check_team_exists',
        'email_constitution',
        'notify_competition_entries_open',
        'notify_tournament_entries_open',
        'notify_teams',
        'set_tournament_dates',
        'send_fixtures',
    ];

    /**
     * Actions where Ajax_Capability::PUBLIC is explicitly allowed because they are public or nopriv-only.
     *
     * @var list<string>
     */
    private const array ALLOWED_PUBLIC_ACTIONS = [
        'match_card',
        'search_players',
        'get_tab_data',
        'show_team_order_players',
        'validate_team_order',
        'get_event_team_match_dropdown',
        'deletes_message',
        'reset_password',
        'login',
    ];

    /**
     * Actions that are registered for non-authenticated callers (either public, unauthenticated companion, or nopriv-only).
     *
     * @var list<string>
     */
    private const array ACTIONS_WITH_NOPRIV = [
        // Public fixture
        'match_card',
        // Fixture with unauthenticated modal/rejector
        'match_rubber_status',
        'set_rubber_status',
        'match_status',
        'set_fixture_status',
        'set_match_status',
        'match_option',
        'set_fixture_date',
        'set_match_date',
        'switch_home_away',
        'reset_fixture_result',
        'update_match',
        'update_rubbers',
        // Account nopriv
        'get_message',
        'delete_message',
        'deletes_message',
        'reset_password',
        'login',
        'update_account',
        // Club nopriv
        'update_club',
        'club_player_request',
        'club_player_lookup',
        'club_players_remove',
        'club_role_modal',
        'set_club_role',
        // Finance nopriv
        'purchase_order_modal',
        'set_purchase_order',
        // Frontend nopriv
        'update_team',
        'update_player',
        'cup_entry',
        'league_entry',
        'team_edit_modal',
        'search_players',
        'get_tab_data',
        'show_team_order_players',
        'validate_team_order',
        'get_event_team_match_dropdown',
        // Tournament nopriv
        'tournament_entry',
        'tournament_payment_create',
        'tournament_withdrawal',
        'confirm_tournament_withdrawal',
        'team_partner',
        'validate_partner',
    ];

    /**
     * Actions registered strictly for authenticated callers (no nopriv registration).
     *
     * @var list<string>
     */
    private const array ACTIONS_AUTHENTICATED_ONLY = [
        'update_fixture_header',
        'add_favourite',
        'delete_messages',
        'get_team_info',
        'get_player_details',
        'save_add_points',
        'insert_home_stadium',
        'get_event_dropdown',
        'get_league_dropdown',
        'get_season_dropdown',
        'get_match_dropdown',
        'check_team_exists',
        'email_constitution',
        'notify_competition_entries_open',
        'notify_tournament_entries_open',
        'notify_teams',
        'set_tournament_dates',
        'send_fixtures',
    ];

    /**
     * Actions registered strictly for unauthenticated callers (nopriv only, no wp_ajax_ priv hook).
     *
     * @var list<string>
     */
    private const array ACTIONS_NOPRIV_ONLY = [
        'deletes_message',
        'reset_password',
        'login',
    ];

    /**
     * Map of controller classes to their allowed rejector method names.
     *
     * @var array<class-string, list<string>>
     */
    private const array ALLOWED_REJECTOR_CONTROLLERS = [
        Fixture_Ajax_Controller::class    => [ 'logged_out', 'logged_out_modal' ],
        Account_Ajax_Controller::class    => [ 'logged_out' ],
        Club_Ajax_Controller::class       => [ 'logged_out', 'logged_out_modal' ],
        Finance_Ajax_Controller::class    => [ 'logged_out', 'logged_out_modal' ],
        Frontend_Ajax_Controller::class   => [ 'logged_out', 'logged_out_modal' ],
        Tournament_Ajax_Controller::class => [ 'logged_out', 'logged_out_modal' ],
    ];

    /**
     * Actions that are expected to register an unauthenticated rejector callback on wp_ajax_nopriv_*.
     * Derived from EXPECTED_POLICIES: kind is auth_with_unauth_companion and has no nopriv policy (i.e. not update_account).
     *
     * @return list<string>
     */
    private static function expected_rejector_actions(): array {
        return array_values(
            array_keys(
                array_filter(
                    self::EXPECTED_POLICIES,
                    static fn( array $spec, string $action ): bool => 'auth_with_unauth_companion' === $spec['kind'] && 'update_account' !== $action,
                    ARRAY_FILTER_USE_BOTH
                )
            )
        );
    }

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $GLOBALS['wp_action_hooks'] = [];
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    /**
     * Boot all controllers and coordinator against an Ajax_Registry instance.
     *
     * @return array{registry: Ajax_Registry, controllers: array<string, object>}
     */
    private function boot_all_registrations(
        ?Ajax_Request_Guard $guard = null,
        ?Account_Ajax_Adapter $account_adapter = null,
        ?Fixture_Ajax_Adapter $fixture_adapter = null,
        ?Frontend_Ajax_Adapter $frontend_adapter = null
    ): array {
        $GLOBALS['wp_action_hooks'] = [];
        $guard            ??= $this->createStub( Ajax_Request_Guard::class );
        $account_adapter  ??= $this->createStub( Account_Ajax_Adapter::class );
        $fixture_adapter  ??= $this->createStub( Fixture_Ajax_Adapter::class );
        $frontend_adapter ??= $this->createStub( Frontend_Ajax_Adapter::class );
        $registry          = new Ajax_Registry( $guard );
        $container         = new Simple_Container();

        $fixture_controller    = new Fixture_Ajax_Controller( $fixture_adapter, new Wp_Http_Request() );
        $account_controller    = new Account_Ajax_Controller( $account_adapter, new Wp_Http_Request() );
        $club_controller       = new Club_Ajax_Controller( $this->createStub( \Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Adapter::class ), new Wp_Http_Request() );
        $finance_controller    = new Finance_Ajax_Controller( $this->createStub( Finance_Ajax_Adapter::class ), new Wp_Http_Request() );
        $frontend_controller   = new Frontend_Ajax_Controller( $frontend_adapter, new Wp_Http_Request() );
        $tournament_controller = new Tournament_Ajax_Controller( $this->createStub( \Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Adapter::class ), new Wp_Http_Request() );
        $admin_adapter         = $this->createStub( Admin_Ajax_Adapter::class );
        $admin_controller      = new Admin_Ajax_Controller( $admin_adapter, new Wp_Http_Request() );

        $container->set( Fixture_Ajax_Controller::class, fn() => $fixture_controller );
        $container->set( Account_Ajax_Controller::class, fn() => $account_controller );
        $container->set( Club_Ajax_Controller::class, fn() => $club_controller );
        $container->set( Finance_Ajax_Controller::class, fn() => $finance_controller );
        $container->set( Frontend_Ajax_Controller::class, fn() => $frontend_controller );
        $container->set( Tournament_Ajax_Controller::class, fn() => $tournament_controller );
        $container->set( Fixture_Ajax_Adapter::class, fn() => $fixture_adapter );
        $container->set( Account_Ajax_Adapter::class, fn() => $account_adapter );
        $container->set( Frontend_Ajax_Adapter::class, fn() => $frontend_adapter );

        $coordinator = new Component_Coordinator( $container, $registry, new Wp_Http_Request() );
        $method      = new ReflectionMethod( Component_Coordinator::class, 'register_ajax_actions' );
        $method->invoke( $coordinator );

        $admin_controller->register_hooks( $registry );

        return [
            'registry'    => $registry,
            'controllers' => [
                'fixture'    => $fixture_controller,
                'account'    => $account_controller,
                'club'       => $club_controller,
                'finance'    => $finance_controller,
                'frontend'   => $frontend_controller,
                'tournament' => $tournament_controller,
                'admin'      => $admin_controller,
            ],
        ];
    }

    public function test_authoritative_inventory_contains_exactly_sixty_actions(): void {
        $booted   = $this->boot_all_registrations();
        $registry = $booted['registry'];
        $policies = $registry->policies();

        self::assertCount( 61, $policies, 'Registry must record exactly 61 actions.' );
        self::assertCount( 61, self::AUTHORITATIVE_ACTIONS, 'Authoritative specification must list exactly 61 actions.' );

        $registered_keys = array_keys( $policies );
        sort( $registered_keys );
        $expected_keys = self::AUTHORITATIVE_ACTIONS;
        sort( $expected_keys );

        self::assertSame( $expected_keys, $registered_keys, 'The set of registered actions must match the authoritative 61 actions.' );
    }

    public function test_every_registered_action_matches_exact_authoritative_policy_and_registration_kind(): void {
        $booted          = $this->boot_all_registrations();
        $registry        = $booted['registry'];
        $policies        = $registry->policies();
        $nopriv_policies = $registry->nopriv_policies();

        foreach ( self::EXPECTED_POLICIES as $action => $expected ) {
            self::assertArrayHasKey( $action, $policies, "Action '{$action}' must be registered in Ajax_Registry." );
            $policy = $policies[ $action ];

            self::assertSame(
                $expected['nonce_action'],
                $policy->nonce_action,
                "Action '{$action}' must declare exact nonce_action '{$expected['nonce_action']}'."
            );
            self::assertSame(
                $expected['nonce_field'],
                $policy->nonce_field,
                "Action '{$action}' must declare exact nonce_field '{$expected['nonce_field']}'."
            );
            self::assertSame(
                $expected['capabilities'],
                $policy->capabilities,
                "Action '{$action}' must declare exact capabilities: " . implode( ', ', $expected['capabilities'] )
            );
            self::assertSame(
                $expected['failure'],
                $policy->failure,
                "Action '{$action}' must declare exact failure format '{$expected['failure']->value}'."
            );

            // Verify registration kind matches expected WordPress hook presence and nopriv policy tracking
            match ( $expected['kind'] ) {
                self::KIND_AUTH_ONLY => [
                    self::assertArrayHasKey( "wp_ajax_racketmanager_{$action}", $GLOBALS['wp_action_hooks'], "Action '{$action}' must register wp_ajax_ hook." ),
                    self::assertArrayNotHasKey( "wp_ajax_nopriv_racketmanager_{$action}", $GLOBALS['wp_action_hooks'], "Auth-only action '{$action}' must NOT register nopriv hook." ),
                    self::assertArrayNotHasKey( $action, $nopriv_policies, "Auth-only action '{$action}' must not appear in nopriv_policies." ),
                ],
                self::KIND_PUBLIC => [
                    self::assertArrayHasKey( "wp_ajax_racketmanager_{$action}", $GLOBALS['wp_action_hooks'], "Public action '{$action}' must register wp_ajax_ hook." ),
                    self::assertArrayHasKey( "wp_ajax_nopriv_racketmanager_{$action}", $GLOBALS['wp_action_hooks'], "Public action '{$action}' must register nopriv hook." ),
                    self::assertArrayHasKey( $action, $nopriv_policies, "Public action '{$action}' must be recorded in nopriv_policies." ),
                    self::assertSame( $policy, $nopriv_policies[ $action ], "Public action '{$action}' nopriv policy must match its public policy." ),
                ],
                self::KIND_NOPRIV_ONLY => [
                    self::assertArrayNotHasKey( "wp_ajax_racketmanager_{$action}", $GLOBALS['wp_action_hooks'], "Nopriv-only action '{$action}' must NOT register wp_ajax_ hook." ),
                    self::assertArrayHasKey( "wp_ajax_nopriv_racketmanager_{$action}", $GLOBALS['wp_action_hooks'], "Nopriv-only action '{$action}' must register nopriv hook." ),
                    self::assertArrayHasKey( $action, $nopriv_policies, "Nopriv-only action '{$action}' must be recorded in nopriv_policies." ),
                    self::assertSame( $policy, $nopriv_policies[ $action ], "Nopriv-only action '{$action}' nopriv policy must match." ),
                ],
                self::KIND_AUTH_WITH_UNAUTH_COMPANION => [
                    self::assertArrayHasKey( "wp_ajax_racketmanager_{$action}", $GLOBALS['wp_action_hooks'], "Action '{$action}' must register wp_ajax_ hook." ),
                    self::assertArrayHasKey( "wp_ajax_nopriv_racketmanager_{$action}", $GLOBALS['wp_action_hooks'], "Action '{$action}' must register nopriv hook." ),
                ],
            };
        }
    }

    public function test_tightened_capabilities_per_action_match_security_matrix(): void {
        $booted   = $this->boot_all_registrations();
        $policies = $booted['registry']->policies();

        $admin_matrix = [
            'save_add_points'                 => [ 'edit_leagues' ],
            'insert_home_stadium'             => [ 'edit_leagues' ],
            'get_event_dropdown'              => [ 'edit_leagues' ],
            'get_league_dropdown'             => [ 'edit_leagues' ],
            'get_season_dropdown'             => [ 'edit_leagues' ],
            'get_match_dropdown'              => [ 'edit_leagues' ],
            'check_team_exists'               => [ 'edit_leagues' ],
            'email_constitution'              => [ 'edit_leagues' ],
            'notify_competition_entries_open' => [ 'edit_leagues' ],
            'notify_tournament_entries_open'  => [ 'edit_leagues' ],
            'notify_teams'                    => [ 'edit_matches', 'edit_leagues' ],
            'set_tournament_dates'            => [ 'edit_leagues', 'racketmanager_settings' ],
            'send_fixtures'                   => [ 'edit_matches', 'edit_leagues' ],
        ];

        foreach ( $admin_matrix as $admin_action => $expected_caps ) {
            self::assertArrayHasKey( $admin_action, $policies );
            self::assertSame(
                $expected_caps,
                $policies[ $admin_action ]->capabilities,
                "Admin action '{$admin_action}' must declare tightened capabilities: " . implode( ', ', $expected_caps )
            );
            self::assertNotContains( Ajax_Capability::LOGGED_IN, $policies[ $admin_action ]->capabilities );
            self::assertNotContains( Ajax_Capability::PUBLIC, $policies[ $admin_action ]->capabilities );
        }

        foreach ( self::ALLOWED_PUBLIC_ACTIONS as $public_action ) {
            self::assertArrayHasKey( $public_action, $policies );
            self::assertSame(
                [ Ajax_Capability::PUBLIC ],
                $policies[ $public_action ]->capabilities,
                "Public action '{$public_action}' must declare Ajax_Capability::PUBLIC."
            );
        }

        // Authenticated member actions declare Ajax_Capability::LOGGED_IN ('read')
        $authenticated_member_actions = array_diff(
            self::AUTHORITATIVE_ACTIONS,
            array_keys( $admin_matrix ),
            self::ALLOWED_PUBLIC_ACTIONS
        );

        foreach ( $authenticated_member_actions as $member_action ) {
            self::assertArrayHasKey( $member_action, $policies );
            self::assertSame(
                [ Ajax_Capability::LOGGED_IN ],
                $policies[ $member_action ]->capabilities,
                "Member action '{$member_action}' must declare Ajax_Capability::LOGGED_IN ('read')."
            );
        }
    }

    public function test_public_capability_sentinel_appears_only_on_unauthenticated_or_public_registrations(): void {
        $booted   = $this->boot_all_registrations();
        $policies = $booted['registry']->policies();

        foreach ( $policies as $action => $policy ) {
            if ( $policy->is_public() ) {
                self::assertContains(
                    $action,
                    self::ALLOWED_PUBLIC_ACTIONS,
                    "Action '{$action}' declares Ajax_Capability::PUBLIC but is not in the allowed public set."
                );
            } else {
                self::assertNotContains(
                    $action,
                    self::ALLOWED_PUBLIC_ACTIONS,
                    "Action '{$action}' is in the allowed public set but does not declare Ajax_Capability::PUBLIC."
                );
            }
        }
    }

    /**
     * Check if a callback is a valid unauthenticated rejector callback registered on an expected action.
     */
    private function is_valid_rejector_callback( mixed $cb, string $action ): bool {
        if ( ! in_array( $action, self::expected_rejector_actions(), true ) ) {
            return false;
        }

        if ( ! is_array( $cb ) || count( $cb ) !== 2 ) {
            return false;
        }

        [ $target, $method ] = $cb;
        if ( ! is_object( $target ) || ! is_string( $method ) ) {
            return false;
        }

        foreach ( self::ALLOWED_REJECTOR_CONTROLLERS as $controller_class => $allowed_methods ) {
            if ( $target instanceof $controller_class ) {
                return in_array( $method, $allowed_methods, true );
            }
        }

        return false;
    }

    /**
     * Scan all registered wp_ajax_racketmanager_* and wp_ajax_nopriv_racketmanager_* hooks
     * enforcing stricter callback validation (Closure for policied, known rejector for nopriv).
     *
     * @return list<string> List of rogue/unpolicied hook names.
     */
    private function find_unpolicied_hooks( Ajax_Registry $registry ): array {
        $policies        = $registry->policies();
        $nopriv_policies = $registry->nopriv_policies();
        $rogue_hooks     = [];

        foreach ( $GLOBALS['wp_action_hooks'] as $hook => $callbacks ) {
            if ( preg_match( '/^wp_ajax_racketmanager_(.+)$/', $hook, $matches ) ) {
                $action = $matches[1];
                if ( ! isset( $policies[ $action ] ) ) {
                    $rogue_hooks[] = $hook;
                    continue;
                }

                // Priv hook MUST be guard-wrapped Closure created by Ajax_Registry
                foreach ( $callbacks as $cb ) {
                    if ( ! ( $cb instanceof \Closure ) ) {
                        $rogue_hooks[] = $hook;
                        break;
                    }

                    $reflection = new \ReflectionFunction( $cb );
                    $scope      = $reflection->getClosureScopeClass();
                    if ( null !== $scope && $scope->getName() === Ajax_Registry::class ) {
                        continue;
                    }

                    $rogue_hooks[] = $hook;
                    break;
                }
            } elseif ( preg_match( '/^wp_ajax_nopriv_racketmanager_(.+)$/', $hook, $matches ) ) {
                $action = $matches[1];
                if ( isset( $nopriv_policies[ $action ] ) ) {
                    // Guarded nopriv hook MUST be guard-wrapped Closure created by Ajax_Registry
                    foreach ( $callbacks as $cb ) {
                        if ( ! ( $cb instanceof \Closure ) ) {
                            $rogue_hooks[] = $hook;
                            break;
                        }

                        $reflection = new \ReflectionFunction( $cb );
                        $scope      = $reflection->getClosureScopeClass();
                        if ( null !== $scope && $scope->getName() === Ajax_Registry::class ) {
                            continue;
                        }

                        $rogue_hooks[] = $hook;
                        break;
                    }
                    continue;
                }

                // Rejector-only hook: must be sole callback and an allowlisted rejector on an expected rejector action
                if ( count( $callbacks ) !== 1 || ! $this->is_valid_rejector_callback( $callbacks[0], $action ) ) {
                    $rogue_hooks[] = $hook;
                }
            }
        }

        return $rogue_hooks;
    }

    public function test_all_registered_wp_ajax_hooks_have_associated_policy_and_no_bare_hooks_exist(): void {
        $booted   = $this->boot_all_registrations();
        $registry = $booted['registry'];

        $rogue_hooks = $this->find_unpolicied_hooks( $registry );
        self::assertSame( [], $rogue_hooks, 'No bare or unpolicied AJAX hooks may be registered in wp_ajax_ or wp_ajax_nopriv_.' );

        // Exactly 58 authenticated wp_ajax_ hooks (61 actions minus 3 nopriv-only actions)
        $priv_hooks = array_filter(
            array_keys( $GLOBALS['wp_action_hooks'] ),
            static fn( string $h ): bool => str_starts_with( $h, 'wp_ajax_racketmanager_' )
        );
        self::assertCount( 58, $priv_hooks );

        // Exactly 43 nopriv hooks (6 public + 3 nopriv-only + 33 with unauthenticated companion)
        $nopriv_hooks = array_filter(
            array_keys( $GLOBALS['wp_action_hooks'] ),
            static fn( string $h ): bool => str_starts_with( $h, 'wp_ajax_nopriv_racketmanager_' )
        );
        self::assertCount( 43, $nopriv_hooks );
    }

    public function test_bare_hook_detection_fails_when_unpolicied_hook_registered(): void {
        $booted   = $this->boot_all_registrations();
        $registry = $booted['registry'];

        // Simulate rogue bare hooks directly registered in both wp_ajax_ and wp_ajax_nopriv_ namespaces
        add_action( 'wp_ajax_racketmanager_rogue_priv_action', static fn() => 'rogue_priv' );
        add_action( 'wp_ajax_nopriv_racketmanager_rogue_nopriv_action', static fn() => 'rogue_nopriv' );

        $rogue_hooks = $this->find_unpolicied_hooks( $registry );

        self::assertContains( 'wp_ajax_racketmanager_rogue_priv_action', $rogue_hooks );
        self::assertContains( 'wp_ajax_nopriv_racketmanager_rogue_nopriv_action', $rogue_hooks );
        self::assertCount( 2, $rogue_hooks );
    }

    public function test_production_update_account_nopriv_companion_policy_and_guard_route(): void {
        // 1. Assert nopriv policy in production registry
        $booted          = $this->boot_all_registrations();
        $nopriv_policies = $booted['registry']->nopriv_policies();

        self::assertArrayHasKey( 'update_account', $nopriv_policies );
        $unauth_policy = $nopriv_policies['update_account'];
        self::assertSame( 'ajax-nonce', $unauth_policy->nonce_action );
        self::assertSame( 'security', $unauth_policy->nonce_field );
        self::assertSame( [ Ajax_Capability::PUBLIC ], $unauth_policy->capabilities );
        self::assertSame( Ajax_Failure_Format::JSON, $unauth_policy->failure );

        // 2. Assert that denying guard prevents production login from executing
        $denying_guard = $this->createMock( Ajax_Request_Guard::class );
        $denying_guard->expects( self::once() )
            ->method( 'allow' )
            ->with( self::callback( static fn( Ajax_Action_Policy $p ): bool => 'ajax-nonce' === $p->nonce_action && $p->is_public() ) )
            ->willReturn( false );

        $mock_account_adapter = $this->createMock( Account_Ajax_Adapter::class );
        $mock_account_adapter->expects( self::never() )->method( 'login' );

        $booted_denied = $this->boot_all_registrations( $denying_guard, $mock_account_adapter );
        $nopriv_hook   = $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_update_account'][0];

        $result_denied = $nopriv_hook();
        self::assertNull( $result_denied, 'Denying guard must stop execution before login adapter is called.' );

        // 3. Assert that allowing guard allows production login to execute
        $allowing_guard = $this->createMock( Ajax_Request_Guard::class );
        $allowing_guard->expects( self::once() )
            ->method( 'allow' )
            ->with( self::callback( static fn( Ajax_Action_Policy $p ): bool => 'ajax-nonce' === $p->nonce_action && $p->is_public() ) )
            ->willReturn( true );

        $response_stub    = new Json_Result( null );
        $allowing_adapter = $this->createMock( Account_Ajax_Adapter::class );
        $allowing_adapter->expects( self::once() )
            ->method( 'login' )
            ->willReturn( $response_stub );

        $GLOBALS['wp_action_hooks'] = [];
        unset( $GLOBALS['wp_stubs_last_wp_die'] );

        $this->boot_all_registrations( $allowing_guard, $allowing_adapter );
        $nopriv_hook_allowed = $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_update_account'][0];

        $nopriv_hook_allowed();
        self::assertNotNull( $GLOBALS['wp_stubs_last_wp_die'], 'Production controller terminates with wp_die after sending response.' );
    }

    public function test_all_production_nopriv_hooks_without_rejector_are_guard_wrapped_closures(): void {
        $captured_policies = [];
        $guard             = $this->createMock( Ajax_Request_Guard::class );
        $guard->expects( self::exactly( 10 ) )
            ->method( 'allow' )
            ->willReturnCallback(
                function ( Ajax_Action_Policy $policy ) use ( &$captured_policies ): bool {
                    $captured_policies[] = $policy;
                    return false;
                }
            );

        // Adapter mocks expecting never() for all 10 guarded nopriv endpoints
        $fixture_adapter = $this->createMock( Fixture_Ajax_Adapter::class );
        $fixture_adapter->expects( self::never() )->method( 'print_match_card' );

        $account_adapter = $this->createMock( Account_Ajax_Adapter::class );
        $account_adapter->expects( self::never() )->method( 'logged_out' );
        $account_adapter->expects( self::never() )->method( 'reset_password' );
        $account_adapter->expects( self::never() )->method( 'login' );

        $frontend_adapter = $this->createMock( Frontend_Ajax_Adapter::class );
        $frontend_adapter->expects( self::never() )->method( 'search_players' );
        $frontend_adapter->expects( self::never() )->method( 'tab_data' );
        $frontend_adapter->expects( self::never() )->method( 'show_team_order_players' );
        $frontend_adapter->expects( self::never() )->method( 'validate_team_order' );
        $frontend_adapter->expects( self::never() )->method( 'get_event_team_match_dropdown' );

        $booted   = $this->boot_all_registrations( $guard, $account_adapter, $fixture_adapter, $frontend_adapter );
        $registry = $booted['registry'];

        $guarded_nopriv_count = 0;
        foreach ( $GLOBALS['wp_action_hooks'] as $hook => $callbacks ) {
            if ( ! str_starts_with( $hook, 'wp_ajax_nopriv_racketmanager_' ) ) {
                continue;
            }

            $action      = substr( $hook, strlen( 'wp_ajax_nopriv_racketmanager_' ) );
            $cb          = $callbacks[0];
            $is_rejector = $this->is_valid_rejector_callback( $cb, $action );

            if ( ! $is_rejector ) {
                ++$guarded_nopriv_count;
                self::assertInstanceOf(
                    \Closure::class,
                    $cb,
                    "Nopriv hook '{$hook}' is not a rejector and must be registered as a guard-wrapped Closure."
                );

                $call_index = count( $captured_policies );

                // When guard denies, wrapped closure must return null and not invoke underlying callback
                $result = $cb();
                self::assertNull( $result, "Guard-wrapped nopriv hook '{$hook}' must return null when denied." );

                self::assertCount(
                    $call_index + 1,
                    $captured_policies,
                    "Invoking '{$hook}' must invoke guard allow() exactly once."
                );
                self::assertArrayHasKey(
                    $action,
                    $registry->nopriv_policies(),
                    "Guarded nopriv hook '{$hook}' must have an action policy in nopriv_policies()."
                );
                self::assertSame(
                    $registry->nopriv_policies()[ $action ],
                    $captured_policies[ $call_index ],
                    "Guard allow() for nopriv hook '{$hook}' must receive exact policy from registry."
                );
            }
        }

        // Exactly 10 guarded nopriv hooks (6 public + 3 nopriv-only + update_account)
        self::assertSame( 10, $guarded_nopriv_count );
    }

    public function test_duplicate_callback_registrations_are_not_present_on_any_hook(): void {
        $this->boot_all_registrations();

        foreach ( $GLOBALS['wp_action_hooks'] as $hook => $callbacks ) {
            if ( str_starts_with( $hook, 'wp_ajax_racketmanager_' ) || str_starts_with( $hook, 'wp_ajax_nopriv_racketmanager_' ) ) {
                self::assertCount(
                    1,
                    $callbacks,
                    "Hook '{$hook}' has duplicate callback registrations: found " . count( $callbacks ) . ' callbacks.'
                );
            }
        }
    }

    public function test_nopriv_registration_distinctions(): void {
        $this->boot_all_registrations();

        foreach ( self::ACTIONS_AUTHENTICATED_ONLY as $auth_only_action ) {
            self::assertArrayHasKey( "wp_ajax_racketmanager_{$auth_only_action}", $GLOBALS['wp_action_hooks'] );
            self::assertArrayNotHasKey(
                "wp_ajax_nopriv_racketmanager_{$auth_only_action}",
                $GLOBALS['wp_action_hooks'],
                "Authenticated-only action '{$auth_only_action}' must NOT register a nopriv hook."
            );
        }

        foreach ( self::ACTIONS_WITH_NOPRIV as $nopriv_action ) {
            self::assertArrayHasKey(
                "wp_ajax_nopriv_racketmanager_{$nopriv_action}",
                $GLOBALS['wp_action_hooks'],
                "Action '{$nopriv_action}' must register a nopriv hook."
            );
        }

        foreach ( self::ACTIONS_NOPRIV_ONLY as $nopriv_only_action ) {
            self::assertArrayHasKey( "wp_ajax_nopriv_racketmanager_{$nopriv_only_action}", $GLOBALS['wp_action_hooks'] );
            self::assertArrayNotHasKey(
                "wp_ajax_racketmanager_{$nopriv_only_action}",
                $GLOBALS['wp_action_hooks'],
                "Nopriv-only action '{$nopriv_only_action}' must NOT register a logged-in wp_ajax_ hook."
            );
        }
    }

    public function test_aliases_have_matching_policies_and_handlers(): void {
        $booted   = $this->boot_all_registrations();
        $policies = $booted['registry']->policies();

        // set_fixture_status and set_match_status
        self::assertArrayHasKey( 'set_fixture_status', $policies );
        self::assertArrayHasKey( 'set_match_status', $policies );
        self::assertSame( $policies['set_fixture_status']->nonce_action, $policies['set_match_status']->nonce_action );
        self::assertSame( $policies['set_fixture_status']->nonce_field, $policies['set_match_status']->nonce_field );
        self::assertSame( $policies['set_fixture_status']->capabilities, $policies['set_match_status']->capabilities );
        self::assertSame( $policies['set_fixture_status']->failure, $policies['set_match_status']->failure );

        // set_fixture_date and set_match_date
        self::assertArrayHasKey( 'set_fixture_date', $policies );
        self::assertArrayHasKey( 'set_match_date', $policies );
        self::assertSame( $policies['set_fixture_date']->nonce_action, $policies['set_match_date']->nonce_action );
        self::assertSame( $policies['set_fixture_date']->nonce_field, $policies['set_match_date']->nonce_field );
        self::assertSame( $policies['set_fixture_date']->capabilities, $policies['set_match_date']->capabilities );
        self::assertSame( $policies['set_fixture_date']->failure, $policies['set_match_date']->failure );
    }

    public function test_guard_route_execution_allowing_and_denying(): void {
        $guard = $this->createMock( Ajax_Request_Guard::class );
        $guard->expects( self::exactly( 2 ) )
            ->method( 'allow' )
            ->willReturnOnConsecutiveCalls( true, false );

        $registry = new Ajax_Registry( $guard );
        $policy   = new Ajax_Action_Policy( 'test-action', [ Ajax_Capability::LOGGED_IN ] );

        $invoked_count = 0;
        $callback      = function () use ( &$invoked_count ) {
            ++$invoked_count;
            return 'success';
        };

        $registry->register( 'guard_test', $callback, $policy );
        $wrapped = $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_guard_test'][0];

        // Call 1: Guard allows -> underlying callback executes and returns value
        $result1 = $wrapped();
        self::assertSame( 'success', $result1 );
        self::assertSame( 1, $invoked_count );

        // Call 2: Guard denies -> underlying callback does NOT execute, returns null
        $result2 = $wrapped();
        self::assertNull( $result2 );
        self::assertSame( 1, $invoked_count );
    }

    public function test_guard_route_execution_on_unauthenticated_companion_with_policy(): void {
        $guard = $this->createMock( Ajax_Request_Guard::class );
        $guard->expects( self::exactly( 2 ) )
            ->method( 'allow' )
            ->willReturnOnConsecutiveCalls( true, false );

        $registry     = new Ajax_Registry( $guard );
        $auth_policy   = new Ajax_Action_Policy( 'member_account', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce' );
        $unauth_policy = new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::PUBLIC ], 'security' );

        $invoked_count = 0;
        $unauth_cb     = function () use ( &$invoked_count ) {
            ++$invoked_count;
            return 'unauth_response';
        };

        $registry->register_with_unauthenticated(
            'update_account_test',
            static fn() => 'auth',
            $unauth_cb,
            $auth_policy,
            $unauth_policy
        );

        $wrapped_unauth = $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_update_account_test'][0];

        // Call 1: Guard allows nopriv companion
        $result1 = $wrapped_unauth();
        self::assertSame( 'unauth_response', $result1 );
        self::assertSame( 1, $invoked_count );

        // Call 2: Guard denies nopriv companion
        $result2 = $wrapped_unauth();
        self::assertNull( $result2 );
        self::assertSame( 1, $invoked_count );
    }

    public function test_duplicate_registration_preserves_both_policies_and_registers_both_hooks(): void {
        $guard    = $this->createStub( Ajax_Request_Guard::class );
        $registry = new Ajax_Registry( $guard );

        $policy1 = new Ajax_Action_Policy( 'action-1', [ Ajax_Capability::LOGGED_IN ] );
        $policy2 = new Ajax_Action_Policy( 'action-2', [ Ajax_Capability::LOGGED_IN ] );

        $registry->register( 'primary_action', static fn() => 'primary', $policy1 );
        $registry->register( 'alias_action', static fn() => 'alias', $policy2 );

        $policies = $registry->policies();
        self::assertArrayHasKey( 'primary_action', $policies );
        self::assertArrayHasKey( 'alias_action', $policies );
        self::assertSame( $policy1, $policies['primary_action'] );
        self::assertSame( $policy2, $policies['alias_action'] );

        self::assertArrayHasKey( 'wp_ajax_racketmanager_primary_action', $GLOBALS['wp_action_hooks'] );
        self::assertArrayHasKey( 'wp_ajax_racketmanager_alias_action', $GLOBALS['wp_action_hooks'] );
    }

    public function test_rogue_bare_callback_on_policied_hook(): void {
        $booted   = $this->boot_all_registrations();
        $registry = $booted['registry'];

        // Add bare closure callback to an existing policied hook
        add_action( 'wp_ajax_racketmanager_set_fixture_status', static fn() => 'rogue' );

        $rogue_hooks = $this->find_unpolicied_hooks( $registry );

        self::assertContains( 'wp_ajax_racketmanager_set_fixture_status', $rogue_hooks );
    }

    public function test_rogue_array_callable_on_policied_hook_detected_without_error(): void {
        $booted   = $this->boot_all_registrations();
        $registry = $booted['registry'];

        // Add array callable to an existing policied hook (must not throw TypeError, must be detected as rogue)
        add_action( 'wp_ajax_racketmanager_set_fixture_status', [ $booted['controllers']['fixture'], 'set_fixture_status' ] );

        $rogue_hooks = $this->find_unpolicied_hooks( $registry );

        self::assertContains( 'wp_ajax_racketmanager_set_fixture_status', $rogue_hooks );
    }

    public function test_rogue_fake_rejector_with_valid_method_name_on_wrong_object(): void {
        $booted   = $this->boot_all_registrations();
        $registry = $booted['registry'];

        // 1. stdClass with 'logged_out' method name on a new nopriv action
        add_action( 'wp_ajax_nopriv_racketmanager_fake_valid', [ new \stdClass(), 'logged_out' ] );

        // 2. An adapter object (not an allowed controller) with 'logged_out'
        $adapter = $this->createStub( Account_Ajax_Adapter::class );
        add_action( 'wp_ajax_nopriv_racketmanager_fake_adapter_rejector', [ $adapter, 'logged_out' ] );

        // 3. stdClass with 'logged_out' on an expected rejector action
        $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_match_rubber_status'] = [
            [ new \stdClass(), 'logged_out' ],
        ];

        $rogue_hooks = $this->find_unpolicied_hooks( $registry );

        self::assertContains( 'wp_ajax_nopriv_racketmanager_fake_valid', $rogue_hooks );
        self::assertContains( 'wp_ajax_nopriv_racketmanager_fake_adapter_rejector', $rogue_hooks );
        self::assertContains( 'wp_ajax_nopriv_racketmanager_match_rubber_status', $rogue_hooks );
    }

    public function test_rogue_fake_rejector_on_new_nopriv_name(): void {
        $booted   = $this->boot_all_registrations();
        $registry = $booted['registry'];

        // Add fake rejector to a new nopriv action
        add_action( 'wp_ajax_nopriv_racketmanager_fake_action', [ new \stdClass(), 'non_existent_rejector' ] );

        $rogue_hooks = $this->find_unpolicied_hooks( $registry );

        self::assertContains( 'wp_ajax_nopriv_racketmanager_fake_action', $rogue_hooks );
    }

    public function test_rogue_rejector_plus_extra_callback(): void {
        $booted   = $this->boot_all_registrations();
        $registry = $booted['registry'];

        // Add rejector AND bare callback to a nopriv hook
        add_action( 'wp_ajax_nopriv_racketmanager_mixed_action', [ new Frontend_Ajax_Controller( $this->createStub( Frontend_Ajax_Adapter::class ), new Wp_Http_Request() ), 'logged_out' ] );
        add_action( 'wp_ajax_nopriv_racketmanager_mixed_action', static fn() => 'extra' );

        $rogue_hooks = $this->find_unpolicied_hooks( $registry );
        self::assertContains( 'wp_ajax_nopriv_racketmanager_mixed_action', $rogue_hooks );
    }
}
