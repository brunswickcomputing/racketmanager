<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Shortcodes;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Club\DTOs\Club_Competitions_Result;
use Racketmanager\Application\Club\DTOs\Club_Invoices_Result;
use Racketmanager\Application\Club\DTOs\Club_Overview_Result;
use Racketmanager\Application\Club\DTOs\Club_Players_Result;
use Racketmanager\Application\Club\DTOs\Club_Role_Modal_Result;
use Racketmanager\Application\Club\DTOs\Club_Roles_Result;
use Racketmanager\Application\Club\Queries\Get_Club_Competitions_Handler;
use Racketmanager\Application\Club\Queries\Get_Club_Invoices_Handler;
use Racketmanager\Application\Club\Queries\Get_Club_Players_Handler;
use Racketmanager\Application\Club\Queries\Get_Club_Role_Modal_Handler;
use Racketmanager\Application\Club\Queries\Get_Club_Roles_Handler;
use Racketmanager\Application\Matches\DTOs\Match_Detail_Result;
use Racketmanager\Application\Matches\DTOs\Match_Header_Result;
use Racketmanager\Application\Matches\DTOs\Match_Score_Result;
use Racketmanager\Application\Matches\Queries\Get_Match_Detail_Handler;
use Racketmanager\Application\Matches\Queries\Get_Match_Header_Handler;
use Racketmanager\Application\Matches\Queries\Get_Match_Score_Handler;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Presentation\Presenters\Match_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use Racketmanager\Services\Club_Service;
use Racketmanager\Application\Club\Queries\Get_Club_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Handler;
use Racketmanager\Application\Event\DTOs\Event_Clubs_Result;
use Racketmanager\Application\Event\DTOs\Event_Draw_Result;
use Racketmanager\Application\Event\DTOs\Event_Dropdown_Result;
use Racketmanager\Application\Event\DTOs\Event_Matches_Result;
use Racketmanager\Application\Event\DTOs\Event_Page_Result;
use Racketmanager\Application\Event\DTOs\Event_Partner_Result;
use Racketmanager\Application\Event\DTOs\Event_Players_Result;
use Racketmanager\Application\Event\DTOs\Event_Standings_Result;
use Racketmanager\Application\Event\DTOs\Event_Team_Matches_Result;
use Racketmanager\Application\Event\DTOs\Event_Teams_Result;
use Racketmanager\Application\Event\DTOs\Team_Order_Players_Result;
use Racketmanager\Application\Event\Queries\Get_Event_Clubs_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Draw_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Dropdown_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Matches_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Partner_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Players_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Standings_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Team_Matches_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Teams_Handler;
use Racketmanager\Application\Event\Queries\Get_Team_Order_Players_Handler;
use Racketmanager\Application\General\DTOs\Alert_Result;
use Racketmanager\Application\General\DTOs\Favourites_Result;
use Racketmanager\Application\General\DTOs\Invoice_Result;
use Racketmanager\Application\General\DTOs\Memberships_Result;
use Racketmanager\Application\General\DTOs\Player_Result;
use Racketmanager\Application\General\DTOs\Player_Search_Result;
use Racketmanager\Application\General\DTOs\Players_Result;
use Racketmanager\Application\General\DTOs\Purchase_Order_Result;
use Racketmanager\Application\General\DTOs\Team_Order_Result;
use Racketmanager\Application\General\Queries\Get_Alert_Handler;
use Racketmanager\Application\General\Queries\Get_Favourites_Handler;
use Racketmanager\Application\General\Queries\Get_Invoice_Handler;
use Racketmanager\Application\General\Queries\Get_Memberships_Handler;
use Racketmanager\Application\General\Queries\Get_Player_Handler;
use Racketmanager\Application\General\Queries\Get_Player_Search_Handler;
use Racketmanager\Application\General\Queries\Get_Players_Handler;
use Racketmanager\Application\General\Queries\Get_Purchase_Order_Handler;
use Racketmanager\Application\General\Queries\Get_Team_Order_Handler;
use Racketmanager\Application\League\Queries\Get_League_Archive_Handler;
use Racketmanager\Application\League\Queries\Get_League_Championship_Handler;
use Racketmanager\Application\League\Queries\Get_League_Crosstable_Handler;
use Racketmanager\Application\League\Queries\Get_League_Last_Five_Handler;
use Racketmanager\Application\League\Queries\Get_League_Match_Dropdown_Handler;
use Racketmanager\Application\League\Queries\Get_League_Matches_Handler;
use Racketmanager\Application\League\Queries\Get_League_Players_Handler;
use Racketmanager\Application\League\Queries\Get_League_Season_Dropdown_Handler;
use Racketmanager\Application\League\Queries\Get_League_Standings_Handler;
use Racketmanager\Application\League\Queries\Get_League_Teams_Handler;
use Racketmanager\Application\Login\DTOs\Login_Form_Result;
use Racketmanager\Application\Login\DTOs\Member_Account_Form_Result;
use Racketmanager\Application\Login\DTOs\Password_Lost_Form_Result;
use Racketmanager\Application\Login\DTOs\Password_Reset_Form_Result;
use Racketmanager\Application\Login\Queries\Get_Login_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Member_Account_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Password_Lost_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Password_Reset_Form_Handler;
use Racketmanager\Application\Message\Queries\Get_Message_Handler;
use Racketmanager\Application\Message\DTOs\Message_Detail_Result;
use Racketmanager\Application\Message\DTOs\Messages_List_Result;
use Racketmanager\Application\Message\Queries\Get_Messages_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Latest_Tournament_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Order_Of_Play_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Draws_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Events_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Match_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Matches_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Overview_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Players_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Winners_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Withdrawal_Handler;
use Racketmanager\Application\Matches\DTOs\Match_List_Result;
use Racketmanager\Application\Matches\Queries\Get_Daily_Matches_Handler;
use Racketmanager\Application\Matches\Queries\Get_Latest_Results_Handler;
use Racketmanager\Presentation\View_Models\Club_View_Model;
use Racketmanager\Presentation\View_Models\Competition_View_Model;
use Racketmanager\Presentation\View_Models\League_Standings_View_Model;
use Racketmanager\Presentation\View_Models\Matches_List_View_Model;
use Racketmanager\Presentation\Presenters\Club_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\League_Standings_Presenter;
use Racketmanager\Presentation\Presenters\Matches_List_Presenter;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Club_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Competition_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Email_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Event_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Fixture_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Fixture_Shortcode_Controller;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\General_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\League_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Login_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Matches_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Message_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Shortcode_Registrar;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Tournament_Shortcode_Adapter;
use Racketmanager\Presentation\Presenters\Email_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Container_Bootstrap;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Player_Query_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Player_Stats_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Public\Shortcodes;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Tests\Helpers\Creates_Competition_Season_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use ReflectionProperty;
use stdClass;

class Shortcode_Adapters_Bootstrap_Test extends TestCase {
    private const array EXPECTED_SHORTCODE_DEFINITIONS = [
        [ 'dailymatches', 'matches_shortcode_adapter', 'show_daily_matches' ],
        [ 'latest_results', 'matches_shortcode_adapter', 'show_latest_results' ],
        [ 'players', 'general_shortcode_adapter', 'show_players' ],
        [ 'player', 'general_shortcode_adapter', 'show_player' ],
        [ 'favourites', 'general_shortcode_adapter', 'show_favourites' ],
        [ 'invoice', 'general_shortcode_adapter', 'show_invoice' ],
        [ 'purchase-order', 'general_shortcode_adapter', 'show_purchase_order' ],
        [ 'memberships', 'general_shortcode_adapter', 'show_memberships' ],
        [ 'search-players', 'general_shortcode_adapter', 'show_player_search' ],
        [ 'team-order', 'general_shortcode_adapter', 'show_team_order' ],
        [ 'show-alert', 'general_shortcode_adapter', 'show_alert' ],

        [ 'clubs', 'club_shortcode_adapter', 'show_clubs' ],
        [ 'club', 'club_shortcode_adapter', 'show_club' ],
        [ 'club-players', 'club_shortcode_adapter', 'show_club_players' ],
        [ 'club-roles', 'club_shortcode_adapter', 'show_club_roles' ],
        [ 'club-role-modal', 'club_shortcode_adapter', 'show_club_role_modal' ],
        [ 'club-competitions', 'club_shortcode_adapter', 'show_club_competitions' ],
        [ 'club-event', 'club_shortcode_adapter', 'show_club_event' ],
        [ 'club-team', 'club_shortcode_adapter', 'show_club_team' ],
        [ 'club-invoices', 'club_shortcode_adapter', 'show_club_invoices' ],
        [ 'team-edit', 'club_shortcode_adapter', 'show_team_edit_modal' ],

        [ 'competitions', 'competition_shortcode_adapter', 'show_competitions' ],
        [ 'competition', 'competition_shortcode_adapter', 'show_competition' ],
        [ 'competition-overview', 'competition_shortcode_adapter', 'show_competition_overview' ],
        [ 'competition-events', 'competition_shortcode_adapter', 'show_competition_events' ],
        [ 'competition-teams', 'competition_shortcode_adapter', 'show_competition_teams' ],
        [ 'competition-clubs', 'competition_shortcode_adapter', 'show_competition_clubs' ],
        [ 'competition-players', 'competition_shortcode_adapter', 'show_competition_players' ],
        [ 'competition-winners', 'competition_shortcode_adapter', 'show_competition_winners' ],
        [ 'competition-entry', 'competition_shortcode_adapter', 'show_competition_entry' ],
        [ 'competition-entry-payment', 'competition_shortcode_adapter', 'show_competition_entry_payment' ],
        [ 'competition-entry-payment-complete', 'competition_shortcode_adapter', 'show_competition_entry_payment_complete' ],
        [ 'event-dropdown', 'competition_shortcode_adapter', 'show_dropdown' ],

        [ 'match-notification', 'email_shortcode_adapter', 'show_match_notification' ],
        [ 'result-notification', 'email_shortcode_adapter', 'show_result_notification' ],
        [ 'result-notification-captain', 'email_shortcode_adapter', 'show_captain_result_notification' ],
        [ 'result-outstanding-notification', 'email_shortcode_adapter', 'show_result_outstanding_notification' ],
        [ 'club-player-notification', 'email_shortcode_adapter', 'show_club_player_notification' ],
        [ 'match_date_change_notification', 'email_shortcode_adapter', 'show_match_date_change_notification' ],
        [ 'withdrawn-team', 'email_shortcode_adapter', 'show_team_withdrawn' ],
        [ 'withdrawn-team-match', 'email_shortcode_adapter', 'show_withdrawn_team_match' ],
        [ 'event-constitution', 'email_shortcode_adapter', 'show_event_constitution' ],

        [ 'event', 'event_shortcode_adapter', 'show_event' ],
        [ 'event-standings', 'event_shortcode_adapter', 'show_event_standings' ],
        [ 'event-draw', 'event_shortcode_adapter', 'show_event_draw' ],
        [ 'event-matches', 'event_shortcode_adapter', 'show_event_matches' ],
        [ 'event-clubs', 'event_shortcode_adapter', 'show_event_clubs' ],
        [ 'event-teams', 'event_shortcode_adapter', 'show_event_teams' ],
        [ 'event-players', 'event_shortcode_adapter', 'show_event_players' ],
        [ 'event-partner', 'event_shortcode_adapter', 'show_event_partner' ],
        [ 'event-team-matches', 'event_shortcode_adapter', 'show_event_team_matches' ],
        [ 'team-order-players', 'event_shortcode_adapter', 'show_team_order_players' ],
        [ 'league-dropdown', 'event_shortcode_adapter', 'show_dropdown' ],

        [ 'championship', 'league_shortcode_adapter', 'show_championship' ],
        [ 'leaguearchive', 'league_shortcode_adapter', 'show_archive' ],
        [ 'standings', 'league_shortcode_adapter', 'show_standings' ],
        [ 'crosstable', 'league_shortcode_adapter', 'show_crosstable' ],
        [ 'matches', 'league_shortcode_adapter', 'show_matches' ],

        [ 'fixture', 'fixture_shortcode_controller', 'handle' ],
        [ 'match', 'fixture_shortcode_controller', 'handle' ],

        [ 'teams', 'league_shortcode_adapter', 'show_teams' ],
        [ 'league-players', 'league_shortcode_adapter', 'show_league_players' ],
        [ 'season-dropdown', 'league_shortcode_adapter', 'show_season_dropdown' ],
        [ 'match-dropdown', 'league_shortcode_adapter', 'show_match_dropdown' ],
        [ 'last-5', 'league_shortcode_adapter', 'show_last_5' ],

        [ 'custom-login-form', 'login_shortcode_adapter', 'render_login_form' ],
        [ 'login-form', 'login_shortcode_adapter', 'login_form' ],
        [ 'custom-password-lost-form', 'login_shortcode_adapter', 'render_password_lost_form' ],
        [ 'custom-password-reset-form', 'login_shortcode_adapter', 'render_password_reset_form' ],
        [ 'account-info', 'login_shortcode_adapter', 'generate_member_account_form' ],

        [ 'score', 'matches_shortcode_adapter', 'show_score' ],
        [ 'match-header', 'matches_shortcode_adapter', 'show_match_header' ],
        [ 'match-detail', 'matches_shortcode_adapter', 'show_match_detail' ],

        [ 'messages', 'message_shortcode_adapter', 'show_messages' ],
        [ 'show-message', 'message_shortcode_adapter', 'show_message' ],

        [ 'tournament', 'tournament_shortcode_adapter', 'show_tournament' ],
        [ 'tournament-overview', 'tournament_shortcode_adapter', 'show_tournament_overview' ],
        [ 'tournament-events', 'tournament_shortcode_adapter', 'show_tournament_events' ],
        [ 'tournament-draws', 'tournament_shortcode_adapter', 'show_draws' ],
        [ 'tournament-players', 'tournament_shortcode_adapter', 'show_tournament_players' ],
        [ 'tournament-winners', 'tournament_shortcode_adapter', 'show_tournament_winners' ],
        [ 'tournament-matches', 'tournament_shortcode_adapter', 'show_tournament_matches' ],
        [ 'tournament-match', 'tournament_shortcode_adapter', 'show_tournament_match' ],
        [ 'orderofplay', 'tournament_shortcode_adapter', 'show_order_of_play' ],
        [ 'latest-tournament', 'tournament_shortcode_adapter', 'show_latest_tournament' ],
        [ 'tournament-withdrawal', 'tournament_shortcode_adapter', 'show_tournament_withdrawal_modal' ],
    ];

    use Creates_Competition_Season_Service;
    use Manages_Wordpress_Globals;
    use \Racketmanager\Tests\Helpers\Creates_Event_Row_Collaborators;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_adapters_instantiate(): void {
        $club_adapter = $this->club_adapter();
        $this->assertInstanceOf( Club_Shortcode_Adapter::class, $club_adapter );

        $comp_adapter = $this->competition_adapter();
        $this->assertInstanceOf( Competition_Shortcode_Adapter::class, $comp_adapter );

        $event_adapter = $this->event_adapter();
        $this->assertInstanceOf( Event_Shortcode_Adapter::class, $event_adapter );

        $league_adapter = $this->league_adapter();
        $this->assertInstanceOf( League_Shortcode_Adapter::class, $league_adapter );

        $matches_adapter = $this->matches_adapter();
        $this->assertInstanceOf( Matches_Shortcode_Adapter::class, $matches_adapter );

        $email_adapter = $this->email_adapter();
        $this->assertInstanceOf( Email_Shortcode_Adapter::class, $email_adapter );

        $tournament_adapter = $this->tournament_adapter();
        $this->assertInstanceOf( Tournament_Shortcode_Adapter::class, $tournament_adapter );

        $login_adapter = $this->login_adapter();
        $this->assertInstanceOf( Login_Shortcode_Adapter::class, $login_adapter );

        $message_adapter = new Message_Shortcode_Adapter(
            $this->createStub( Shortcode_View_Presenter::class ),
            $this->createStub( Get_Messages_Handler::class ),
            $this->createStub( Get_Message_Handler::class ),
            new \Racketmanager\Presentation\Presenters\Message_Presenter(),
            new Wp_Http_Request()
        );
        $this->assertInstanceOf( Message_Shortcode_Adapter::class, $message_adapter );

        $general_adapter = $this->general_adapter();
        $this->assertInstanceOf( General_Shortcode_Adapter::class, $general_adapter );
    }

    public function test_shortcode_registrar_definitions_match_expected_callbacks_and_forward_to_handlers(): void {
        $definitions = Shortcode_Registrar::SHORTCODE_DEFINITIONS;
        $service_classes = [
            'matches_shortcode_adapter'     => Matches_Shortcode_Adapter::class,
            'general_shortcode_adapter'     => General_Shortcode_Adapter::class,
            'club_shortcode_adapter'        => Club_Shortcode_Adapter::class,
            'competition_shortcode_adapter' => Competition_Shortcode_Adapter::class,
            'email_shortcode_adapter'       => Email_Shortcode_Adapter::class,
            'event_shortcode_adapter'       => Event_Shortcode_Adapter::class,
            'league_shortcode_adapter'      => League_Shortcode_Adapter::class,
            'fixture_shortcode_controller'  => Fixture_Shortcode_Controller::class,
            'login_shortcode_adapter'       => Login_Shortcode_Adapter::class,
            'message_shortcode_adapter'     => Message_Shortcode_Adapter::class,
            'tournament_shortcode_adapter'  => Tournament_Shortcode_Adapter::class,
        ];
        $expected_definitions = array_map(
            static fn( array $definition ): array => [
                $definition[0],
                $service_classes[ $definition[1] ],
                $definition[2],
            ],
            self::EXPECTED_SHORTCODE_DEFINITIONS
        );
        $this->assertSame( $expected_definitions, $definitions, 'Shortcode tags and callbacks are part of the public API' );
        $this->assertCount( 86, $definitions, 'Expected exactly 86 shortcode registrations' );

        $service_map = [
            General_Shortcode_Adapter::class     => [ 'class' => General_Shortcode_Adapter::class, 'var' => 'general' ],
            Club_Shortcode_Adapter::class        => [ 'class' => Club_Shortcode_Adapter::class, 'var' => 'club' ],
            Competition_Shortcode_Adapter::class => [ 'class' => Competition_Shortcode_Adapter::class, 'var' => 'competition' ],
            Email_Shortcode_Adapter::class       => [ 'class' => Email_Shortcode_Adapter::class, 'var' => 'email' ],
            Event_Shortcode_Adapter::class       => [ 'class' => Event_Shortcode_Adapter::class, 'var' => 'event' ],
            League_Shortcode_Adapter::class      => [ 'class' => League_Shortcode_Adapter::class, 'var' => 'league' ],
            Matches_Shortcode_Adapter::class     => [ 'class' => Matches_Shortcode_Adapter::class, 'var' => 'matches' ],
            Login_Shortcode_Adapter::class       => [ 'class' => Login_Shortcode_Adapter::class, 'var' => 'login' ],
            Message_Shortcode_Adapter::class     => [ 'class' => Message_Shortcode_Adapter::class, 'var' => 'message' ],
            Tournament_Shortcode_Adapter::class  => [ 'class' => Tournament_Shortcode_Adapter::class, 'var' => 'tournament' ],
            Fixture_Shortcode_Controller::class  => [ 'class' => Fixture_Shortcode_Controller::class, 'var' => 'fixture_controller' ],
        ];

        foreach ( $definitions as [ $tag, $service_class, $method_name ] ) {
            $this->assertArrayHasKey( $service_class, $service_map, "Unknown service {$service_class} for [{$tag}]" );
            $adapter_class = $service_map[ $service_class ]['class'];
            $var           = $service_map[ $service_class ]['var'];

            $this->assertTrue(
                method_exists( $adapter_class, $method_name ),
                "[{$tag}] callback {$adapter_class}::{$method_name} is not callable"
            );

            if ( 'fixture_controller' === $var ) {
                continue;
            }

            $legacy_method = $method_name;
            if ( 'login' === $var && 'login_form' === $method_name ) {
                $legacy_method = 'render_login_form';
            }

            if ( 'club' === $var && in_array( $method_name, [ 'show_club_event', 'show_club_team', 'show_team_edit_modal' ], true ) ) {
                // These resolve events/teams through lookups; covered by Club_Shortcode_Adapter_Test.
                continue;
            }

            if ( 'competition' === $var && in_array( $method_name, [ 'show_competition_entry', 'show_competition_entry_payment', 'show_competition_entry_payment_complete' ], true ) ) {
                // These require user session/payment context; covered by Competition_Shortcode_Adapter_Test.
                continue;
            }

            if ( 'email' === $var ) {
                // Email shortcodes require entity IDs and lookups; covered thoroughly by Email_Shortcode_Adapter_Test.
                continue;
            }

            $dummy_output = "rendered_output_for_{$tag}";
            $adapter = $this->create_adapter_with_mock_handler( $var, $method_name, $legacy_method, $dummy_output );
            $result = $adapter->$method_name( [] );
            $this->assertSame( $dummy_output, $result, "[{$tag}] adapter {$adapter_class}::{$method_name} failed to forward to its handler {$legacy_method}" );
        }
    }

    public function test_shortcode_registrar_registers_all_shortcodes_and_login_translation_hook(): void {
        $container = new Simple_Container();
        $dummy_objects = [];

        foreach ( array_unique( array_column( Shortcode_Registrar::SHORTCODE_DEFINITIONS, 1 ) ) as $service_class ) {
            $obj = new class() {
                public function __call( string $name, array $args ) {
                    return '';
                }
            };
            $dummy_objects[ $service_class ] = $obj;
            $container->set( $service_class, fn() => $obj );
        }

        $GLOBALS['shortcode_tags']           = []; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['wp_stubs_added_shortcodes'] = [];
        $GLOBALS['wp_stubs_added_actions']   = [];

        $registrar = new Shortcode_Registrar( $container );
        $registrar->register();

        $this->assertCount( 86, $GLOBALS['shortcode_tags'] );
        $this->assertCount( 86, $GLOBALS['wp_stubs_added_shortcodes'] );

        foreach ( Shortcode_Registrar::SHORTCODE_DEFINITIONS as [ $tag, $service_class, $method ] ) {
            $this->assertArrayHasKey( $tag, $GLOBALS['shortcode_tags'] );
            $expected_callback = [ $dummy_objects[ $service_class ], $method ];
            $this->assertSame( $expected_callback, $GLOBALS['shortcode_tags'][ $tag ] );
        }

        // Verify login translations hook registered on 'init'
        $this->assertArrayHasKey( 'init', $GLOBALS['wp_stubs_added_actions'] );
        $init_actions = $GLOBALS['wp_stubs_added_actions']['init'];
        $has_login_translation = false;
        foreach ( $init_actions as $action ) {
            if ( is_array( $action['callback'] ) && $action['callback'][0] === $dummy_objects[ Login_Shortcode_Adapter::class ] && 'load_translations' === $action['callback'][1] ) {
                $has_login_translation = true;
                break;
            }
        }
        $this->assertTrue( $has_login_translation, 'Expected login load_translations to be registered on init action' );
    }

    public function test_racketmanager_load_shortcodes_delegates_to_shortcode_registrar(): void {
        $mock_registrar = $this->createMock( Shortcode_Registrar::class );
        $mock_registrar->expects( $this->once() )->method( 'register' );

        ( new \Racketmanager\Infrastructure\Wordpress\Component\Component_Hook_Adapter(
            $this->createStub( \Racketmanager\Infrastructure\Wordpress\Component\Component_Coordinator_Interface::class ),
            $mock_registrar
        ) )->load_shortcodes();
    }

    public function test_container_bootstrap_registers_shortcode_registrar(): void {
        $container = Container_Bootstrap::boot();
        $this->assertTrue( $container->has( Shortcode_Registrar::class ) );

        $registrar = $container->get( Shortcode_Registrar::class );
        $this->assertInstanceOf( Shortcode_Registrar::class, $registrar );
        $this->assertSame( $registrar, $container->get( Shortcode_Registrar::class ) );

        $fixture_controller = $container->get( Fixture_Shortcode_Controller::class );
        $fixture_adapter    = $container->get( Fixture_Shortcode_Adapter::class );
        $adapter_property   = new ReflectionProperty( Fixture_Shortcode_Controller::class, 'adapter' );
        $this->assertSame( $fixture_adapter, $adapter_property->getValue( $fixture_controller ) );
    }

    private function create_adapter_with_mock_handler( string $var, string $method_name, string $legacy_method, string $dummy_output ): object { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.varFound

        switch ( $var ) {
            case 'general':
                return $this->general_adapter_forwarding( $method_name, $dummy_output );

            case 'club':
                return $this->club_adapter_forwarding( $method_name, $dummy_output );

            case 'competition':
                return $this->competition_adapter_forwarding( $method_name, $dummy_output );

            case 'email':
                return $this->email_adapter_forwarding( $method_name, $dummy_output );

            case 'event':
                return $this->event_adapter_forwarding( $method_name, $dummy_output );

            case 'league':
                return $this->league_adapter_forwarding( $method_name, $dummy_output );

            case 'login':
                return $this->login_adapter_forwarding( $method_name, $dummy_output );

            case 'message':
                return $this->message_adapter_forwarding( $method_name, $dummy_output );

            case 'tournament':
                return $this->tournament_adapter_forwarding( $method_name, $dummy_output );

            case 'matches':
                return $this->matches_adapter_forwarding( $method_name, $dummy_output );

            default:
                throw new \InvalidArgumentException( "Unknown adapter variable: {$var}" ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    private function login_adapter( array $overrides = [] ): Login_Shortcode_Adapter {
        return new Login_Shortcode_Adapter(
            $overrides['view_presenter'] ?? $this->createStub( Shortcode_View_Presenter::class ),
            $overrides[ Get_Login_Form_Handler::class ] ?? $this->createStub( Get_Login_Form_Handler::class ),
            $overrides[ Get_Password_Lost_Form_Handler::class ] ?? $this->createStub( Get_Password_Lost_Form_Handler::class ),
            $overrides[ Get_Password_Reset_Form_Handler::class ] ?? $this->createStub( Get_Password_Reset_Form_Handler::class ),
            $overrides[ Get_Member_Account_Form_Handler::class ] ?? $this->createStub( Get_Member_Account_Form_Handler::class ),
            $overrides['request'] ?? new Wp_Http_Request()
        );
    }

    private function login_adapter_forwarding( string $method_name, string $dummy_output ): Login_Shortcode_Adapter {
        $class = match ( $method_name ) {
            'login_form', 'render_login_form' => Get_Login_Form_Handler::class,
            'render_password_lost_form'       => Get_Password_Lost_Form_Handler::class,
            'render_password_reset_form'      => Get_Password_Reset_Form_Handler::class,
            'generate_member_account_form'    => Get_Member_Account_Form_Handler::class,
            default => throw new \InvalidArgumentException( "Unknown login method: {$method_name}" ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        };
        $result = match ( $class ) {
            Get_Login_Form_Handler::class          => new Login_Form_Result(),
            Get_Password_Lost_Form_Handler::class  => new Password_Lost_Form_Result(),
            Get_Password_Reset_Form_Handler::class => new Password_Reset_Form_Result(),
            Get_Member_Account_Form_Handler::class => new Member_Account_Form_Result(),
        };
        $handler = $this->createMock( $class );
        $handler->expects( $this->once() )->method( 'handle' )->willReturn( $result );
        $view_presenter = $this->createMock( Shortcode_View_Presenter::class );
        $view_presenter->expects( $this->once() )->method( 'render' )->willReturn( $dummy_output );

        return $this->login_adapter( [ 'view_presenter' => $view_presenter, $class => $handler ] );
    }

    private function message_adapter_forwarding( string $method_name, string $dummy_output ): Message_Shortcode_Adapter {
        $class = match ( $method_name ) {
            'show_messages' => Get_Messages_Handler::class,
            'show_message'  => Get_Message_Handler::class,
            default => throw new \InvalidArgumentException( "Unknown message method: {$method_name}" ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        };
        $result = match ( $class ) {
            Get_Messages_Handler::class => new Messages_List_Result(),
            Get_Message_Handler::class  => new Message_Detail_Result(),
        };
        $handler = $this->createMock( $class );
        $handler->expects( $this->once() )->method( 'handle' )->willReturn( $result );
        $view_presenter = $this->createMock( Shortcode_View_Presenter::class );
        $view_presenter->expects( $this->once() )->method( 'render' )->willReturn( $dummy_output );

        return new Message_Shortcode_Adapter(
            $view_presenter,
            Get_Messages_Handler::class === $class ? $handler : $this->createStub( Get_Messages_Handler::class ),
            Get_Message_Handler::class === $class ? $handler : $this->createStub( Get_Message_Handler::class ),
            new \Racketmanager\Presentation\Presenters\Message_Presenter(),
            new Wp_Http_Request()
        );
    }

    private function general_adapter( array $overrides = [] ): General_Shortcode_Adapter {
        return new General_Shortcode_Adapter(
            $overrides['view_presenter'] ?? $this->createStub( Shortcode_View_Presenter::class ),
            $overrides[ Get_Players_Handler::class ] ?? $this->createStub( Get_Players_Handler::class ),
            $overrides[ Get_Player_Handler::class ] ?? $this->createStub( Get_Player_Handler::class ),
            $overrides[ Get_Favourites_Handler::class ] ?? $this->createStub( Get_Favourites_Handler::class ),
            $overrides[ Get_Invoice_Handler::class ] ?? $this->createStub( Get_Invoice_Handler::class ),
            $overrides[ Get_Purchase_Order_Handler::class ] ?? $this->createStub( Get_Purchase_Order_Handler::class ),
            $overrides[ Get_Memberships_Handler::class ] ?? $this->createStub( Get_Memberships_Handler::class ),
            $overrides[ Get_Player_Search_Handler::class ] ?? $this->createStub( Get_Player_Search_Handler::class ),
            $overrides[ Get_Team_Order_Handler::class ] ?? $this->createStub( Get_Team_Order_Handler::class ),
            $overrides[ Get_Alert_Handler::class ] ?? $this->createStub( Get_Alert_Handler::class ),
            $overrides['player_presenter'] ?? new \Racketmanager\Presentation\Presenters\Player_Presenter(),
            $overrides['invoice_presenter'] ?? new \Racketmanager\Presentation\Presenters\Invoice_Presenter(),
            $overrides['request'] ?? new Wp_Http_Request()
        );
    }

    private function general_adapter_forwarding( string $method_name, string $dummy_output ): General_Shortcode_Adapter {
        $class = match ( $method_name ) {
            'show_players'        => Get_Players_Handler::class,
            'show_player'         => Get_Player_Handler::class,
            'show_favourites'     => Get_Favourites_Handler::class,
            'show_invoice'        => Get_Invoice_Handler::class,
            'show_purchase_order' => Get_Purchase_Order_Handler::class,
            'show_memberships'    => Get_Memberships_Handler::class,
            'show_player_search'  => Get_Player_Search_Handler::class,
            'show_team_order'     => Get_Team_Order_Handler::class,
            'show_alert'          => Get_Alert_Handler::class,
            default => throw new \InvalidArgumentException( "Unknown general method: {$method_name}" ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        };
        $result = match ( $class ) {
            Get_Players_Handler::class        => new Players_Result(),
            Get_Player_Handler::class         => new Player_Result(),
            Get_Favourites_Handler::class     => new Favourites_Result(),
            Get_Invoice_Handler::class        => new Invoice_Result(),
            Get_Purchase_Order_Handler::class => new Purchase_Order_Result(),
            Get_Memberships_Handler::class    => new Memberships_Result(),
            Get_Player_Search_Handler::class  => new Player_Search_Result(),
            Get_Team_Order_Handler::class     => new Team_Order_Result(),
            Get_Alert_Handler::class          => new Alert_Result(),
        };
        $handler = $this->createMock( $class );
        $handler->expects( $this->once() )->method( 'handle' )->willReturn( $result );
        $view_presenter = $this->createMock( Shortcode_View_Presenter::class );
        $view_presenter->expects( $this->once() )->method( 'render' )->willReturn( $dummy_output );

        return $this->general_adapter( [ 'view_presenter' => $view_presenter, $class => $handler ] );
    }

    private function club_adapter( array $overrides = [] ): Club_Shortcode_Adapter {
        return new Club_Shortcode_Adapter(
            $overrides['club_service'] ?? $this->createStub( Club_Service::class ),
            $this->createStub( Club_Service::class ),
            $overrides['get_club'] ?? $this->createStub( Get_Club_Handler::class ),
            $overrides['club_presenter'] ?? $this->createStub( Club_Shortcode_Presenter::class ),
            $overrides['players'] ?? $this->createStub( Get_Club_Players_Handler::class ),
            $overrides['roles'] ?? $this->createStub( Get_Club_Roles_Handler::class ),
            $overrides['role_modal'] ?? $this->createStub( Get_Club_Role_Modal_Handler::class ),
            $overrides['competitions'] ?? $this->createStub( Get_Club_Competitions_Handler::class ),
            $overrides['invoices'] ?? $this->createStub( Get_Club_Invoices_Handler::class ),
            $overrides['view_presenter'] ?? $this->createStub( Shortcode_View_Presenter::class ),
            $overrides['competition_presenter'] ?? $this->createStub( Competition_Shortcode_Presenter::class ),
            $overrides['event_query_service'] ?? $this->createStub( \Racketmanager\Services\Competition\Event_Query_Service::class ),
            $overrides['event_repository'] ?? $this->createStub( \Racketmanager\Domain\Competition\Ports\Event_Repository_Interface::class ),
            $overrides['team_repository'] ?? $this->createStub( \Racketmanager\Domain\Team\Ports\Team_Repository_Interface::class ),
            roster_policy: $this->createStub( \Racketmanager\Application\Player\Ports\Player_Roster_Policy_Interface::class ),
            club_presenter: $overrides['real_club_presenter'] ?? new \Racketmanager\Presentation\Presenters\Club_Presenter(),
            player_presenter: $overrides['player_presenter'] ?? new \Racketmanager\Presentation\Presenters\Player_Presenter(),
            invoice_presenter: $overrides['invoice_presenter'] ?? new \Racketmanager\Presentation\Presenters\Invoice_Presenter(),
            team_details_presenter: $overrides['team_details_presenter'] ?? new \Racketmanager\Presentation\Presenters\Team_Details_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway(), new \Racketmanager\Services\Settings_Service() )
        );
    }

    private function club_adapter_forwarding( string $method_name, string $dummy_output ): Club_Shortcode_Adapter {
        if ( 'show_club' === $method_name ) {
            $handler = $this->createMock( Get_Club_Handler::class );
            $handler->expects( $this->once() )->method( 'handle' )->willReturn( new Club_Overview_Result( club_details: (object) [ 'id' => 1 ] ) );
            $presenter = $this->createMock( Club_Shortcode_Presenter::class );
            $presenter->expects( $this->once() )->method( 'render' )->willReturn( $dummy_output );

            return $this->club_adapter( [ 'get_club' => $handler, 'club_presenter' => $presenter ] );
        }

        $view_presenter = $this->createMock( Shortcode_View_Presenter::class );
        $view_presenter->expects( $this->once() )->method( 'render' )->willReturn( $dummy_output );
        $overrides = [ 'view_presenter' => $view_presenter ];

        $handlers = [
            'show_club_players'      => [ 'players', Get_Club_Players_Handler::class, new Club_Players_Result() ],
            'show_club_roles'        => [ 'roles', Get_Club_Roles_Handler::class, new Club_Roles_Result() ],
            'show_club_role_modal'   => [ 'role_modal', Get_Club_Role_Modal_Handler::class, new Club_Role_Modal_Result() ],
            'show_club_competitions' => [ 'competitions', Get_Club_Competitions_Handler::class, new Club_Competitions_Result() ],
            'show_club_invoices'     => [ 'invoices', Get_Club_Invoices_Handler::class, new Club_Invoices_Result() ],
        ];
        if ( isset( $handlers[ $method_name ] ) ) {
            [ $key, $class, $result ] = $handlers[ $method_name ];
            $handler                  = $this->createMock( $class );
            $handler->expects( $this->once() )->method( 'handle' )->willReturn( $result );
            $overrides[ $key ] = $handler;
        } else {
            $club_service = $this->createMock( Club_Service::class );
            $club_service->expects( $this->once() )->method( 'get_clubs_with_details' )->willReturn( [] );
            $overrides['club_service'] = $club_service;
        }

        return $this->club_adapter( $overrides );
    }

    private function competition_adapter( array $overrides = [] ): Competition_Shortcode_Adapter {
        $renderer       = $overrides['template_renderer'] ?? $this->createStub( Shortcode_Template_Renderer::class );
        $view_presenter = $overrides['view_presenter'] ?? new Shortcode_View_Presenter( $renderer );
        $comp_service   = $overrides['competition_service'] ?? $this->createStub( Competition_Service::class );
        $club_service   = $overrides['club_service'] ?? $this->createStub( Club_Service::class );
        $player_service = $overrides['player_service'] ?? $this->createStub( Player_Service::class );

        return new Competition_Shortcode_Adapter(
            fixture_row_handler: $this->create_fixture_row_handler(),
            competition_shortcode_presenter: $overrides['competition_shortcode_presenter'] ?? new Competition_Shortcode_Presenter( new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ), new \Racketmanager\Presentation\Presenters\Club_Presenter(), new Player_Presenter() ),
            tournament_presenter: $overrides['tournament_presenter'] ?? new Tournament_Presenter(),
            player_presenter: $overrides['player_presenter'] ?? new Player_Presenter(),
            request: $overrides['request'] ?? new Wp_Http_Request(),
            competition_service: $comp_service,
            club_service: $club_service,
            team_service: $overrides['team_service'] ?? $this->createStub( Team_Service::class ),
            player_service: $player_service,
            tournament_service: $overrides['tournament_service'] ?? $this->createStub( Tournament_Service::class ),
            finance_service: $overrides['finance_service'] ?? $this->createStub( Finance_Service::class ),
            registration_service: $overrides['registration_service'] ?? $this->createStub( Registration_Service::class ),
            competition_entry_service: $overrides['competition_entry_service'] ?? $this->createStub( Competition_Entry_Service::class ),
            template_renderer: $renderer,
            get_competition_handler: $overrides['get_competition_handler'] ?? $this->createStub( Get_Competition_Handler::class ),
            overview_handler: $overrides['overview_handler'] ?? new \Racketmanager\Application\Competition\Queries\Get_Competition_Overview_Handler( $comp_service, $comp_service, $this->createStub( \Racketmanager\Services\Competition\Competition_Season_Service::class ) ),
            events_handler: $overrides['events_handler'] ?? new \Racketmanager\Application\Competition\Queries\Get_Competition_Events_Handler( $comp_service, $comp_service, $this->competition_season_service() ),
            teams_handler: $overrides['teams_handler'] ?? new \Racketmanager\Application\Competition\Queries\Get_Competition_Teams_Handler( $comp_service, $comp_service, $this->competition_season_service() ),
            clubs_handler: $overrides['clubs_handler'] ?? new \Racketmanager\Application\Competition\Queries\Get_Competition_Clubs_Handler( $comp_service, $comp_service, $comp_service, $club_service, $this->createStub( Player_Stats_Service::class ), $this->competition_season_service() ),
            players_handler: $overrides['players_handler'] ?? new \Racketmanager\Application\Competition\Queries\Get_Competition_Players_Handler(
                $comp_service,
                $player_service,
                $this->createStub( Player_Query_Service::class ),
                $this->createStub( Player_Stats_Service::class ),
                $this->competition_season_service()
            ),
            winners_handler: $overrides['winners_handler'] ?? new \Racketmanager\Application\Competition\Queries\Get_Competition_Winners_Handler( $comp_service, $comp_service, $this->competition_season_service() ),
            view_presenter: $view_presenter,
            option_service: $overrides['option_service'] ?? $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class )
        );
    }

    private function competition_adapter_forwarding( string $method_name, string $dummy_output ): Competition_Shortcode_Adapter {
        if ( 'show_competition' === $method_name ) {
            $handler = $this->createMock( Get_Competition_Handler::class );
            $handler->expects( $this->once() )->method( 'handle' )->willReturn( new \Racketmanager\Application\Competition\DTOs\Competition_Page_Result( template: 'competition' ) );
            $presenter = $this->createMock( Competition_Shortcode_Presenter::class );
            $presenter->expects( $this->once() )->method( 'render' )->willReturn( $dummy_output );

            return $this->competition_adapter(
                [
                    'get_competition_handler'         => $handler,
                    'competition_shortcode_presenter' => $presenter,
                ]
            );
        }

        $renderer = $this->createStub( Shortcode_Template_Renderer::class );
        $renderer->method( 'render' )->willReturn( $dummy_output );
        $renderer->method( 'render_alert' )->willReturn( $dummy_output );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp = Competition_Test_Factory::create( id: 1, name: 'Test Comp', seasons: Competition_Test_Factory::season_list() );
        $comp_service->method( 'get_by_id' )->willReturn( $comp );
        $comp_service->method( 'get_by_criteria' )->willReturn( [ $comp ] );
        $comp_service->method( 'get_events_for_competition' )->willReturn( [] );
        $comp_service->method( 'get_winners_for_competition' )->willReturn( [] );

        return $this->competition_adapter(
            [
                'template_renderer'   => $renderer,
                'competition_service' => $comp_service,
            ]
        );
    }

    private function matches_adapter( array $overrides = [] ): Matches_Shortcode_Adapter {
        return new Matches_Shortcode_Adapter(
            $overrides['daily'] ?? $this->createStub( Get_Daily_Matches_Handler::class ),
            $overrides['latest'] ?? $this->createStub( Get_Latest_Results_Handler::class ),
            $overrides['presenter'] ?? $this->createStub( Matches_List_Presenter::class ),
            $overrides['score'] ?? $this->createStub( Get_Match_Score_Handler::class ),
            $overrides['header'] ?? $this->createStub( Get_Match_Header_Handler::class ),
            $overrides['detail'] ?? $this->createStub( Get_Match_Detail_Handler::class ),
            $overrides['match_presenter'] ?? $this->createStub( Match_Shortcode_Presenter::class ),
            $overrides['request'] ?? new Wp_Http_Request(),
            $this->row_handler(),
            $this->createStub( \Racketmanager\Application\Ports\Current_User_Interface::class )
        );
    }

    private function row_handler(): \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler {
        return new \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler(
            $this->createStub( \Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface::class ),
            $this->createStub( \Racketmanager\Application\Club\Ports\Team_Service_Interface::class ),
            $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class ),
            $this->createStub( \Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface::class ),
            $this->createStub( \Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface::class ),
            new \Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query( $this->createStub( \Racketmanager\Domain\Club\Ports\Club_Repository_Interface::class ) )
        );
    }

    private function matches_adapter_forwarding( string $method_name, string $dummy_output ): Matches_Shortcode_Adapter {
        if ( in_array( $method_name, [ 'show_daily_matches', 'show_latest_results' ], true ) ) {
            $daily_handler = $this->createMock( Get_Daily_Matches_Handler::class );
            $daily_handler->expects( 'show_daily_matches' === $method_name ? $this->once() : $this->never() )->method( 'handle' )->willReturn( new Match_List_Result() );
            $latest_handler = $this->createMock( Get_Latest_Results_Handler::class );
            $latest_handler->expects( 'show_latest_results' === $method_name ? $this->once() : $this->never() )->method( 'handle' )->willReturn( new Match_List_Result() );
            $presenter = $this->createMock( Matches_List_Presenter::class );
            $presenter->method( 'present_daily' )->willReturn( new Matches_List_View_Model( 'matches-daily' ) );
            $presenter->method( 'present_latest_results' )->willReturn( new Matches_List_View_Model( 'matches-results' ) );
            $presenter->expects( $this->once() )->method( 'render' )->willReturn( $dummy_output );

            return $this->matches_adapter( [ 'daily' => $daily_handler, 'latest' => $latest_handler, 'presenter' => $presenter ] );
        }

        $map = [
            'show_score'        => [ 'score', Get_Match_Score_Handler::class, 'render_score', Match_Score_Result::class ],
            'show_match_header' => [ 'header', Get_Match_Header_Handler::class, 'render_header', Match_Header_Result::class ],
            'show_match_detail' => [ 'detail', Get_Match_Detail_Handler::class, 'render_detail', Match_Detail_Result::class ],
        ];
        [ $key, $handler_class, $render_method, $result_class ] = $map[ $method_name ];

        $handler = $this->createMock( $handler_class );
        $handler->expects( $this->once() )->method( 'handle' )->willReturn( new $result_class() );
        $presenter = $this->createMock( Match_Shortcode_Presenter::class );
        $presenter->expects( $this->once() )->method( $render_method )->willReturn( $dummy_output );

        return $this->matches_adapter( [ $key => $handler, 'match_presenter' => $presenter ] );
    }

    private function league_adapter( array $overrides = [] ): League_Shortcode_Adapter {
        return new League_Shortcode_Adapter(
            current_user: $this->create_current_user(),
            fixture_row_handler: $this->default_row_handler(),
            archive_presenter: $overrides['archive_presenter'] ?? new \Racketmanager\Presentation\Presenters\League_Archive_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() ),
            tournament_presenter: $overrides['tournament_presenter'] ?? new \Racketmanager\Presentation\Presenters\Tournament_Presenter(),
            team_details_presenter: $overrides['team_details_presenter'] ?? new \Racketmanager\Presentation\Presenters\Team_Details_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway(), new \Racketmanager\Services\Settings_Service() ),
            player_presenter: $overrides['player_presenter'] ?? new \Racketmanager\Presentation\Presenters\Player_Presenter(),
            fixture_presenter: $overrides['fixture_presenter'] ?? new \Racketmanager\Presentation\Presenters\Fixture_Presenter(
                new \Racketmanager\Services\Fixture\Fixture_Link_Service(),
                new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway(),
                new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' )
            ),
            request: $overrides['request'] ?? new Wp_Http_Request(),
            get_league_standings_handler: $overrides['get_league_standings_handler'] ?? $this->createStub( Get_League_Standings_Handler::class ),
            league_standings_presenter: $overrides['league_standings_presenter'] ?? $this->createStub( League_Standings_Presenter::class ),
            view_presenter: $overrides['view_presenter'] ?? $this->createStub( Shortcode_View_Presenter::class ),
            championship_handler: $overrides['championship_handler'] ?? $this->createStub( Get_League_Championship_Handler::class ),
            archive_handler: $overrides['archive_handler'] ?? $this->createStub( Get_League_Archive_Handler::class ),
            crosstable_handler: $overrides['crosstable_handler'] ?? $this->createStub( Get_League_Crosstable_Handler::class ),
            matches_handler: $overrides['matches_handler'] ?? $this->createStub( Get_League_Matches_Handler::class ),
            teams_handler: $overrides['teams_handler'] ?? $this->createStub( Get_League_Teams_Handler::class ),
            players_handler: $overrides['players_handler'] ?? $this->createStub( Get_League_Players_Handler::class ),
            season_dropdown_handler: $overrides['season_dropdown_handler'] ?? $this->createStub( Get_League_Season_Dropdown_Handler::class ),
            match_dropdown_handler: $overrides['match_dropdown_handler'] ?? $this->createStub( Get_League_Match_Dropdown_Handler::class ),
            last_5_handler: $overrides['last_5_handler'] ?? $this->createStub( Get_League_Last_Five_Handler::class ),
            template_renderer: $overrides['template_renderer'] ?? $this->createStub( Shortcode_Template_Renderer::class )
        );
    }

    private function league_adapter_forwarding( string $method_name, string $dummy_output ): League_Shortcode_Adapter {
        if ( 'show_standings' === $method_name ) {
            $handler = $this->createMock( Get_League_Standings_Handler::class );
            $handler->expects( $this->once() )->method( 'handle' )->willReturn( new \Racketmanager\Application\League\DTOs\League_Standings_Result() );
            $presenter = $this->createMock( League_Standings_Presenter::class );
            $presenter->expects( $this->once() )->method( 'render' )->willReturn( $dummy_output );

            return $this->league_adapter(
                [
                    'get_league_standings_handler' => $handler,
                    'league_standings_presenter'   => $presenter,
                ]
            );
        }

        $map = [
            'show_championship'      => [ 'championship_handler', Get_League_Championship_Handler::class, new \Racketmanager\Application\League\DTOs\League_Championship_Result() ],
            'show_archive'           => [ 'archive_handler', Get_League_Archive_Handler::class, new \Racketmanager\Application\League\DTOs\League_Archive_Result( league: (object) [ 'sport' => 'tennis' ], event: (object) [ 'id' => 1 ] ) ],
            'show_crosstable'        => [ 'crosstable_handler', Get_League_Crosstable_Handler::class, new \Racketmanager\Application\League\DTOs\League_Crosstable_Result() ],
            'show_matches'           => [ 'matches_handler', Get_League_Matches_Handler::class, new \Racketmanager\Application\League\DTOs\League_Matches_Result() ],
            'show_teams'             => [ 'teams_handler', Get_League_Teams_Handler::class, new \Racketmanager\Application\League\DTOs\League_Teams_Result() ],
            'show_league_players'    => [ 'players_handler', Get_League_Players_Handler::class, new \Racketmanager\Application\League\DTOs\League_Players_Result() ],
            'show_season_dropdown'   => [ 'season_dropdown_handler', Get_League_Season_Dropdown_Handler::class, new \Racketmanager\Application\League\DTOs\League_Season_Dropdown_Result() ],
            'show_match_dropdown'    => [ 'match_dropdown_handler', Get_League_Match_Dropdown_Handler::class, new \Racketmanager\Application\League\DTOs\League_Match_Dropdown_Result() ],
            'show_last_5'            => [ 'last_5_handler', Get_League_Last_Five_Handler::class, new \Racketmanager\Application\League\DTOs\League_Last_Five_Result() ],
        ];

        [ $key, $handler_class, $result ] = $map[ $method_name ];

        $handler = $this->createMock( $handler_class );
        $handler->expects( $this->once() )->method( 'handle' )->willReturn( $result );
        $presenter = $this->createMock( Shortcode_View_Presenter::class );
        $presenter->expects( $this->once() )->method( 'render' )->willReturn( $dummy_output );

        return $this->league_adapter(
            [
                $key             => $handler,
                'view_presenter' => $presenter,
            ]
        );
    }

    private function email_adapter( array $overrides = [] ): Email_Shortcode_Adapter {
        return new Email_Shortcode_Adapter(
            $overrides['fixture_repository'] ?? $this->createStub( Fixture_Repository_Interface::class ),
            $overrides['presenter'] ?? $this->createStub( Email_Shortcode_Presenter::class ),
            $overrides['template_renderer'] ?? $this->createStub( Shortcode_Template_Renderer::class ),
            $overrides['event_query_service'] ?? $this->createStub( \Racketmanager\Services\Competition\Event_Query_Service::class ),
            $overrides['league_query_service'] ?? $this->createStub( \Racketmanager\Services\Competition\League_Query_Service::class ),
            $overrides['team_repository'] ?? $this->createStub( \Racketmanager\Domain\Team\Ports\Team_Repository_Interface::class ),
            $overrides['league_repository'] ?? $this->createStub( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class ),
            $overrides['event_repository'] ?? $this->createStub( \Racketmanager\Domain\Competition\Ports\Event_Repository_Interface::class ),
            $overrides['competition_repository'] ?? $this->createStub( \Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface::class ),
            $this->row_handler(),
            $this->createStub( \Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface::class )
        );
    }

    private function email_adapter_forwarding( string $method_name, string $dummy_output ): Email_Shortcode_Adapter {
        $fixture_repo = $this->createStub( Fixture_Repository_Interface::class );
        $fixture      = Fixture_Factory::from_object( (object) [ 'id' => 123, 'league_id' => 1 ] );
        $fixture_repo->method( 'find_by_id' )->willReturn( $fixture );

        $renderer = $this->createMock( Shortcode_Template_Renderer::class );
        $renderer->expects( $this->once() )->method( 'render' )->willReturn( $dummy_output );

        return $this->email_adapter(
            [
                'fixture_repository' => $fixture_repo,
                'template_renderer'  => $renderer,
            ]
        );
    }

    private function event_adapter( array $overrides = [] ): Event_Shortcode_Adapter {
        return new Event_Shortcode_Adapter(
            competition_shortcode_presenter: $overrides['competition_shortcode_presenter'] ?? new \Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter( new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ), new \Racketmanager\Presentation\Presenters\Club_Presenter(), new \Racketmanager\Presentation\Presenters\Player_Presenter() ),
            tournament_presenter: $overrides['tournament_presenter'] ?? new \Racketmanager\Presentation\Presenters\Tournament_Presenter(),
            player_presenter: $overrides['player_presenter'] ?? new \Racketmanager\Presentation\Presenters\Player_Presenter(),
            team_details_presenter: $overrides['team_details_presenter'] ?? new \Racketmanager\Presentation\Presenters\Team_Details_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway(), new \Racketmanager\Services\Settings_Service() ),
            current_user: $this->create_current_user(),
            fixture_row_handler: $this->create_fixture_row_handler(),
            template_renderer: $overrides['template_renderer'] ?? new Shortcode_Template_Renderer( new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ), new \Racketmanager\Presentation\Presenters\Club_Presenter(), new Player_Presenter() ),
            view_presenter: $overrides['view_presenter'] ?? $this->createStub( Shortcode_View_Presenter::class ),
            event_handler: $overrides['event_handler'] ?? $this->createStub( Get_Event_Handler::class ),
            standings_handler: $overrides['standings_handler'] ?? $this->createStub( Get_Event_Standings_Handler::class ),
            draw_handler: $overrides['draw_handler'] ?? $this->createStub( Get_Event_Draw_Handler::class ),
            matches_handler: $overrides['matches_handler'] ?? $this->createStub( Get_Event_Matches_Handler::class ),
            clubs_handler: $overrides['clubs_handler'] ?? $this->createStub( Get_Event_Clubs_Handler::class ),
            teams_handler: $overrides['teams_handler'] ?? $this->createStub( Get_Event_Teams_Handler::class ),
            players_handler: $overrides['players_handler'] ?? $this->createStub( Get_Event_Players_Handler::class ),
            partner_handler: $overrides['partner_handler'] ?? $this->createStub( Get_Event_Partner_Handler::class ),
            team_matches_handler: $overrides['team_matches_handler'] ?? $this->createStub( Get_Event_Team_Matches_Handler::class ),
            team_order_players_handler: $overrides['team_order_players_handler'] ?? $this->createStub( Get_Team_Order_Players_Handler::class ),
            dropdown_handler: $overrides['dropdown_handler'] ?? $this->createStub( Get_Event_Dropdown_Handler::class )
        );
    }

    private function event_adapter_forwarding( string $method_name, string $dummy_output ): Event_Shortcode_Adapter {
        $map = [
            'show_event'              => [ 'event_handler', Get_Event_Handler::class, new Event_Page_Result() ],
            'show_event_standings'    => [ 'standings_handler', Get_Event_Standings_Handler::class, new Event_Standings_Result() ],
            'show_event_draw'         => [ 'draw_handler', Get_Event_Draw_Handler::class, new Event_Draw_Result() ],
            'show_event_matches'      => [ 'matches_handler', Get_Event_Matches_Handler::class, new Event_Matches_Result() ],
            'show_event_clubs'        => [ 'clubs_handler', Get_Event_Clubs_Handler::class, new Event_Clubs_Result() ],
            'show_event_teams'        => [ 'teams_handler', Get_Event_Teams_Handler::class, new Event_Teams_Result() ],
            'show_event_players'      => [ 'players_handler', Get_Event_Players_Handler::class, new Event_Players_Result() ],
            'show_event_partner'      => [ 'partner_handler', Get_Event_Partner_Handler::class, new Event_Partner_Result() ],
            'show_event_team_matches' => [ 'team_matches_handler', Get_Event_Team_Matches_Handler::class, new Event_Team_Matches_Result() ],
            'show_team_order_players' => [ 'team_order_players_handler', Get_Team_Order_Players_Handler::class, new Team_Order_Players_Result() ],
            'show_dropdown'           => [ 'dropdown_handler', Get_Event_Dropdown_Handler::class, new Event_Dropdown_Result() ],
        ];

        [ $key, $handler_class, $result ] = $map[ $method_name ];

        $handler = $this->createMock( $handler_class );
        $handler->expects( $this->once() )->method( 'handle' )->willReturn( $result );
        $presenter = $this->createMock( Shortcode_View_Presenter::class );
        $presenter->expects( $this->once() )->method( 'render' )->willReturn( $dummy_output );

        return $this->event_adapter(
            [
                $key             => $handler,
                'view_presenter' => $presenter,
            ]
        );
    }

    private function tournament_adapter( array $overrides = [] ): Tournament_Shortcode_Adapter {
        return new Tournament_Shortcode_Adapter(
            tournament_presenter: $overrides['tournament_presenter'] ?? new \Racketmanager\Presentation\Presenters\Tournament_Presenter(),
            player_presenter: $overrides['player_presenter'] ?? new \Racketmanager\Presentation\Presenters\Player_Presenter(),
            request: $overrides['request'] ?? new Wp_Http_Request(),
            view_presenter: $overrides['view_presenter'] ?? $this->createStub( Shortcode_View_Presenter::class ),
            tournament_handler: $overrides['tournament_handler'] ?? $this->createStub( Get_Tournament_Handler::class ),
            overview_handler: $overrides['overview_handler'] ?? $this->createStub( Get_Tournament_Overview_Handler::class ),
            events_handler: $overrides['events_handler'] ?? $this->createStub( Get_Tournament_Events_Handler::class ),
            draws_handler: $overrides['draws_handler'] ?? $this->createStub( Get_Tournament_Draws_Handler::class ),
            players_handler: $overrides['players_handler'] ?? $this->createStub( Get_Tournament_Players_Handler::class ),
            winners_handler: $overrides['winners_handler'] ?? $this->createStub( Get_Tournament_Winners_Handler::class ),
            matches_handler: $overrides['matches_handler'] ?? $this->createStub( Get_Tournament_Matches_Handler::class ),
            match_handler: $overrides['match_handler'] ?? $this->createStub( Get_Tournament_Match_Handler::class ),
            order_of_play_handler: $overrides['order_of_play_handler'] ?? $this->createStub( Get_Order_Of_Play_Handler::class ),
            latest_tournament_handler: $overrides['latest_tournament_handler'] ?? $this->createStub( Get_Latest_Tournament_Handler::class ),
            withdrawal_handler: $overrides['withdrawal_handler'] ?? $this->createStub( Get_Tournament_Withdrawal_Handler::class ),
            template_renderer: $overrides['template_renderer'] ?? $this->createStub( Shortcode_Template_Renderer::class ),
            competition_service: $overrides['competition_service'] ?? null,
            order_of_play_presenter: $overrides['order_of_play_presenter'] ?? null
        );
    }

    private function tournament_adapter_forwarding( string $method_name, string $dummy_output ): Tournament_Shortcode_Adapter {
        $tournament = new Tournament();
        $tournament->set_id( 123 );
        $map = [
            'show_tournament'                  => [ 'tournament_handler', Get_Tournament_Handler::class, new \Racketmanager\Application\Tournament\DTOs\Tournament_Result( tournament: $tournament, template: '' ) ],
            'show_tournament_overview'         => [ 'overview_handler', Get_Tournament_Overview_Handler::class, new \Racketmanager\Application\Tournament\DTOs\Tournament_Overview_Result( tournament: $tournament, template: '' ) ],
            'show_tournament_events'           => [ 'events_handler', Get_Tournament_Events_Handler::class, new \Racketmanager\Application\Tournament\DTOs\Tournament_Events_Result( tournament: $tournament, events: [] ) ],
            'show_draws'                       => [ 'draws_handler', Get_Tournament_Draws_Handler::class, new \Racketmanager\Application\Tournament\DTOs\Tournament_Draws_Result( tournament: $tournament, draws: [] ) ],
            'show_tournament_players'          => [ 'players_handler', Get_Tournament_Players_Handler::class, new \Racketmanager\Application\Tournament\DTOs\Tournament_Players_Result( tournament: $tournament, players: [] ) ],
            'show_tournament_winners'          => [ 'winners_handler', Get_Tournament_Winners_Handler::class, new \Racketmanager\Application\Tournament\DTOs\Tournament_Winners_Result( tournament: $tournament, winners: [] ) ],
            'show_tournament_matches'          => [ 'matches_handler', Get_Tournament_Matches_Handler::class, new \Racketmanager\Application\Tournament\DTOs\Tournament_Matches_Result( tournament: $tournament, tournament_fixtures: [] ) ],
            'show_tournament_match'            => [ 'match_handler', Get_Tournament_Match_Handler::class, new \Racketmanager\Application\Tournament\DTOs\Tournament_Match_Result( tournament: $tournament ) ],
            'show_order_of_play'               => [ 'order_of_play_handler', Get_Order_Of_Play_Handler::class, new \Racketmanager\Application\Tournament\DTOs\Order_Of_Play_Result( finals_order: [] ) ],
            'show_latest_tournament'           => [ 'latest_tournament_handler', Get_Latest_Tournament_Handler::class, new \Racketmanager\Application\Tournament\DTOs\Latest_Tournament_Result( redirect_url: '/tournaments/' ) ],
            'show_tournament_withdrawal_modal' => [ 'withdrawal_handler', Get_Tournament_Withdrawal_Handler::class, new \Racketmanager\Application\Tournament\DTOs\Tournament_Withdrawal_Result( tournament_id: 123 ) ],
        ];

        [ $key, $handler_class, $result ] = $map[ $method_name ];

        $handler = $this->createMock( $handler_class );
        $handler->expects( $this->once() )->method( 'handle' )->willReturn( $result );
        $presenter = $this->createMock( Shortcode_View_Presenter::class );
        $presenter->expects( $this->once() )->method( 'render' )->willReturn( $dummy_output );

        $order_of_play_presenter = new \Racketmanager\Presentation\Presenters\Order_Of_Play_Presenter(
            $this->createStub( \Racketmanager\Application\Ports\Option_Gateway_Interface::class )
        );

        return $this->tournament_adapter(
            [
                $key                      => $handler,
                'view_presenter'          => $presenter,
                'order_of_play_presenter' => $order_of_play_presenter,
            ]
        );
    }

    private function default_row_handler(): \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler {
        return new \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler(
            $this->createStub( \Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface::class ),
            $this->createStub( \Racketmanager\Application\Club\Ports\Team_Service_Interface::class ),
            $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class ),
            $this->createStub( \Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface::class ),
            $this->createStub( \Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface::class ),
            new \Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query( $this->createStub( \Racketmanager\Domain\Club\Ports\Club_Repository_Interface::class ) )
        );
    }
}
