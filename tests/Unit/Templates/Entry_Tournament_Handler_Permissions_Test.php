<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates;

use Racketmanager\Tests\Helpers\Creates_Event_Row_Collaborators;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Queries\Club_Entry_Selection_Service;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Query;
use Racketmanager\Application\Competition\Queries\Tournament_Entry_Access;
use Racketmanager\Domain\Club\Club_Player;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Season_Collection;
use Racketmanager\Domain\DTO\Club\Club_Player_DTO;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Tournament\Tournament_Entry;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Competition_Shortcode_Adapter;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Tests\Helpers\Club_Test_Factory;
use Racketmanager\Tests\Helpers\Creates_Event_Query_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Tests\Helpers\Player_Test_Factory;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;

/**
 * Handler to real template tests: the tournament entry form permissions are decided by the producer, never by the template.
 */
final class Entry_Tournament_Handler_Permissions_Test extends TestCase {
    use Creates_Event_Row_Collaborators;
    use Creates_Event_Query_Service;
    use Manages_Wordpress_Globals;

    private const int PLAYER_ID = 42;
    private const int OTHER_ID  = 99;

    private const string MSG_CLOSED_WITHDRAW = 'You can still withdraw from events.';
    private const string MSG_OTHER_USER      = 'You can not make changes to a entry form for someone else.';

    private Shortcode_Template_Renderer $template_renderer;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        // Deliberately contradict the query: the template must not consult WordPress for permissions.
        $GLOBALS['wp_stubs_current_user_id']  = 12345;
        $GLOBALS['wp_stubs_current_user_can'] = true;
        $GLOBALS['wp_stubs_clubs'][1]         = (object) [ 'id' => 1, 'name' => 'Leigh Tennis Club' ];

        $this->template_renderer = new Shortcode_Template_Renderer(
            new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
            new Club_Presenter(),
            new Player_Presenter()
        );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    /**
     * @return array<string, array{int, bool, bool, bool, bool, bool, ?string}>
     */
    public static function role_and_phase_provider(): array {
        // user id, is admin, tournament open, expected changes, expected withdrawal, expected editable form, expected alert text.
        return [
            'own player, tournament open'        => [ self::PLAYER_ID, false, true, true, true, true, null ],
            'own player, entries closed'         => [ self::PLAYER_ID, false, false, false, true, false, self::MSG_CLOSED_WITHDRAW ],
            'administrator, entries closed'      => [ self::OTHER_ID, true, false, true, true, true, null ],
            'another user, tournament open'      => [ self::OTHER_ID, false, true, false, false, false, self::MSG_OTHER_USER ],
            'another user, entries closed'       => [ self::OTHER_ID, false, false, false, false, false, null ],
            'anonymous user, tournament open'    => [ 0, false, true, false, false, false, self::MSG_OTHER_USER ],
        ];
    }

    private function present_entry( Get_Competition_Entry_Handler $handler, Get_Competition_Entry_Query $query ): Shortcode_View_Model {
        $result = $handler->handle( $query );
        if ( $result->is_error() ) {
            return Shortcode_View_Model::error( $result->error_message ?? '' );
        }
        $adapter = new Competition_Shortcode_Adapter(
            fixture_row_handler: $this->create_fixture_row_handler(),
            competition_shortcode_presenter: new Competition_Shortcode_Presenter(
                new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
                new Club_Presenter(),
                new Player_Presenter()
            ),
            tournament_presenter: new Tournament_Presenter( 'd/m/Y' ),
            player_presenter: new Player_Presenter(),
            request: new Wp_Http_Request()
        );

        return $adapter->present_entry( $result );
    }

    #[DataProvider( 'role_and_phase_provider' )]
    public function test_handler_supplies_permissions_and_template_renders_them(
        int $user_id,
        bool $is_admin,
        bool $open,
        bool $expected_changes,
        bool $expected_withdrawal,
        bool $expected_editable,
        ?string $expected_alert
    ): void {
        $handler = $this->create_handler( $open );
        $vm      = $this->present_entry( $handler, new Get_Competition_Entry_Query( tournament_name: 'Summer Open', user_id: $user_id, is_admin: $is_admin ) );

        $this->assertFalse( $vm->is_error() );
        $this->assertSame( $expected_changes, $vm->vars['changes_allowed'] );
        $this->assertSame( $expected_withdrawal, $vm->vars['withdrawal_allowed'] );
        $this->assertSame( $is_admin, $vm->vars['can_manage'] );

        $warnings = [];
        set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
            static function ( $errno, $errstr, $errfile, $errline ) use ( &$warnings ) {
                $warnings[] = "$errstr on $errfile:$errline";
                return true;
            }
        );
        try {
            $html = $this->template_renderer->render( $vm->template, $vm->vars, $vm->template_type );
        } finally {
            restore_error_handler();
        }

        $this->assertSame( [], $warnings );
        $this->assertSame( $expected_editable, 0 === preg_match( '/id="contactno"[^>]*\sreadonly/', $html ) ); // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
        $this->assertSame( $expected_changes || $expected_withdrawal, str_contains( $html, 'id="entrySubmit"' ) );
        $this->assertSame( $expected_withdrawal, str_contains( $html, 'id="tournamentWithdraw"' ) );
        if ( null !== $expected_alert ) {
            $this->assertStringContainsString( $expected_alert, $html );
        }
    }

    public function test_template_defaults_to_read_only_when_producer_supplies_no_permissions(): void {
        $handler = $this->create_handler( true );
        $vm      = $this->present_entry( $handler, new Get_Competition_Entry_Query( tournament_name: 'Summer Open', user_id: self::PLAYER_ID ) );
        $vars    = $vm->vars;
        unset( $vars['changes_allowed'], $vars['withdrawal_allowed'], $vars['can_manage'], $vars['has_permission'], $vars['is_own_player'] );

        $html = $this->template_renderer->render( $vm->template, $vars, $vm->template_type );

        $this->assertMatchesRegularExpression( '/id="contactno"[^>]*\sreadonly/', $html );
        $this->assertStringNotContainsString( 'id="entrySubmit"', $html );
    }

    public function test_access_policy_rules(): void {
        $own_open = Tournament_Entry_Access::resolve( true, false, 7, 7, false );
        $this->assertTrue( $own_open->is_own_player );
        $this->assertTrue( $own_open->changes_allowed );

        $zero_user = Tournament_Entry_Access::resolve( true, false, 0, 0, false );
        $this->assertFalse( $zero_user->is_own_player, 'An anonymous user must never match a missing player' );
        $this->assertFalse( $zero_user->has_permission );

        $admin_closed = Tournament_Entry_Access::resolve( false, true, 1, 7, true, entered: true );
        $this->assertTrue( $admin_closed->changes_allowed );
        $this->assertTrue( $admin_closed->withdrawal_allowed );

        $admin_unphased = Tournament_Entry_Access::resolve( false, false, 1, 7, true );
        $this->assertFalse( $admin_unphased->changes_allowed, 'Admins may only edit during the closed phase' );
        $this->assertFalse( $admin_unphased->withdrawal_allowed );
    }

    /**
     * @return array<string, array{int, bool, string, ?int, bool, bool, bool}>
     */
    public static function phase_and_pending_provider(): array {
        // user id, is admin, phase, entry status, expected changes, expected withdrawal, expected confirm.
        return [
            'own player, open, pending'              => [ self::PLAYER_ID, false, 'open', 0, true, true, false ],
            'own player, open, no entry'              => [ self::PLAYER_ID, false, 'open', null, true, false, false ],
            'own player, closed, pending'             => [ self::PLAYER_ID, false, 'close', 0, false, true, true ],
            'own player, closed, no entry'            => [ self::PLAYER_ID, false, 'close', null, false, false, false ],
            'own player, closed, unpaid'              => [ self::PLAYER_ID, false, 'close', 1, false, true, false ],
            'own player, closed, withdrawn'           => [ self::PLAYER_ID, false, 'close', 3, false, false, false ],
            'own player, closed, invoice-pending'     => [ self::PLAYER_ID, false, 'close', 4, false, true, false ],
            'own player, withdrawal, pending'         => [ self::PLAYER_ID, false, 'withdraw', 0, false, false, true ],
            'own player, started, pending'            => [ self::PLAYER_ID, false, 'start', 0, false, false, false ],
            'own player, withdrawal, confirmed'       => [ self::PLAYER_ID, false, 'withdraw', 2, false, false, false ],
            'administrator, closed, pending'         => [ self::OTHER_ID, true, 'close', 0, true, true, true ],
            'administrator, closed, no entry'         => [ self::OTHER_ID, true, 'close', null, true, false, false ],
            'administrator, closed, unpaid'           => [ self::OTHER_ID, true, 'close', 1, true, true, false ],
            'administrator, closed, withdrawn'        => [ self::OTHER_ID, true, 'close', 3, true, false, false ],
            'administrator, withdrawal, pending'      => [ self::OTHER_ID, true, 'withdraw', 0, false, false, true ],
            'administrator, started, pending'         => [ self::OTHER_ID, true, 'start', 0, false, false, true ],
            'outsider, open, pending'                  => [ self::OTHER_ID, false, 'open', 0, false, false, false ],
            'outsider, closed, pending'                => [ self::OTHER_ID, false, 'close', 0, false, false, false ],
            'outsider, withdrawal, pending'            => [ self::OTHER_ID, false, 'withdraw', 0, false, false, false ],
            'outsider, started, pending'               => [ self::OTHER_ID, false, 'start', 0, false, false, false ],
            'administrator, open, pending'             => [ self::OTHER_ID, true, 'open', 0, true, true, false ],
            'administrator, completed, pending'        => [ self::OTHER_ID, true, 'end', 0, false, false, false ],
        ];
    }

    #[DataProvider( 'phase_and_pending_provider' )]
    public function test_entry_permissions_follow_phase_and_pending_status(
        int $user_id,
        bool $is_admin,
        string $phase,
        ?int $entry_status,
        bool $expected_changes,
        bool $expected_withdrawal,
        bool $expected_confirm
    ): void {
        $handler = $this->create_handler( 'open' === $phase, $phase, $entry_status );
        $vm      = $this->present_entry( $handler, new Get_Competition_Entry_Query( tournament_name: 'Summer Open', user_id: $user_id, is_admin: $is_admin ) );

        $this->assertFalse( $vm->is_error() );
        $this->assertSame( $expected_changes, $vm->vars['changes_allowed'], 'Changes allowed mismatch' );
        $this->assertSame( $expected_withdrawal, $vm->vars['withdrawal_allowed'], 'Withdrawal allowed mismatch' );
        $this->assertSame( $expected_confirm, $vm->vars['confirm_allowed'], "Confirm allowed mismatch for entry status: $entry_status, phase: $phase" );
    }

    private function create_handler( bool $open, ?string $phase = null, ?int $entry_status = 1 ): Get_Competition_Entry_Handler {
        $phase ??= $open ? 'open' : 'close';
        $club_service         = $this->createStub( Club_Service::class );
        $player_service       = $this->createStub( Player_Service::class );
        $comp_service         = $this->createStub( Competition_Service::class );
        $tournament_service   = $this->createStub( Tournament_Service::class );
        $registration_service = $this->createStub( Registration_Service::class );
        $comp_entry_service   = $this->createStub( Competition_Entry_Service::class );

        $today        = new DateTimeImmutable( '2026-06-01', new DateTimeZone( 'UTC' ) );
        $date_open    = $today->modify( '-20 days' )->format( 'Y-m-d' );
        $date_closing    = $today->modify(
            match ( $phase ) {
            'open'  => '+10 days',
            'close' => '-5 days',
            default => '-10 days',
            }
        )->format( 'Y-m-d' );
        $date_withdrawal = match ( $phase ) {
            'withdraw' => $today->modify( '-2 days' )->format( 'Y-m-d' ),
            'start'    => $today->modify( '-5 days' )->format( 'Y-m-d' ),
            'end'      => $today->modify( '-5 days' )->format( 'Y-m-d' ),
            default    => null,
        };
        $date_start      = in_array( $phase, [ 'start', 'end' ], true ) ? $today->modify( '-2 days' )->format( 'Y-m-d' ) : $today->modify( '+30 days' )->format( 'Y-m-d' );
        $date_end        = 'end' === $phase ? $today->modify( '-1 days' )->format( 'Y-m-d' ) : ( 'start' === $phase ? $today->modify( '+7 days' )->format( 'Y-m-d' ) : $today->modify( '+37 days' )->format( 'Y-m-d' ) );

        $competition = Competition_Test_Factory::create(
            id: 8,
            name: 'Summer Open',
            type: Competition_Type::TOURNAMENT,
            seasons: [ '2026' => [ 'name' => '2026', 'date_closing' => $date_closing ] ],
            current_season: [ 'name' => '2026', 'date_closing' => $date_closing ],
        );
        $competition->set_is_open( true );

        $tournament = Tournament::from_object(
            (object) [
                'id'             => 1,
                'competition_id' => 8,
                'name'           => 'Summer Open',
                'season'         => '2026',
                'date_open'      => $date_open,
                'date_start'     => $date_start,
                'date_end'       => $date_end,
                'date_closing'   => $date_closing,
                'date_withdrawal' => $date_withdrawal,
                'fees'           => (object) [ 'competition' => 5, 'event' => 10 ],
            ]
        );
        $tournament->set_tournament_info( new \DateTimeImmutable( '2026-06-01 12:00:00', new \DateTimeZone( 'UTC' ) ) );
        $this->assertSame( $phase, $tournament->current_phase, 'Fixture tournament phase must match the requested state' );

        $player = Player_Test_Factory::create_sparse(
            [
                'id'            => self::PLAYER_ID,
                'firstname'     => 'Roger',
                'surname'       => 'Federer',
                'display_name'  => 'Roger Federer',
                'gender'        => 'M',
                'year_of_birth' => 1986,
                'age'           => 40,
                'contactno'     => '07123456789',
                'user_email'    => 'roger@example.com',
                'btm'           => '12345678',
            ]
        );

        $tournament_service->method( 'get_tournament_by_name' )->willReturn( $tournament );
        $tournament_service->method( 'get_fees' )->willReturn( (object) [ 'competition' => 5, 'event' => 10 ] );
        $tournament_service->method( 'get_events_for_tournament' )->willReturn( [] );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $player_service->method( 'get_player' )->willReturn( $player );
        $registration_service->method( 'get_clubs_for_player' )->willReturn(
            [
                new Club_Player_DTO( $player, Club_Test_Factory::create( id: 1, name: 'Leigh Tennis Club', shortcode: 'LTC' ), new Club_Player() ),
            ]
        );
        $tournament_entry = null === $entry_status ? null : Tournament_Entry::from_object(
            (object) [
                'id'            => 10,
                'tournament_id' => 1,
                'player_id'     => self::PLAYER_ID,
                'status'        => $entry_status,
                'fee'           => 15,
                'club_id'       => 1,
            ]
        );
        $comp_entry_service->method( 'get_tournament_entry_by_tournament_and_player' )->willReturn( $tournament_entry );

        return new Get_Competition_Entry_Handler(
            club_entry_selection: new Club_Entry_Selection_Service( $club_service, $player_service ),
            competition_service: $comp_service,
            tournament_event: $tournament_service,
            tournament_lookup: $tournament_service,
            tournament_overview: $tournament_service,
            tournament_player: $tournament_service,
            player_service: $player_service,
            club_service: $club_service,
            team_service: $this->createStub( Team_Service::class ),
            registration_service: $registration_service,
            competition_entry_service: $comp_entry_service,
            finance_service: $this->createStub( Finance_Service::class ),
            event_query_service: $this->event_query_service(),
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );
    }
}
