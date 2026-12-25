<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory;
use Racketmanager\Application\Competition\Ports\Competition_Event_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Racketmanager\Infrastructure\Wordpress\Messages\Club_Message_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Day_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Tournament_Message_Lookup;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Tests\Helpers\Player_Test_Factory;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\League_Team;
use Racketmanager\Domain\Competition\Season_Collection;
use Racketmanager\Domain\DTO\League\League_Player_Entry_DTO;
use Racketmanager\Domain\Enums\Team_Profile;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Infrastructure\Wordpress\Request\Competition\Competition_Entry_Request_Factory;
use Racketmanager\Application\Tournament\DTO\Tournament_Entry_Request_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Entry_Response_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Invoice_Details_DTO;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Accepted_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Submitted_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Withdrawn_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;
use Racketmanager\Domain\Value_Objects\Money;
use Racketmanager\Domain\Tournament\Tournament_Entry;
use Racketmanager\Infrastructure\Events\Simple_Domain_Event_Dispatcher;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Tests\Helpers\Creates_View_Renderer;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Repositories\Club_Repository;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Repositories\League_Repository;
use Racketmanager\Repositories\League_Team_Repository;
use Racketmanager\Repositories\Team_Repository;
use Racketmanager\Repositories\Tournament_Entry_Repository;
use Racketmanager\Repositories\Tournament_Repository;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Fixture_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

#[AllowMockObjectsWithoutExpectations]
class Competition_Entry_Service_Test extends TestCase {
    use Creates_View_Renderer;
    use Manages_Wordpress_Globals;

    private Competition_Entry_Service $service;
    private Competition_Service $competition_service;
    private Event_Repository_Interface|MockObject $event_repository;
    private Player_Repository_Interface $player_repository;
    private Event_Query_Service $event_query_service;
    private Team_Repository|MockObject $team_repository;
    private Club_Repository $club_repository;
    private League_Repository $league_repository;
    private League_Team_Repository|MockObject $league_team_repository;
    private Tournament_Entry_Repository|MockObject $tournament_entry_repository;
    private Player_Service|MockObject $player_service;
    /** @var array<string, array<int|string, Player>> players the Validator finds, keyed by search term then value. */
    private array $validator_players = [];
    private Tournament_Repository $tournament_repository;
    private Tournament_Service $tournament_service;
    private Club_Service $club_service;
    private Finance_Service|MockObject $finance_service;
    private Option_Service|MockObject $option_service;
    private ?Mailer_Interface $mailer_override = null;
    private ?\Racketmanager\Application\Ports\Transaction_Manager_Interface $transactions_override = null;
    private \Racketmanager\Application\Ports\View_Renderer_Interface|\PHPUnit\Framework\MockObject\Stub $view_renderer;
    private ?Club $club_to_return;
    private ?Competition $competition_to_return;
    private array $events_to_return = [];
    private Domain_Event_Dispatcher_Interface $event_dispatcher;
    private Fixture_Repository_Interface|MockObject $fixture_repository;
    private \Racketmanager\Domain\Fixture\Ports\Team_Fixture_Lock_Interface|MockObject $team_fixture_lock;
    private ?\Racketmanager\Application\Ports\Logger_Interface $logger_override = null;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $GLOBALS['wp_stubs_options'] = [
            'racketmanager' => [],
        ];

        $this->view_renderer = $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class );
        $this->option_service = $this->createMock( Option_Service::class );
        $this->option_service->method( 'get_confirmation_email' )->willReturn( 'league@test.local' );

        $this->competition_service = $this->createMock( Competition_Service::class );
        $this->competition_to_return = null;
        $this->competition_service->method( 'get_by_id' )->willReturnCallback( fn() => $this->competition_to_return );
        $this->competition_service->method( 'get_entry_events' )->willReturnCallback(
            fn( Competition $comp, $season = null ) => $comp->get_entry_events( $season, $this->event_repository->find_by_competition_id( (int) $comp->id ) )
        );
        $this->event_repository = $this->createMock( Event_Repository_Interface::class );
        $this->event_repository->method( 'find_by_competition_id' )->willReturnCallback(
            fn( int $cid ) => ! empty( $this->events_to_return ) ? $this->events_to_return : [ $this->create_event( 10 ) ] // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        );
        $this->league_repository = $this->createStub( League_Repository::class );
        $this->league_repository->method( 'find_by_id' )->willReturnCallback(
            function ( $id ) {
                if ( ! $id ) {
                    return null;
                }
                $league = new League();
                $league->set_id( (int) $id );
                return $league;
            }
        );
        $this->event_query_service = new Event_Query_Service(
            $this->event_repository,
            null,
            null,
            $this->league_repository
        );
        $this->team_repository = $this->createMock( Team_Repository::class );
        $this->club_repository = $this->createMock( Club_Repository::class );
        $this->league_team_repository = $this->createMock( League_Team_Repository::class );
        $this->player_service = $this->createMock( Player_Service::class );
        $this->event_dispatcher = $this->createStub( Domain_Event_Dispatcher_Interface::class );
        $this->tournament_repository = $this->createStub( Tournament_Repository::class );
        $this->tournament_service = $this->createStub( Tournament_Service::class );
        $this->club_service = $this->createStub( Club_Service::class );
        $this->finance_service = $this->createMock( Finance_Service::class );

        $container = new Simple_Container();
        $container->set( Competition_Service::class, $this->competition_service );
        $container->set( Competition_Event_Reader_Interface::class, $this->competition_service );
        $container->set( Competition_Event_Removal_Interface::class, $this->competition_service );
        $container->set( Event_Repository_Interface::class, $this->event_repository );
        $container->set( Player_Service::class, $this->player_service );
        $this->validator_players = [];
        $player_repository       = $this->createStub( Player_Repository_Interface::class );
        $this->player_repository = $player_repository;
        $player_repository->method( 'find' )->willReturnCallback(
            fn( $value, string $search_term = 'id' ): ?Player => $this->validator_players[ $search_term ][ $value ] ?? null
        );
        $container->set( Player_Repository_Interface::class, $player_repository );

        $club = new Club();
        $club->set_id( 1 );
        $club->set_name( 'Test Club' );
        $club->set_shortcode( 'TC' );
        $this->club_to_return = $club;
        $this->club_repository->method( 'find_by_id' )->willReturnCallback( fn() => $this->club_to_return );
        $this->club_service->method( 'get_club' )->willReturnCallback( fn( $cid = null ) => ! empty( $cid ) ? $this->club_to_return : throw new Club_Not_Found_Exception( Club_Message_Lookup::club_not_found( (int) $cid ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped

        $this->tournament_entry_repository = $this->createMock( Tournament_Entry_Repository::class );
        $this->fixture_repository          = $this->createMock( Fixture_Repository_Interface::class );
        $this->team_fixture_lock           = $this->createMock( \Racketmanager\Domain\Fixture\Ports\Team_Fixture_Lock_Interface::class );

        $this->service = $this->create_competition_entry_service();
    }

    private function create_competition_entry_service(): Competition_Entry_Service {
        return new Competition_Entry_Service(
            view_renderer: $this->view_renderer,
            club_repository: $this->club_repository,
            league_repository: $this->league_repository,
            league_team_repository: $this->league_team_repository,
            team_repository: $this->team_repository,
            tournament_repository: $this->tournament_repository,
            tournament_entry_repository: $this->tournament_entry_repository,
            club_service: $this->club_service,
            club_command_service: $this->club_service,
            competition_service: $this->competition_service,
            finance_service: $this->finance_service,
            player_service: $this->player_service,
            tournament_service: $this->tournament_service,
            event_query_service: $this->event_query_service,
            mailer: $this->mailer_override ?? $this->createStub( Mailer_Interface::class ),
            option_service: $this->option_service,
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ),
            transactions: $this->transactions_override ?? new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager(),
            player_repository: $this->player_repository,
            event_repository: $this->event_repository,
            event_dispatcher: $this->event_dispatcher,
            fixture_repository: $this->fixture_repository,
            team_fixture_lock: $this->team_fixture_lock,
            logger: $this->logger_override ?? $this->createStub( \Racketmanager\Application\Ports\Logger_Interface::class )
        );
    }

    public function test_construct_with_required_collaborators(): void {
        $this->assertInstanceOf( Competition_Entry_Service::class, $this->create_competition_entry_service() );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function create_competition( array $settings = [], array $season_overrides = [] ): Competition {
        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Summer League',
            type: Competition_Type::LEAGUE,
            seasons: Competition_Test_Factory::season_map(
                '2026',
                array_merge(
                    [
                        'date_open'    => '2026-05-25',
                        'date_closing' => '2026-07-01',
                        'date_start'   => '2026-07-31',
                        'date_end'     => '2026-11-28',
                    ],
                    $season_overrides
                )
            ),
            settings: array_merge(
                [
                    'match_day_restriction' => '1',
                    'match_day_weekends' => '1',
                ],
                $settings
            )
        );
        $this->competition_to_return = $competition;
        return $competition;
    }

    private function call_service( object $target, string $method, mixed ...$args ): mixed {
        try {
            return $target->$method( ...$args );
        } catch ( Validation_Failed_Exception $e ) {
            return $e;
        }
    }

    private function assert_league_entry_error( mixed $result, string $code, ?string $message = null ): void {
        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( $code, array_keys( $result->errors ) );
        $this->assertNotContains( 'acceptance', array_keys( $result->errors ) );
        $this->assertNotContains( 'Competition not open for entries', $result->messages );
        if ( null !== $message ) {
            $this->assertContains( $message, $result->messages );
        }
    }

    private function create_event( int $id, string $type = 'MD', int $num_rubbers = 4 ): Event {
        $raw = new stdClass();
        $raw->id = $id;
        $raw->name = 'Mens Doubles Event ' . $id;
        $raw->type = $type;
        $raw->num_rubbers = $num_rubbers;
        $raw->settings = array( 'match_days_allowed' => [ '1' => '1', '2' => '1', '5' => '1', '6' => '1' ] );
        $raw->seasons = '[{"name":"2026"}]';
        $raw->competition_id = 1;
        return Event::from_object( $raw );
    }

    private function create_mock_team( int $id, string $title, int $club_id = 1, string $type = 'MD' ): Team {
        $team = new Team();
        $team->set_id( $id );
        $team->set_title( $title );
        $team->set_club_id( $club_id );
        $team->set_type( $type );
        return $team;
    }

    private function create_league_entry_data( array $overrides = [] ): array {
        return array_replace(
            [
                'competitionId'        => '1',
                'season'               => '2026',
                'clubId'               => '1',
                'acceptance'           => '1',
                'numCourtsAvailable'   => '4',
                'competition_events'   => '10',
                'event'                => [ 10 ],
                'event_teams'          => [ 10 => '101,102' ],
                'teamEvent'            => [ 10 => [ 101, 102 ] ],
                'teamEventTitle'       => [ 10 => [ 101 => 'Club Team 1', 102 => 'Club Team 2' ] ],
                'captain'              => [ 10 => [ 101 => 'John', 102 => 'Jane' ] ],
                'captainId'            => [ 10 => [ 101 => '1', 102 => '2' ] ],
                'contactno'            => [ 10 => [ 101 => '0123456789', 102 => '0987654321' ] ],
                'contactemail'         => [ 10 => [ 101 => 'john@test.local', 102 => 'jane@test.local' ] ],
                'matchday'             => [ 10 => [ 101 => '1', 102 => '2' ] ],
                'matchtime'            => [ 10 => [ 101 => '19:00:00', 102 => '19:00:00' ] ],
            ],
            $overrides
        );
    }

    private function create_single_team_league_entry_data( int $team_id = 101, string $team_title = 'Club Team 1', array $overrides = [] ): array {
        return array_replace(
            [
                'competitionId'        => '1',
                'season'               => '2026',
                'clubId'               => '1',
                'acceptance'           => '1',
                'numCourtsAvailable'   => '4',
                'competition_events'   => '10',
                'event'                => [ 10 ],
                'event_teams'          => [ 10 => (string) $team_id ],
                'teamEvent'            => [ 10 => [ $team_id ] ],
                'teamEventTitle'       => [ 10 => [ $team_id => $team_title ] ],
                'captain'              => [ 10 => [ $team_id => 'John' ] ],
                'captainId'            => [ 10 => [ $team_id => '1' ] ],
                'contactno'            => [ 10 => [ $team_id => '0123456789' ] ],
                'contactemail'         => [ 10 => [ $team_id => 'john@test.local' ] ],
                'matchday'             => [ 10 => [ $team_id => '1' ] ],
                'matchtime'            => [ 10 => [ $team_id => '19:00:00' ] ],
            ],
            $overrides
        );
    }

    private function setup_mock_teams( Team ...$teams ): void {
        $map = [];
        foreach ( $teams as $team ) {
            $map[ $team->get_id() ] = $team;
        }
        $this->team_repository->method( 'find_by_id' )
            ->willReturnCallback( fn( $id ) => $map[ (int) $id ] ?? null );
    }

    private function setup_match_secretary_and_notifications(): void {
        $this->player_service->method( 'update_contact_details' );
        $secretary = Player_Test_Factory::create( display_name: 'Match Secretary', email: 'secretary@test.local' );
        $this->player_service->method( 'get_match_secretary_details' )->willReturn( $secretary );
    }

    private function create_tournament_entry_request( array $overrides = [] ): Tournament_Entry_Request_DTO {
        $data = array_merge(
            [
                'tournament_id'    => '1',
                'season'           => '2026',
                'playerId'         => '10',
                'clubId'           => '1',
                'contactemail'     => 'player@test.local',
                'contactno'        => '0123456789',
                'btm'              => '12345',
                'acceptance'       => '1',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ],
            $overrides
        );
        return Tournament_Request_Factory::entry( $data );
    }

    public function test_request_league_entry_rejects_event_outside_season_allowlist(): void {
        $this->create_competition( [], [ 'entry_events' => [ 99 ] ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $this->create_league_entry_data() ) );

        $this->assert_league_entry_error( $result, 'event', 'events_not_available_for_season' );
    }

    public function test_request_league_entry_rejects_every_event_when_allowlist_is_explicitly_empty(): void {
        $this->create_competition( [], [ 'entry_events' => [] ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $this->create_league_entry_data() ) );

        $this->assert_league_entry_error( $result, 'event', 'events_not_available_for_season' );
    }

    public function test_request_league_entry_does_not_flag_allowlist_error_for_allowed_events(): void {
        $this->create_competition( [], [ 'entry_events' => [ 10 ] ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $this->create_league_entry_data() ) );

        $this->assertTrue( $result );
    }

    public function test_request_league_entry_does_not_flag_allowlist_error_for_unconfigured_events(): void {
        $this->create_competition( [], [ 'entry_events' => null ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $this->create_league_entry_data() ) );

        $this->assertTrue( $result );
    }

    public function test_request_league_entry_does_not_flag_allowlist_error_for_default_season(): void {
        $this->create_competition( [], [] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $this->create_league_entry_data() ) );

        $this->assertTrue( $result );
    }

    public function test_request_league_entry_rejects_malformed_event_id_from_request_dto(): void {
        $this->create_competition( [], [ 'entry_events' => null ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );

        $request = Competition_Entry_Request_Factory::league( $this->create_league_entry_data( [ 'event' => [ '10abc' ] ] ) );
        $result  = $this->call_service( $this->service, 'request_league_entry', $request );

        $this->assert_league_entry_error( $result, 'event', 'events_not_available_for_season' );
    }

    public function test_request_cup_entry_rejects_event_outside_season_allowlist(): void {
        $competition = $this->create_competition( [], [ 'entry_events' => [ 99 ] ] );
        $competition->set_is_open( true );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );

        $request = Competition_Entry_Request_Factory::cup(
            [
                'competitionId' => '1',
                'season'        => '2026',
                'clubId'        => '1',
                'acceptance'    => '1',
                'event'         => [ '10' ],
            ]
        );
        $result = $this->call_service( $this->service, 'request_cup_entry', $request );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'event', array_keys( $result->errors ) );
        $this->assertContains( 'events_not_available_for_season', $result->messages );
    }

    public function test_request_cup_entry_rejects_malformed_event_id_from_request_dto(): void {
        $this->create_competition( [], [ 'entry_events' => null ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );

        $request = Competition_Entry_Request_Factory::cup(
            [
                'competitionId' => '1',
                'season'        => '2026',
                'clubId'        => '1',
                'acceptance'    => '1',
                'event'         => [ '10abc' ],
            ]
        );
        $result = $this->call_service( $this->service, 'request_cup_entry', $request );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'event', array_keys( $result->errors ) );
        $this->assertContains( 'events_not_available_for_season', $result->messages );
    }

    public function test_request_league_entry_flags_withdrawn_team_hierarchy_violation(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );
        $active_team = $this->createStub( League_Team::class );
        $active_team->method( 'get_team_id' )->willReturn( 101 );
        $active_team->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $this->league_team_repository->method( 'find_teams_to_withdraw_from_league' )->willReturn( [ $active_team ] );
        $this->league_team_repository->expects( $this->never() )->method( 'save' );
        $this->competition_service->expects( $this->never() )->method( 'set_court_availability' );

        $post_data = $this->create_league_entry_data(
            [
                'teamEvent'      => [ 10 => [ 102 ] ], // Withdrawing Team 1, keeping Team 2
                'teamEventTitle' => [ 10 => [ 102 => 'Club Team 2' ] ],
                'captain'        => [ 10 => [ 102 => 'John Doe' ] ],
                'captainId'      => [ 10 => [ 102 => '1' ] ],
                'contactno'      => [ 10 => [ 102 => '0123456789' ] ],
                'contactemail'   => [ 10 => [ 102 => 'john@test.local' ] ],
                'matchday'       => [ 10 => [ 102 => '1' ] ],
                'matchtime'      => [ 10 => [ 102 => '19:00:00' ] ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assert_league_entry_error(
            $result,
            'teamEvent-10-102',
            'higher_team_withdrawn'
        );
    }

    public function test_request_league_entry_rejects_foreign_club_team_without_mutation(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Other Club Team 1', 42 ) );
        $this->league_team_repository->expects( $this->never() )->method( 'save' );
        $this->league_team_repository->expects( $this->never() )->method( 'find_teams_to_withdraw_from_league' );
        $this->competition_service->expects( $this->never() )->method( 'set_court_availability' );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $this->create_single_team_league_entry_data() ) );

        $this->assert_league_entry_error( $result, 'teamEvent-10-101', 'Team does not belong to this club and event' );
    }

    public function test_request_league_entry_allows_pending_or_new_team_withdrawal(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );
        $this->setup_match_secretary_and_notifications();

        $pending_team = $this->createMock( League_Team::class );
        $pending_team->method( 'get_team_id' )->willReturn( 102 );
        $pending_team->method( 'get_profile_enum' )->willReturn( Team_Profile::PENDING );
        $pending_team->expects( $this->once() )->method( 'set_entered_state' )->with( Team_Profile::WITHDRAWN );
        $pending_team->expects( $this->once() )->method( 'set_status' )->with( 'W' );

        $this->league_team_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_teams_to_withdraw_from_league' )
            ->with( 1, '2026', 10, [ 102 ] )->willReturn( [ $pending_team ] );

        $active_row = $this->createMock( League_Team::class );
        $active_row->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $this->league_team_repository->method( 'find_by_event_id' )
            ->willReturn( [ $active_row ] );
        $this->league_team_repository->expects( $this->atLeastOnce() )->method( 'save' );

        $post = $this->create_single_team_league_entry_data(
            101,
            'Club Team 1',
            [
                'event_teams'  => [ 10 => '101,102' ],
                'missed_teams' => [ 10 => [ '102' ] ],
            ]
        );
        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post ) );

        $this->assertTrue( $result );
    }

    public function test_request_league_entry_silently_ignores_non_enrolled_missed_teams(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );
        $this->setup_match_secretary_and_notifications();

        // 102 has no row for this event in find_teams_to_withdraw_from_league
        $this->league_team_repository->expects( $this->once() )
            ->method( 'find_teams_to_withdraw_from_league' )
            ->with( 1, '2026', 10, [ 102 ] )->willReturn( [] );

        $active_row = $this->createMock( League_Team::class );
        $active_row->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $this->league_team_repository->method( 'find_by_event_id' )
            ->willReturn( [ $active_row ] );
        $this->league_team_repository->expects( $this->atLeastOnce() )->method( 'save' );

        $post = $this->create_single_team_league_entry_data(
            101,
            'Club Team 1',
            [
                'event_teams'  => [ 10 => '101,102' ],
                'missed_teams' => [ 10 => [ '102' ] ],
            ]
        );
        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post ) );

        $this->assertTrue( $result );
    }

    public function test_request_league_entry_with_ld_event_accepts_xd_club_teams(): void {
        $this->create_competition();
        $event = $this->create_event( 10 );
        $event->set_type( 'LD' );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1', 1, 'XD' ) );
        $this->setup_match_secretary_and_notifications();

        $active_row = $this->createMock( League_Team::class );
        $active_row->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $this->league_team_repository->method( 'find_by_event_id' )
            ->willReturn( [ $active_row ] );
        $this->league_team_repository->expects( $this->atLeastOnce() )->method( 'save' );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $this->create_single_team_league_entry_data() ) );

        $this->assertTrue( $result );
    }

    public function test_request_cup_entry_with_ld_event_accepts_xd_club_teams(): void {
        $competition = $this->create_competition();
        $competition->set_is_open( true );
        $event = $this->create_event( 10 );
        $event->set_type( 'LD' );
        $event->set_primary_league( 100 );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_entry_events' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1', 1, 'XD' ) );
        $this->setup_match_secretary_and_notifications();

        $request = Competition_Entry_Request_Factory::cup(
            [
                'competitionId' => '1',
                'season'        => '2026',
                'clubId'        => '1',
                'acceptance'    => '1',
                'event'         => [ 10 ],
                'team'          => [ 10 => 101 ],
                'captain'       => [ 10 => 'Alice' ],
                'captainId'     => [ 10 => '1' ],
                'contactno'     => [ 10 => '0123456789' ],
                'contactemail'  => [ 10 => 'alice@test.local' ],
                'matchday'      => [ 10 => 1 ],
                'matchtime'     => [ 10 => '19:00:00' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_cup_entry', $request );

        $this->assertTrue( $result );
    }

    public function test_request_league_entry_with_ld_event_still_rejects_foreign_club(): void {
        $this->create_competition();
        $event = $this->create_event( 10 );
        $event->set_type( 'LD' );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Other Club Team 1', 42, 'XD' ) );
        $this->league_team_repository->expects( $this->never() )->method( 'save' );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $this->create_single_team_league_entry_data() ) );

        $this->assert_league_entry_error( $result, 'teamEvent-10-101', 'Team does not belong to this club and event' );
    }

    public function test_request_league_entry_rejects_malformed_captain_id(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ) );

        $post_data = $this->create_single_team_league_entry_data(
            101,
            'Club Team 1',
            [
                'captainId' => [ 10 => [ 101 => 'not-a-number' ] ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assert_league_entry_error(
            $result,
            'captainId-10-101',
            'captain_id_must_be_numeric'
        );
    }

    public function test_request_cup_entry_rejects_malformed_captain_id(): void {
        $competition = $this->create_competition();
        $event = $this->create_event( 10 );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_entry_events' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ) );

        $request = Competition_Entry_Request_Factory::cup(
            [
                'competitionId' => '1',
                'season'        => '2026',
                'clubId'        => '1',
                'acceptance'    => '1',
                'event'         => [ 10 ],
                'team'          => [ 10 => 101 ],
                'captain'       => [ 10 => 'Alice' ],
                'captainId'     => [ 10 => 'malformed-cap-id' ],
                'contactno'     => [ 10 => '0123456789' ],
                'contactemail'  => [ 10 => 'alice@test.local' ],
                'matchday'      => [ 10 => 1 ],
                'matchtime'     => [ 10 => '19:00:00' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_cup_entry', $request );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'captainId-10', array_keys( $result->errors ) );
        $this->assertContains( 'captain_id_must_be_numeric', $result->messages );
    }

    public function test_request_league_entry_flags_weekend_match_ranking_violation(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        // Team 1 is playing on weekend (day 5 / Sat), but Team 2 is on weekday (day 1 / Mon)
        $post_data = $this->create_league_entry_data(
            [
                'matchday'  => [ 10 => [ 101 => '5', 102 => '1' ] ],
                'matchtime' => [ 10 => [ 101 => '14:00:00', 102 => '19:00:00' ] ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assert_league_entry_error(
            $result,
            'matchday-10-101',
            'only_the_highest_numbered_team_s_can_play_at_the_weekend'
        );
    }

    public function test_request_league_entry_flags_match_time_overlap(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        // Two teams on the same day with overlapping times (19:00 vs 19:30)
        $post_data = $this->create_league_entry_data(
            [
                'matchday'  => [ 10 => [ 101 => '1', 102 => '1' ] ],
                'matchtime' => [ 10 => [ 101 => '19:00:00', 102 => '19:30:00' ] ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assert_league_entry_error( $result, 'matchtime-10-102', 'match_overlap' );
    }

    public function test_request_league_entry_flags_free_slots_when_weekend_used_with_empty_weekdays(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ) );

        // 1 team playing on weekend (day 5), but weekdays (days 1, 2) have 0 teams (underfilled capacity)
        $post_data = $this->create_single_team_league_entry_data(
            101,
            'Club Team 1',
            [
                'matchday'  => [ 10 => [ 101 => '5' ] ],
                'matchtime' => [ 10 => [ 101 => '14:00:00' ] ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assert_league_entry_error(
            $result,
            'event',
            'weekend_games_not_allowed_when_free_weekday_slots'
        );
    }

    public function test_weekend_free_weekday_check_uses_competition_days_when_event_days_are_empty(): void {
        $competition = $this->create_competition();
        $competition->set_match_days_allowed( [ 0 => true ] );
        $event = $this->create_event( 10 );
        $event->apply_settings( [ 'match_days_allowed' => [] ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ) );

        $post_data = $this->create_single_team_league_entry_data(
            101,
            'Club Team 1',
            [
                'matchday'  => [ 10 => [ 101 => '5' ] ],
                'matchtime' => [ 10 => [ 101 => '14:00:00' ] ],
            ]
        );

        $league_team = $this->createMock( League_Team::class );
        $league_team->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $this->league_team_repository->method( 'find_by_event_id' )->willReturn( [ $league_team ] );
        $this->league_team_repository->expects( $this->once() )->method( 'save' );
        $this->competition_service->expects( $this->once() )->method( 'set_court_availability' );
        $this->setup_match_secretary_and_notifications();

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertTrue( $result );
    }

    public function test_weekend_free_weekday_check_defaults_to_monday_through_friday_when_days_are_unconfigured(): void {
        $competition = $this->create_competition();
        $competition->set_match_days_allowed( [] );
        $event = $this->create_event( 10 );
        $event->apply_settings( [ 'match_days_allowed' => [] ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ) );

        $post_data = $this->create_single_team_league_entry_data(
            101,
            'Club Team 1',
            [
                'matchday'  => [ 10 => [ 101 => '5' ] ],
                'matchtime' => [ 10 => [ 101 => '14:00:00' ] ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertSame( [ 'event' ], array_keys( $result->errors ) );
        $this->assertSame( [ 'weekend_games_not_allowed_when_free_weekday_slots' ], $result->messages );
    }

    public function test_forged_post_title_cannot_bypass_team_number_rules(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        $post_data = $this->create_league_entry_data(
            [
                'teamEventTitle' => [ 10 => [ 101 => 'Club Team 99', 102 => 'Club Team 2' ] ], // Forged title attempting bypass
                'matchday'       => [ 10 => [ 101 => '5', 102 => '1' ] ],
                'matchtime'      => [ 10 => [ 101 => '14:00:00', 102 => '19:00:00' ] ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        // Must still detect that persisted team 101 is Team 1 and fail the weekend check
        $this->assert_league_entry_error( $result, 'matchday-10-101' );
    }

    public function test_valid_league_entry_request_passes_validation(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        $post_data = $this->create_league_entry_data();

        $league_team = $this->createMock( League_Team::class );
        $league_team->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $this->league_team_repository->method( 'find_by_event_id' )
            ->willReturnCallback(
                function ( $event_id, $season, $team_id ) use ( $league_team ) {
                    $this->assertSame( 10, $event_id );
                    $this->assertSame( 2026, $season );
                    $this->assertContains( (int) $team_id, [ 101, 102 ] );
                    return [ $league_team ];
                }
            );
        $this->league_team_repository->expects( $this->exactly( 2 ) )->method( 'save' );
        $this->competition_service->expects( $this->once() )->method( 'set_court_availability' )->with( 1, 1, 4 );
        $this->setup_match_secretary_and_notifications();

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertTrue( $result );
    }

    public function test_unresolved_team_id_is_rejected(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->team_repository->method( 'find_by_id' )->willReturn( null );

        $post_data = $this->create_single_team_league_entry_data( 999, 'Forged Team 1' );
        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assert_league_entry_error( $result, 'teamEvent-10-999', 'team_not_found' );
    }

    public function test_unknown_club_is_rejected(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->club_to_return = null;
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ) );

        $post_data = $this->create_single_team_league_entry_data( 101, 'Club Team 1', [ 'clubId' => '999' ] );
        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assert_league_entry_error( $result, 'club', 'Club not found' );
        $this->assertSame( [ 'club' ], array_keys( $result->errors ) );
        $this->assertSame( [ 'Club not found' ], $result->messages );
    }

    public function test_weekend_teams_across_multiple_events_of_same_type_enforces_ranking(): void {
        $this->create_competition();
        $event1 = $this->create_event( 10, 'MD' );
        $event2 = $this->create_event( 20, 'MD' );
        $this->events_to_return = [ $event1, $event2 ];

        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback(
            function ( $id ) use ( $event1, $event2 ) {
                return match ( (int) $id ) {
                      10 => $event1,
                      20 => $event2,
                      default => null,
                };
            }
        );

        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        // Event 10 has Team 2 on weekday (Mon / day 1), Event 20 has Team 1 on weekend (Sat / day 5)
        $post_data = [
            'competitionId'        => '1',
            'season'               => '2026',
            'clubId'               => '1',
            'acceptance'           => '1',
            'numCourtsAvailable'   => '4',
            'competition_events'   => '10,20',
            'event'                => [ 10, 20 ],
            'event_teams'          => [ 10 => '102', 20 => '101' ],
            'teamEvent'            => [ 10 => [ 102 ], 20 => [ 101 ] ],
            'teamEventTitle'       => [ 10 => [ 102 => 'Club Team 2' ], 20 => [ 101 => 'Club Team 1' ] ],
            'captain'              => [ 10 => [ 102 => 'Jane' ], 20 => [ 101 => 'John' ] ],
            'captainId'            => [ 10 => [ 102 => '2' ], 20 => [ 101 => '1' ] ],
            'contactno'            => [ 10 => [ 102 => '0987654321' ], 20 => [ 101 => '0123456789' ] ],
            'contactemail'         => [ 10 => [ 102 => 'jane@test.local' ], 20 => [ 101 => 'john@test.local' ] ],
            'matchday'             => [ 10 => [ 102 => '1' ], 20 => [ 101 => '5' ] ],
            'matchtime'            => [ 10 => [ 102 => '19:00:00' ], 20 => [ 101 => '14:00:00' ] ],
        ];

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertSame( [ 'matchday-20-101' ], array_keys( $result->errors ) );
        $this->assertSame( [ 'only_the_highest_numbered_team_s_can_play_at_the_weekend' ], $result->messages );
    }

    public function test_weekend_free_weekday_slots_are_counted_across_same_type_events(): void {
        $this->create_competition();
        $event1 = $this->create_event( 10, 'MD' );
        $event1->apply_settings( [ 'match_days_allowed' => [ '0' => '1', '1' => '1', '2' => '1', '5' => '1' ] ] );
        $event2 = $this->create_event( 20, 'MD' );
        $event2->apply_settings( [ 'match_days_allowed' => [ '0' => '1', '1' => '1', '2' => '1', '5' => '1' ] ] );
        $this->events_to_return = [ $event1, $event2 ];
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback(
            fn( $id ) => match ( (int) $id ) {
                10 => $event1,
                20 => $event2,
                default => null,
            }
        );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        $post_data = [
            'competitionId'        => '1',
            'season'               => '2026',
            'clubId'               => '1',
            'acceptance'           => '1',
            'numCourtsAvailable'   => '4',
            'competition_events'   => '10,20',
            'event'                => [ 10, 20 ],
            'event_teams'          => [ 10 => '102', 20 => '101' ],
            'teamEvent'            => [ 10 => [ 102 ], 20 => [ 101 ] ],
            'teamEventTitle'       => [ 10 => [ 102 => 'Club Team 2' ], 20 => [ 101 => 'Club Team 1' ] ],
            'captain'              => [ 10 => [ 102 => 'Jane' ], 20 => [ 101 => 'John' ] ],
            'captainId'            => [ 10 => [ 102 => '2' ], 20 => [ 101 => '1' ] ],
            'contactno'            => [ 10 => [ 102 => '0987654321' ], 20 => [ 101 => '0123456789' ] ],
            'contactemail'         => [ 10 => [ 102 => 'jane@test.local' ], 20 => [ 101 => 'john@test.local' ] ],
            'matchday'             => [ 10 => [ 102 => '5' ], 20 => [ 101 => '0' ] ],
            'matchtime'            => [ 10 => [ 102 => '14:00:00' ], 20 => [ 101 => '19:00:00' ] ],
        ];

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertSame( [ 'event' ], array_keys( $result->errors ) );
        $this->assertSame( [ 'weekend_games_not_allowed_when_free_weekday_slots' ], $result->messages );
    }

    public function test_weekend_free_weekday_check_accepts_same_type_events_when_only_one_weekday_is_allowed(): void {
        $this->create_competition();
        $event1 = $this->create_event( 10, 'MD' );
        $event1->apply_settings( [ 'match_days_allowed' => [ '0' => '1', '5' => '1' ] ] );
        $event2 = $this->create_event( 20, 'MD' );
        $event2->apply_settings( [ 'match_days_allowed' => [ '0' => '1', '5' => '1' ] ] );
        $this->events_to_return = [ $event1, $event2 ];
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback(
            fn( $id ) => match ( (int) $id ) {
                10 => $event1,
                20 => $event2,
                default => null,
            }
        );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        $post_data = [
            'competitionId'        => '1',
            'season'               => '2026',
            'clubId'               => '1',
            'acceptance'           => '1',
            'numCourtsAvailable'   => '4',
            'competition_events'   => '10,20',
            'event'                => [ 10, 20 ],
            'event_teams'          => [ 10 => '102', 20 => '101' ],
            'teamEvent'            => [ 10 => [ 102 ], 20 => [ 101 ] ],
            'teamEventTitle'       => [ 10 => [ 102 => 'Club Team 2' ], 20 => [ 101 => 'Club Team 1' ] ],
            'captain'              => [ 10 => [ 102 => 'Jane' ], 20 => [ 101 => 'John' ] ],
            'captainId'            => [ 10 => [ 102 => '2' ], 20 => [ 101 => '1' ] ],
            'contactno'            => [ 10 => [ 102 => '0987654321' ], 20 => [ 101 => '0123456789' ] ],
            'contactemail'         => [ 10 => [ 102 => 'jane@test.local' ], 20 => [ 101 => 'john@test.local' ] ],
            'matchday'             => [ 10 => [ 102 => '5' ], 20 => [ 101 => '0' ] ],
            'matchtime'            => [ 10 => [ 102 => '14:00:00' ], 20 => [ 101 => '19:00:00' ] ],
        ];

        $league_team_1 = $this->createMock( League_Team::class );
        $league_team_1->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $league_team_1->method( 'get_league_id' )->willReturn( 1001 );
        $league_team_2 = $this->createMock( League_Team::class );
        $league_team_2->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $league_team_2->method( 'get_league_id' )->willReturn( 2001 );
        $this->league_team_repository->method( 'find_by_event_id' )->willReturnCallback(
            fn( $event_id, $season, $team_id ) => 101 === (int) $team_id ? [ $league_team_1 ] : [ $league_team_2 ]
        );
        $this->league_team_repository->expects( $this->exactly( 2 ) )->method( 'save' );
        $this->competition_service->expects( $this->once() )->method( 'set_court_availability' )->with( 1, 1, 4 );
        $this->setup_match_secretary_and_notifications();

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertTrue( $result );
    }

    public function test_highest_numbered_team_is_allowed_to_play_at_the_weekend(): void {
        $this->create_competition();
        $event = $this->create_event( 10 );
        $event->apply_settings( [ 'match_days_allowed' => [ '1' => '1', '5' => '1' ] ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $this->setup_mock_teams(
            $this->create_mock_team( 101, 'Club Team 1' ),
            $this->create_mock_team( 102, 'Club Team 2' ),
            $this->create_mock_team( 103, 'Club Team 3' )
        );

        $post_data = $this->create_league_entry_data(
            [
                'numCourtsAvailable' => '8',
                'event_teams'        => [ 10 => '101,102,103' ],
                'teamEvent'          => [ 10 => [ 101, 102, 103 ] ],
                'teamEventTitle'     => [ 10 => [ 101 => 'Club Team 1', 102 => 'Club Team 2', 103 => 'Club Team 3' ] ],
                'captain'            => [ 10 => [ 101 => 'John', 102 => 'Jane', 103 => 'Alex' ] ],
                'captainId'          => [ 10 => [ 101 => '1', 102 => '2', 103 => '3' ] ],
                'contactno'          => [ 10 => [ 101 => '0123456789', 102 => '0987654321', 103 => '0111222333' ] ],
                'contactemail'       => [ 10 => [ 101 => 'john@test.local', 102 => 'jane@test.local', 103 => 'alex@test.local' ] ],
                'matchday'           => [ 10 => [ 101 => '1', 102 => '1', 103 => '5' ] ],
                'matchtime'          => [ 10 => [ 101 => '19:00:00', 102 => '19:00:00', 103 => '14:00:00' ] ],
            ]
        );

        $league_team = $this->createMock( League_Team::class );
        $league_team->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $this->league_team_repository->method( 'find_by_event_id' )
            ->willReturnCallback(
                function ( $event_id, $season, $team_id ) use ( $league_team ) {
                    $this->assertSame( 10, $event_id );
                    $this->assertSame( 2026, $season );
                    $this->assertContains( (int) $team_id, [ 101, 102, 103 ] );
                    return [ $league_team ];
                }
            );
        $this->league_team_repository->expects( $this->exactly( 3 ) )->method( 'save' );
        $this->competition_service->expects( $this->once() )->method( 'set_court_availability' )->with( 1, 1, 8 );
        $this->setup_match_secretary_and_notifications();

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertTrue( $result );
    }

    public function test_team_registered_in_conflicting_divisions_is_rejected(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ) );

        $post_data = $this->create_single_team_league_entry_data();

        $league_team_div1 = $this->createMock( League_Team::class );
        $league_team_div1->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $league_team_div1->method( 'get_league_id' )->willReturn( 1001 );

        $league_team_div2 = $this->createMock( League_Team::class );
        $league_team_div2->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $league_team_div2->method( 'get_league_id' )->willReturn( 1002 );

        $this->league_team_repository->expects( $this->once() )
            ->method( 'find_by_event_id' )
            ->with( 10, 2026, 101 )
            ->willReturn( [ $league_team_div1, $league_team_div2 ] );

        $this->league_team_repository->expects( $this->never() )->method( 'save' );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assert_league_entry_error(
            $result,
            'teamEvent-10-101',
            'team_is_already_registered_in_conflicting_divisions'
        );
    }

    public function test_legitimate_single_returning_team_is_accepted_without_conflict(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ) );

        $post_data = $this->create_single_team_league_entry_data();

        $league_team_div1 = $this->createMock( League_Team::class );
        $league_team_div1->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $league_team_div1->method( 'get_league_id' )->willReturn( 1001 );

        $this->league_team_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_by_event_id' )
            ->with( 10, 2026, 101 )
            ->willReturn( [ $league_team_div1 ] );

        $this->league_team_repository->expects( $this->once() )->method( 'save' )->with( $league_team_div1 );
        $this->competition_service->expects( $this->once() )->method( 'set_court_availability' )->with( 1, 1, 4 );
        $this->setup_match_secretary_and_notifications();

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertTrue( $result );
    }

    public function test_court_capacity_across_multiple_events_on_same_matchday_and_time_exceeding_capacity_is_rejected(): void {
        $this->create_competition();
        $event1 = $this->create_event( 10, 'MD', 2 ); // 2 rubbers
        $event1->apply_settings( [ 'match_days_allowed' => [ '0' => '1', '1' => '1' ] ] );
        $event2 = $this->create_event( 20, 'WD', 2 ); // 2 rubbers
        $event2->apply_settings( [ 'match_days_allowed' => [ '0' => '1', '1' => '1' ] ] );

        $this->events_to_return = [ $event1, $event2 ];
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback(
            fn( $id ) => match ( (int) $id ) {
                10 => $event1,
                20 => $event2,
                default => null,
            }
        );

        $this->setup_mock_teams(
            $this->create_mock_team( 101, 'Club Team 1' ),
            $this->create_mock_team( 201, 'Club Team 2' )
        );

        $post_data = [
            'competitionId'      => '1',
            'season'             => '2026',
            'clubId'             => '1',
            'acceptance'         => '1',
            'numCourtsAvailable' => '1', // Only 1 court available
            'competition_events' => '10,20',
            'event'              => [ 10, 20 ],
            'event_teams'        => [ 10 => '101', 20 => '201' ],
            'teamEvent'          => [ 10 => [ 101 ], 20 => [ 201 ] ],
            'teamEventTitle'     => [ 10 => [ 101 => 'Club Team 1' ], 20 => [ 201 => 'Club Team 2' ] ],
            'captain'            => [ 10 => [ 101 => 'John' ], 20 => [ 201 => 'Jane' ] ],
            'captainId'          => [ 10 => [ 101 => '1' ], 20 => [ 201 => '2' ] ],
            'contactno'          => [ 10 => [ 101 => '0123456789' ], 20 => [ 201 => '0987654321' ] ],
            'contactemail'       => [ 10 => [ 101 => 'john@test.local' ], 20 => [ 201 => 'jane@test.local' ] ],
            'matchday'           => [ 10 => [ 101 => '0' ], 20 => [ 201 => '0' ] ], // Monday
            'matchtime'          => [ 10 => [ 101 => '19:00:00' ], 20 => [ 201 => '19:00:00' ] ],
        ];

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assert_league_entry_error(
            $result,
            'numCourtsAvailable',
            'not_enough_courts'
        );
    }

    public function test_court_capacity_across_multiple_events_on_same_matchday_and_time_within_capacity_is_accepted(): void {
        $this->create_competition();
        $event1 = $this->create_event( 10, 'MD', 2 );
        $event1->apply_settings( [ 'match_days_allowed' => [ '0' => '1', '1' => '1' ] ] );
        $event2 = $this->create_event( 20, 'WD', 2 );
        $event2->apply_settings( [ 'match_days_allowed' => [ '0' => '1', '1' => '1' ] ] );

        $this->events_to_return = [ $event1, $event2 ];
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback(
            fn( $id ) => match ( (int) $id ) {
                10 => $event1,
                20 => $event2,
                default => null,
            }
        );

        $this->setup_mock_teams(
            $this->create_mock_team( 101, 'Club Team 1' ),
            $this->create_mock_team( 201, 'Club Team 2', type: 'WD' )
        );

        $post_data = [
            'competitionId'      => '1',
            'season'             => '2026',
            'clubId'             => '1',
            'acceptance'         => '1',
            'numCourtsAvailable' => '2', // Exactly 2 courts available
            'competition_events' => '10,20',
            'event'              => [ 10, 20 ],
            'event_teams'        => [ 10 => '101', 20 => '201' ],
            'teamEvent'          => [ 10 => [ 101 ], 20 => [ 201 ] ],
            'teamEventTitle'     => [ 10 => [ 101 => 'Club Team 1' ], 20 => [ 201 => 'Club Team 2' ] ],
            'captain'            => [ 10 => [ 101 => 'John' ], 20 => [ 201 => 'Jane' ] ],
            'captainId'          => [ 10 => [ 101 => '1' ], 20 => [ 201 => '2' ] ],
            'contactno'          => [ 10 => [ 101 => '0123456789' ], 20 => [ 201 => '0987654321' ] ],
            'contactemail'       => [ 10 => [ 101 => 'john@test.local' ], 20 => [ 201 => 'jane@test.local' ] ],
            'matchday'           => [ 10 => [ 101 => '0' ], 20 => [ 201 => '0' ] ],
            'matchtime'          => [ 10 => [ 101 => '19:00:00' ], 20 => [ 201 => '19:00:00' ] ],
        ];

        $league_team_1 = $this->createMock( League_Team::class );
        $league_team_1->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $league_team_1->method( 'get_league_id' )->willReturn( 1001 );

        $league_team_2 = $this->createMock( League_Team::class );
        $league_team_2->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $league_team_2->method( 'get_league_id' )->willReturn( 2001 );

        $this->league_team_repository->method( 'find_by_event_id' )
            ->willReturnCallback(
                fn( $event_id, $season, $team_id ) => match ( (int) $team_id ) {
                    101 => [ $league_team_1 ],
                    201 => [ $league_team_2 ],
                    default => [],
                }
            );

        $this->league_team_repository->expects( $this->exactly( 2 ) )->method( 'save' );
        $this->competition_service->expects( $this->once() )->method( 'set_court_availability' )->with( 1, 1, 2 );
        $this->setup_match_secretary_and_notifications();

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertTrue( $result );
    }

    public function test_friday_is_weekday_boundary_less_than_five(): void {
        $this->create_competition();
        $event = $this->create_event( 10 );
        $event->apply_settings( [ 'match_days_allowed' => [ '4' => '1', '5' => '1' ] ] ); // Friday and Saturday are allowed match days.
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $this->setup_mock_teams(
            $this->create_mock_team( 101, 'Club Team 1' ),
            $this->create_mock_team( 102, 'Club Team 2' )
        );

        // Team 1 on Friday (day 4), Team 2 on Saturday (day 5)
        // Team 1 is lower number, so playing on weekday (Friday < 5) while Team 2 (higher number) plays on weekend (Saturday 5).
        // This is valid!
        $post_data = $this->create_league_entry_data(
            [
                'matchday'  => [ 10 => [ 101 => '4', 102 => '5' ] ],
                'matchtime' => [ 10 => [ 101 => '19:00:00', 102 => '14:00:00' ] ],
            ]
        );

        $league_team = $this->createMock( League_Team::class );
        $league_team->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $this->league_team_repository->method( 'find_by_event_id' )->willReturn( [ $league_team ] );
        $this->league_team_repository->expects( $this->exactly( 2 ) )->method( 'save' );
        $this->competition_service->expects( $this->once() )->method( 'set_court_availability' );
        $this->setup_match_secretary_and_notifications();

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertTrue( $result );
    }

    public function test_withdrawn_and_active_registration_in_different_divisions_is_not_flagged_as_conflict(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ) );

        $post_data = $this->create_single_team_league_entry_data();

        $league_team_active = $this->createMock( League_Team::class );
        $league_team_active->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $league_team_active->method( 'get_league_id' )->willReturn( 1001 );

        $league_team_withdrawn = $this->createMock( League_Team::class );
        $league_team_withdrawn->method( 'get_profile_enum' )->willReturn( Team_Profile::WITHDRAWN );
        $league_team_withdrawn->method( 'get_league_id' )->willReturn( 1002 );
        $league_team_withdrawn->expects( $this->never() )->method( 'set_entered_state' );

        $this->league_team_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_by_event_id' )
            ->with( 10, 2026, 101 )
            ->willReturn( [ $league_team_active, $league_team_withdrawn ] );

        $this->league_team_repository->expects( $this->once() )->method( 'save' )->with( $league_team_active );
        $this->competition_service->expects( $this->once() )->method( 'set_court_availability' )->with( 1, 1, 4 );
        $this->setup_match_secretary_and_notifications();

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertTrue( $result );
    }

    public function test_multiple_active_rows_in_same_division_are_not_flagged_as_conflicting_divisions(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ) );

        $post_data = $this->create_single_team_league_entry_data();

        $league_team_row1 = $this->createMock( League_Team::class );
        $league_team_row1->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $league_team_row1->method( 'get_league_id' )->willReturn( 1001 );

        $league_team_row2 = $this->createMock( League_Team::class );
        $league_team_row2->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $league_team_row2->method( 'get_league_id' )->willReturn( 1001 );

        $this->league_team_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_by_event_id' )
            ->with( 10, 2026, 101 )
            ->willReturn( [ $league_team_row1, $league_team_row2 ] );

        $this->league_team_repository->expects( $this->exactly( 2 ) )->method( 'save' );
        $this->competition_service->expects( $this->once() )->method( 'set_court_availability' )->with( 1, 1, 4 );
        $this->setup_match_secretary_and_notifications();

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertTrue( $result );
    }

    public function test_single_pending_returning_team_is_promoted_to_active_and_persisted(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ) );

        $post_data = $this->create_single_team_league_entry_data();

        $pending_team_row = (object) [
            'id'        => 101,
            'league_id' => 1001,
            'profile'   => 0, // Team_Profile::PENDING
        ];
        $pending_league_team = League_Team::from_object( $pending_team_row );

        $this->assertSame( Team_Profile::PENDING, $pending_league_team->get_profile_enum() );

        $this->league_team_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_by_event_id' )
            ->with( 10, 2026, 101 )
            ->willReturn( [ $pending_league_team ] );

        $this->league_team_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $pending_league_team );

        $this->competition_service->expects( $this->once() )->method( 'set_court_availability' )->with( 1, 1, 4 );
        $this->setup_match_secretary_and_notifications();

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertTrue( $result );
        $this->assertSame( Team_Profile::ACTIVE, $pending_league_team->get_profile_enum() );
    }

    public function test_multiple_withdrawn_rows_in_different_divisions_reactivates_only_one_row(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ) );

        $post_data = $this->create_single_team_league_entry_data();

        $withdrawn_mock_1 = $this->createMock( League_Team::class );
        $withdrawn_mock_1->method( 'get_profile_enum' )->willReturn( Team_Profile::WITHDRAWN );
        $withdrawn_mock_1->method( 'get_league_id' )->willReturn( 1001 );
        $withdrawn_mock_1->expects( $this->once() )->method( 'set_entered_state' )->with( Team_Profile::ACTIVE );

        $withdrawn_mock_2 = $this->createMock( League_Team::class );
        $withdrawn_mock_2->method( 'get_profile_enum' )->willReturn( Team_Profile::WITHDRAWN );
        $withdrawn_mock_2->method( 'get_league_id' )->willReturn( 1002 );
        $withdrawn_mock_2->expects( $this->never() )->method( 'set_entered_state' );

        $this->league_team_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_by_event_id' )
            ->with( 10, 2026, 101 )
            ->willReturn( [ $withdrawn_mock_1, $withdrawn_mock_2 ] );

        $this->league_team_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $withdrawn_mock_1 );

        $this->competition_service->expects( $this->once() )->method( 'set_court_availability' )->with( 1, 1, 4 );
        $this->setup_match_secretary_and_notifications();

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertTrue( $result );
    }

    public function test_prior_season_conflicting_rows_do_not_affect_current_season_entry(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ) );

        $post_data = $this->create_single_team_league_entry_data();

        $prior_season_div1 = $this->createMock( League_Team::class );
        $prior_season_div1->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $prior_season_div1->method( 'get_league_id' )->willReturn( 1001 );

        $prior_season_div2 = $this->createMock( League_Team::class );
        $prior_season_div2->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $prior_season_div2->method( 'get_league_id' )->willReturn( 1002 );

        $current_season_team = $this->createMock( League_Team::class );
        $current_season_team->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $current_season_team->method( 'get_league_id' )->willReturn( 1001 );

        $this->league_team_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_by_event_id' )
            ->willReturnCallback(
                function ( $event_id, $season, $team_id ) use ( $prior_season_div1, $prior_season_div2, $current_season_team ) {
                    $this->assertSame( 10, $event_id );
                    $this->assertSame( 101, (int) $team_id );
                    if ( 2025 === $season ) {
                          return [ $prior_season_div1, $prior_season_div2 ];
                    }
                    if ( 2026 === $season ) {
                        return [ $current_season_team ];
                    }
                    return [];
                }
            );

        $this->league_team_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $current_season_team );

        $this->competition_service->expects( $this->once() )->method( 'set_court_availability' )->with( 1, 1, 4 );
        $this->setup_match_secretary_and_notifications();

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertTrue( $result );
    }

    public function test_multi_error_on_same_field_does_not_shift_messages_in_league_entry(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams(
            $this->create_mock_team( 100, 'Club Team 0' ),
            $this->create_mock_team( 101, 'Club Team 1' ),
            $this->create_mock_team( 102, 'Club Team 2' )
        );

        // Post data: team 101 (Team 1, day 5 weekend) and team 102 (Team 2, day 1 weekday).
        // Missed team 100 (Team 0) was withdrawn while team 101 is active.
        // Also team 101 has active rows in 2 divisions (duplicate).
        $post_data = $this->create_league_entry_data(
            [
                'missed_teams' => [ 10 => [ '100' ] ],
                'matchday'     => [ 10 => [ 101 => '5', 102 => '1' ] ],
            ]
        );

        $active_div1 = $this->createMock( League_Team::class );
        $active_div1->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $active_div1->method( 'get_league_id' )->willReturn( 1001 );

        $active_div2 = $this->createMock( League_Team::class );
        $active_div2->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $active_div2->method( 'get_league_id' )->willReturn( 1002 );

        $this->league_team_repository->method( 'find_by_event_id' )
            ->willReturnCallback(
                function ( $event_id, $season, $team_id ) use ( $active_div1, $active_div2 ) {
                    if ( 101 === (int) $team_id ) {
                          return [ $active_div1, $active_div2 ];
                    }
                    return [ $active_div1 ];
                }
            );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $codes = array_keys( $result->errors );
        $messages = $result->messages;

        // Ensure 1-to-1 matching between unique codes and messages (no message shift)
        $this->assertSame( count( $codes ), count( $messages ) );
        $this->assertContains( 'teamEvent-10-101', $codes );
        $this->assertContains( 'matchday-10-101', $codes );
        $this->assertSame( 'team_is_already_registered_in_conflicting_divisions', $result->errors['teamEvent-10-101'] );
        $this->assertSame( 'only_the_highest_numbered_team_s_can_play_at_the_weekend', $result->errors['matchday-10-101'] );
        $this->assertSame( [ 'status' => 400 ], [ 'status' => $result->getCode() ] );
    }

    public function test_request_league_entry_authorized_valid_team_withdrawal_flow(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $team101 = $this->create_mock_team( 101, 'Club Team 1' );
        $team102 = $this->create_mock_team( 102, 'Club Team 2' );
        $this->setup_mock_teams( $team101, $team102 );
        $this->setup_match_secretary_and_notifications();

        // Team 102 is being withdrawn, team 101 is entered (hierarchy respected)
        $post_data = $this->create_single_team_league_entry_data(
            101,
            'Club Team 1',
            [
                'event_teams'  => [ 10 => '101,102' ],
                'missed_teams' => [ 10 => [ '102' ] ],
            ]
        );

        $withdrawn_row = $this->createMock( League_Team::class );
        $withdrawn_row->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $withdrawn_row->method( 'get_team_id' )->willReturn( 102 );
        $withdrawn_row->expects( $this->once() )->method( 'set_entered_state' )->with( Team_Profile::WITHDRAWN );
        $withdrawn_row->expects( $this->once() )->method( 'set_status' )->with( 'W' );

        $this->league_team_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_teams_to_withdraw_from_league' )
            ->with( 1, '2026', 10, [ 102 ] )
            ->willReturn( [ $withdrawn_row ] );

        $active_row = $this->createMock( League_Team::class );
        $active_row->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $this->league_team_repository->method( 'find_by_event_id' )
            ->willReturn( [ $active_row ] );

        $this->league_team_repository->expects( $this->atLeastOnce() )
            ->method( 'save' );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );
        $this->assertTrue( $result );
    }

    public function test_request_league_entry_whole_event_withdrawal_flow(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $team101 = $this->create_mock_team( 101, 'Club Team 1' );
        $this->setup_mock_teams( $team101 );
        $this->setup_match_secretary_and_notifications();

        // Event 10 has entered team 101; Event 20 is completely withdrawn (missed_event_ids)
        $post_data = $this->create_single_team_league_entry_data(
            101,
            'Club Team 1',
            [
                'competition_events' => '10,20',
                'event'              => [ 10 ],
                'missed_events'      => [ '20' ],
            ]
        );

        $event20_team = $this->createMock( League_Team::class );
        $event20_team->expects( $this->once() )->method( 'set_entered_state' )->with( Team_Profile::WITHDRAWN );
        $event20_team->expects( $this->once() )->method( 'set_status' )->with( 'W' );

        $this->league_team_repository->expects( $this->once() )
            ->method( 'find_teams_to_withdraw_from_league' )
            ->with( 1, '2026', 20, [] )
            ->willReturn( [ $event20_team ] );

        $active_row = $this->createMock( League_Team::class );
        $active_row->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $this->league_team_repository->method( 'find_by_event_id' )
            ->willReturn( [ $active_row ] );

        $this->league_team_repository->expects( $this->atLeastOnce() )
            ->method( 'save' );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );
        $this->assertTrue( $result );
    }

    public function test_request_league_entry_does_not_mutate_or_withdraw_on_validation_failure(): void {
        $this->create_competition();
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $team101 = $this->create_mock_team( 101, 'Club Team 1' );
        $team102 = $this->create_mock_team( 102, 'Club Team 2' );
        $this->setup_mock_teams( $team101, $team102 );

        // Hierarchy violation: withdrawing Team 1 (101) while Team 2 (102) remains entered
        $post_data = $this->create_single_team_league_entry_data(
            102,
            'Club Team 2',
            [
                'event_teams'  => [ 10 => '101,102' ],
                'missed_teams' => [ 10 => [ '101' ] ],
            ]
        );

        $active_row = $this->createMock( League_Team::class );
        $active_row->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $active_row->method( 'get_team_id' )->willReturn( 101 );

        // Only the validation check runs (during validation), not the mutation call
        $this->league_team_repository->method( 'find_teams_to_withdraw_from_league' )
            ->willReturn( [ $active_row ] );

        // Must never save or set court availability when validation fails
        $this->league_team_repository->expects( $this->never() )->method( 'save' );
        $this->competition_service->expects( $this->never() )->method( 'set_court_availability' );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $post_data ) );
        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'teamEvent-10-102', array_keys( $result->errors ) );
    }

    private function create_tournament( int $id = 1, string $season = '2026', string $end_date = '2026-08-30' ): Tournament {
        $this->create_competition();
        $raw = new stdClass();
        $raw->id = $id;
        $raw->name = 'Summer Tournament';
        $raw->season = $season;
        $raw->date_open = '2026-05-25';
        $raw->date_closing = '2026-07-01';
        $raw->date_start = '2026-07-31';
        $raw->date_end = $end_date;
        $raw->competition_id = 1;
        $raw->num_entries = 4;
        $raw->link = '/tournament/summer-2026';
        $raw->entry_link = '/tournament/summer-2026/entry';
        $tournament = Tournament::from_object( $raw );
        // The helper models an open tournament regardless of today's date versus the fixed end date.
        $tournament->set_is_complete( false );
        $tournament->set_is_started( false );
        $tournament->set_is_withdrawal( false );
        $tournament->set_is_closed( false );
        $tournament->set_is_open( true );
        $this->tournament_repository->method( 'find_by_id' )->willReturnCallback( fn( $tid ) => (int) $tid === $id ? $tournament : null );
        return $tournament;
    }

    private function create_tournament_player( int $id, string $gender, int $yob, string $email = 'player@test.local' ): Player {
        return Player::from_array(
            [
                'ID'            => $id,
                'gender'        => $gender,
                'year_of_birth' => (string) $yob,
                'display_name'  => 'Player ' . $id,
                'email'         => $email,
                'contactno'     => '0123456789',
                'opt_ins'       => [],
            ]
        );
    }

    private function create_tournament_event( int $id, string $type, ?int $age_limit = null, int $age_offset = 0 ): Event {
        $raw = new stdClass();
        $raw->id = $id;
        $raw->name = 'Tournament Event ' . $id;
        $raw->type = $type;
        $raw->num_rubbers = 1;
        $raw->seasons = '[{"name":"2026"}]';
        $raw->competition_id = 1;
        $raw->settings = array(
            'age_limit'          => $age_limit,
            'age_offset'         => $age_offset,
            'match_days_allowed' => [ '1' => '1', '2' => '1' ],
            'primary_league'     => 1000 + $id,
            'league_index'       => [ ( 1000 + $id ) => '1' ],
        );
        return Event::from_object( $raw );
    }

    public function test_tournament_entry_rejects_man_41_in_senior_45_event(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $player = $this->create_tournament_player( 10, 'M', 1985 ); // age 41 in 2026
        $this->player_service->method( 'get_player' )->willReturnCallback( fn( $pid ) => 10 === (int) $pid ? $player : null );

        $event = $this->create_tournament_event( 10, 'SS', 45, 0 ); // Senior Singles 45+
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'     => '10',
                'contactemail' => 'man@test.local',
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'event', array_keys( $result->errors ) );
        $this->assertContains( 'events_not_available', $result->messages );
    }

    public function test_tournament_entry_accepts_woman_41_in_senior_45_event_with_5y_offset(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $player = $this->create_tournament_player( 20, 'F', 1985 ); // age 41 in 2026
        $this->player_service->method( 'get_player' )->willReturnCallback( fn( $pid ) => 20 === (int) $pid ? $player : null );

        $event = $this->create_tournament_event( 10, 'SS', 45, 5 ); // Senior Singles 45+ with 5y offset (min age 40 <= 41)
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 1 );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'     => '20',
                'contactemail' => 'woman@test.local',
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
    }

    public function test_tournament_entry_accepts_senior_and_open_events_for_both_genders(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event_open = $this->create_tournament_event( 10, 'OS', null, 0 ); // Open Singles
        $event_senior = $this->create_tournament_event( 11, 'SS', 40, 0 ); // Senior Singles 40+

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event_open, $event_senior ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback( fn( $id ) => 10 === (int) $id ? $event_open : $event_senior );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 25.0 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 1 );

        // 1. Male age 42 (born 1984) enters Open and Senior
        $male_player = $this->create_tournament_player( 30, 'M', 1984, 'male@test.local' );
        $female_player = $this->create_tournament_player( 31, 'F', 1984, 'female@test.local' );
        $this->player_service->method( 'get_player' )->willReturnCallback(
            function ( $pid ) use ( $male_player, $female_player ) {
                return match ( (int) $pid ) {
                      30 => $male_player,
                      31 => $female_player,
                      default => null,
                };
            }
        );

        $dto_male = $this->create_tournament_entry_request(
            [
                'playerId'         => '30',
                'contactemail'     => 'male@test.local',
                'tournamentEvents' => '10,11',
                'event'            => [ '10', '11' ],
            ]
        );
        $res_male = $this->call_service( $this->service, 'request_tournament_entry', $dto_male );
        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $res_male );

        // 2. Female age 42 (born 1984) enters Open and Senior
        $dto_female = $this->create_tournament_entry_request(
            [
                'playerId'         => '31',
                'contactemail'     => 'female@test.local',
                'tournamentEvents' => '10,11',
                'event'            => [ '10', '11' ],
            ]
        );
        $res_female = $this->call_service( $this->service, 'request_tournament_entry', $dto_female );
        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $res_female );
    }

    public function test_tournament_entry_rejects_wrong_gender_events(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event_women = $this->create_tournament_event( 10, 'WS' ); // Women Singles
        $event_men = $this->create_tournament_event( 11, 'MS' );   // Men Singles

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event_women, $event_men ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback( fn( $id ) => 10 === (int) $id ? $event_women : $event_men );

        // 1. Male entering Women Singles -> rejected
        $male_player = $this->create_tournament_player( 40, 'M', 1990 );
        $female_player = $this->create_tournament_player( 41, 'F', 1990 );
        $this->player_service->method( 'get_player' )->willReturnCallback(
            function ( $pid ) use ( $male_player, $female_player ) {
                return match ( (int) $pid ) {
                      40 => $male_player,
                      41 => $female_player,
                      default => null,
                };
            }
        );

        $dto_male = $this->create_tournament_entry_request(
            [
                'playerId'     => '40',
                'contactemail' => 'male@test.local',
                'event'        => [ '10' ],
            ]
        );
        $res_male = $this->call_service( $this->service, 'request_tournament_entry', $dto_male );
        $this->assertInstanceOf( Validation_Failed_Exception::class, $res_male );
        $this->assertContains( 'event', array_keys( $res_male->errors ) );

        // 2. Female entering Men Singles -> rejected
        $dto_female = $this->create_tournament_entry_request(
            [
                'playerId'         => '41',
                'contactemail'     => 'female@test.local',
                'tournamentEvents' => '11',
                'event'            => [ '11' ],
            ]
        );
        $res_female = $this->call_service( $this->service, 'request_tournament_entry', $dto_female );
        $this->assertInstanceOf( Validation_Failed_Exception::class, $res_female );
        $this->assertContains( 'event', array_keys( $res_female->errors ) );
    }

    public function test_tournament_entry_rejects_foreign_event_outside_tournament(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event1 = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event1 ] );

        $player = $this->create_tournament_player( 50, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturnCallback( fn( $pid ) => 50 === (int) $pid ? $player : null );

        // Submits foreign event ID 999
        $dto = $this->create_tournament_entry_request(
            [
                'playerId' => '50',
                'event'    => [ '999' ],
            ]
        );

        $res = $this->call_service( $this->service, 'request_tournament_entry', $dto );
        $this->assertInstanceOf( Validation_Failed_Exception::class, $res );
        $this->assertContains( 'event', array_keys( $res->errors ) );
    }

    public function test_tournament_entry_validates_doubles_partner_eligibility(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event_senior_doubles = $this->create_tournament_event( 10, 'SD', 45, 0 ); // Senior Doubles 45+

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event_senior_doubles ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event_senior_doubles );

        $player = $this->create_tournament_player( 60, 'M', 1975 ); // age 51 in 2026 (eligible)
        $partner_underage = $this->create_tournament_player( 61, 'M', 1995 ); // age 31 in 2026 (< 45, ineligible)
        $partner_eligible = $this->create_tournament_player( 62, 'M', 1978 ); // age 48 in 2026 (eligible)

        $this->player_service->method( 'get_player' )->willReturnCallback(
            function ( $id ) use ( $player, $partner_underage, $partner_eligible ) {
                return match ( (int) $id ) {
                      60 => $player,
                      61 => $partner_underage,
                      62 => $partner_eligible,
                      default => null,
                };
            }
        );

        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );

        // 1. Submit with underage partner -> fails with partner-10 error
        $dto_underage = $this->create_tournament_entry_request(
            [
                'playerId'  => '60',
                'partnerId' => [ 10 => '61' ],
                'partner'   => [ 10 => 'Partner Underage' ],
            ]
        );

        $res_underage = $this->call_service( $this->service, 'request_tournament_entry', $dto_underage );
        $this->assertInstanceOf( Validation_Failed_Exception::class, $res_underage );
        $this->assertContains( 'partner-10', array_keys( $res_underage->errors ) );
        $this->assertContains( 'partner_too_young', $res_underage->messages );

        // 2. Submit with eligible partner -> passes
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 1 );

        $dto_eligible = $this->create_tournament_entry_request(
            [
                'playerId'  => '60',
                'partnerId' => [ 10 => '62' ],
                'partner'   => [ 10 => 'Partner Eligible' ],
            ]
        );

        $res_eligible = $this->call_service( $this->service, 'request_tournament_entry', $dto_eligible );
        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $res_eligible );
    }

    public function test_tournament_entry_does_not_withdraw_foreign_missed_events(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event10 );

        $player = $this->create_tournament_player( 70, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 1 );

        // Forged tournamentEvents containing foreign event 999
        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '70',
                'tournamentEvents' => '10,999',
                'event'            => [ '10' ],
            ]
        );

        // We expect find_player_teams_by_player_for_events to NEVER be called with 999
        $this->league_team_repository->expects( $this->never() )
            ->method( 'find_player_teams_by_player_for_events' );

        $res = $this->call_service( $this->service, 'request_tournament_entry', $dto );
        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $res );
    }

    public function test_tournament_entry_correctly_identifies_allowed_but_not_selected_event_as_missed(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        // Allow two events: 10 and 11
        $event10 = $this->create_tournament_event( 10, 'MS' );
        $event11 = $this->create_tournament_event( 11, 'MD' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10, $event11 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnMap(
            [
                [ 10, $event10 ],
                [ 11, $event11 ],
            ]
        );

        $player = $this->create_tournament_player( 70, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 170 );

        // Only enter event 10
        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '70',
                'tournamentEvents' => '10,11',
                'event'            => [ '10' ],
            ]
        );

        // We expect find_player_teams_by_player_for_events to be called with 11
        $this->league_team_repository->expects( $this->once() )
            ->method( 'find_player_teams_by_player_for_events' )
            ->with( 70, [ 11 ], '2026' )
            ->willReturn( [] );

        $this->call_service( $this->service, 'request_tournament_entry', $dto );
    }

    public function test_tournament_entry_rejects_unknown_gender(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event_open = $this->create_tournament_event( 10, 'OS', null, 0 );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event_open ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event_open );

        // Player with empty/unknown gender
        $player_unknown = $this->create_tournament_player( 80, '', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player_unknown );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId' => '80',
            ]
        );

        $res = $this->call_service( $this->service, 'request_tournament_entry', $dto );
        $this->assertInstanceOf( Validation_Failed_Exception::class, $res );
        $this->assertContains( 'event', array_keys( $res->errors ) );
    }

    public function test_tournament_entry_fails_closed_when_tournament_end_year_missing(): void {
        // Tournament with empty date_end, date_start, date_closing
        $tournament = $this->create_tournament( 1, '2026', '' );
        $tournament->set_start_date( '' );
        $tournament->set_closing_date( '' );

        $event_junior = $this->create_tournament_event( 10, 'BS', 18, 0 );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event_junior ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event_junior );

        $player = $this->create_tournament_player( 90, 'M', 2012 );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId' => '90',
            ]
        );

        $res = $this->call_service( $this->service, 'request_tournament_entry', $dto );
        $this->assertInstanceOf( Validation_Failed_Exception::class, $res );
        $this->assertContains( 'event', array_keys( $res->errors ) );
    }

    public function test_tournament_entry_saves_player_opt_in_via_player_service(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10    = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event10 );

        $player = $this->create_tournament_player( 95, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 1 );

        $this->player_service->expects( $this->once() )
            ->method( 'save_opt_in' )
            ->with( 95, '1' )
            ->willReturn( true );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '95',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ]
        );

        $res = $this->call_service( $this->service, 'request_tournament_entry', $dto );
        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $res );
        $this->assertContains( '1', $player->opt_ins );
    }

    public function test_tournament_entry_rejects_closed_tournament(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $tournament->set_is_open( false );
        $tournament->set_is_closed( false );
        $tournament->set_is_started( false );
        $GLOBALS['wp_stubs_current_user_can'] = false;

        $dto = $this->create_tournament_entry_request();
        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'tournament', array_keys( $result->errors ) );
        $this->assertContains( 'not_open_for_entries', $result->messages );
    }

    private function arrange_tournament_phase( string $phase, bool $is_admin ): Tournament {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $tournament->set_is_open( false );
        match ( $phase ) {
            'closed'     => $tournament->set_is_closed( true ),
            'withdrawal' => $tournament->set_is_withdrawal( true ),
            'started'    => $tournament->set_is_started( true ),
            'complete'   => $tournament->set_is_complete( true ),
        };
        $GLOBALS['wp_stubs_current_user_can'] = $is_admin;

        return $tournament;
    }

    /**
     * Arrange collaborators for tournament entries. Teams are keyed by "{player_id}:{league_id}".
     * League id of event N is 1000 + N.
     */
    private function arrange_tournament_entry_mocks( array $events, array $teams = [] ): void {
        $events_by_id = [];
        foreach ( $events as $event ) {
            $events_by_id[ (int) $event->get_id() ] = $event;
        }
        $players = [
            10 => $this->create_tournament_player( 10, 'M', 1990 ),
            11 => $this->create_tournament_player( 11, 'M', 1990 ),
            12 => $this->create_tournament_player( 12, 'M', 1990 ),
        ];
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( $events );
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback( fn( $id ) => $events_by_id[ (int) $id ] );
        $this->player_service->method( 'get_player' )->willReturnCallback( fn( $pid ) => $players[ (int) $pid ] );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturnCallback(
            function ( $pid, $lid, $season ) use ( $teams ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
                $val = $teams[ $pid . ':' . $lid ] ?? null;
                if ( null === $val || $val instanceof League_Player_Entry_DTO ) {
                    return $val;
                }
                return new League_Player_Entry_DTO(
                    team_id: (int) ( $val->team_id ?? 0 ),
                    league_team_id: (int) ( $val->league_team_id ?? 0 ),
                );
            }
        );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 1 );
    }

    /**
     * @param bool $include_entry_record Also assert the tournament entry record itself is untouched (rejections only).
     *                                   Confirming an existing entry legitimately updates that record.
     */
    private function expect_no_tournament_entry_writes( bool $include_entry_record = true ): void {
        $this->league_team_repository->expects( $this->never() )->method( 'save' );
        $this->league_team_repository->expects( $this->never() )->method( 'delete' );
        $this->team_repository->expects( $this->never() )->method( 'save_with_players' );
        $this->player_service->expects( $this->never() )->method( 'save_opt_in' );
        if ( $include_entry_record ) {
            $this->tournament_entry_repository->expects( $this->never() )->method( 'save' );
        }
    }

    private function create_existing_doubles_team( int $team_id, array $player_ids ): Team {
        $team = $this->create_mock_team( $team_id, 'Doubles ' . $team_id );
        $team->set_player_ids( $player_ids );

        return $team;
    }

    public static function post_closing_new_entry_provider(): array {
        $closed = 'Tournament entries are now closed';
        $not_open = 'not_open_for_entries';

        return [
            'non-admin during is_closed'         => [ 'closed', false, $closed ],
            'non-admin during withdrawal'        => [ 'withdrawal', false, $closed ],
            'admin during withdrawal'            => [ 'withdrawal', true, $closed ],
            'admin after tournament started'     => [ 'started', true, $closed ],
            'non-admin after tournament started' => [ 'started', false, $not_open ],
            'admin when tournament complete'     => [ 'complete', true, $not_open ],
            'non-admin when tournament complete' => [ 'complete', false, $not_open ],
        ];
    }

    #[DataProvider( 'post_closing_new_entry_provider' )]
    public function test_tournament_entry_rejects_new_entry_outside_admin_window( string $phase, bool $is_admin, string $message ): void {
        $this->arrange_tournament_phase( $phase, $is_admin );
        $this->arrange_tournament_entry_mocks( [ $this->create_tournament_event( 10, 'MS' ) ] );
        $this->expect_no_tournament_entry_writes();

        $result = $this->call_service( $this->service, 'request_tournament_entry', $this->create_tournament_entry_request( [ 'event' => [ '10' ] ] ) );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( $message, $result->messages );
    }

    public function test_tournament_entry_allows_admin_new_entry_after_close_before_withdrawal_deadline(): void {
        $this->arrange_tournament_phase( 'closed', true );
        $this->arrange_tournament_entry_mocks( [ $this->create_tournament_event( 10, 'MS' ) ] );
        $this->league_team_repository->expects( $this->once() )->method( 'save' );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $this->create_tournament_entry_request( [ 'event' => [ '10' ] ] ) );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
    }

    public static function post_closing_confirmation_phase_provider(): array {
        return [
            'is_closed'  => [ 'closed' ],
            'withdrawal' => [ 'withdrawal' ],
        ];
    }

    #[DataProvider( 'post_closing_confirmation_phase_provider' )]
    public function test_tournament_entry_allows_non_admin_to_confirm_existing_singles_entry_after_close( string $phase ): void {
        $this->arrange_tournament_phase( $phase, false );
        $this->arrange_tournament_entry_mocks(
            [ $this->create_tournament_event( 10, 'MS' ) ],
            [ '10:1010' => (object) [ 'team_id' => 5, 'league_team_id' => 50 ] ]
        );
        $this->expect_no_tournament_entry_writes( false );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $this->create_tournament_entry_request( [ 'event' => [ '10' ] ] ) );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
    }

    #[DataProvider( 'post_closing_confirmation_phase_provider' )]
    public function test_tournament_entry_rebuilds_existing_events_and_partner_when_post_close_form_posts_none( string $phase ): void {
        $this->arrange_tournament_phase( $phase, false );
        $doubles_team = (object) [ 'team_id' => 6, 'league_team_id' => 60 ];
        $this->arrange_tournament_entry_mocks(
            [ $this->create_tournament_event( 10, 'MS' ), $this->create_tournament_event( 20, 'MD' ) ],
            [
                '10:1010' => (object) [ 'team_id' => 5, 'league_team_id' => 50 ],
                '10:1020' => $doubles_team,
                '12:1020' => $doubles_team,
            ]
        );
        $this->team_repository->method( 'find_by_id' )->willReturn( $this->create_existing_doubles_team( 6, [ 10, 12 ] ) );
        $this->expect_no_tournament_entry_writes( false );

        $result = $this->call_service(
            $this->service,
            'request_tournament_entry',
            $this->create_tournament_entry_request( [ 'tournamentEvents' => '10,20', 'event' => [] ] )
        );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
    }

    public function test_tournament_entry_keeps_existing_partner_when_post_close_form_omits_partner(): void {
        $this->arrange_tournament_phase( 'closed', false );
        $doubles_team = (object) [ 'team_id' => 6, 'league_team_id' => 60 ];
        $this->arrange_tournament_entry_mocks(
            [ $this->create_tournament_event( 20, 'MD' ) ],
            [ '10:1020' => $doubles_team, '12:1020' => $doubles_team ]
        );
        $this->team_repository->method( 'find_by_id' )->willReturn( $this->create_existing_doubles_team( 6, [ 10, 12 ] ) );
        $this->expect_no_tournament_entry_writes( false );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $this->create_tournament_entry_request( [ 'event' => [ '20' ] ] ) );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
    }

    public function test_tournament_entry_post_close_with_no_existing_entries_and_no_events_is_rejected(): void {
        $this->arrange_tournament_phase( 'closed', false );
        $this->arrange_tournament_entry_mocks( [ $this->create_tournament_event( 10, 'MS' ) ] );
        $this->expect_no_tournament_entry_writes();

        $result = $this->call_service( $this->service, 'request_tournament_entry', $this->create_tournament_entry_request( [ 'event' => [] ] ) );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'event_required', $result->messages );
    }

    public function test_tournament_entry_rejects_non_admin_omitting_existing_event_after_close_without_withdrawing(): void {
        $this->arrange_tournament_phase( 'closed', false );
        $this->arrange_tournament_entry_mocks(
            [ $this->create_tournament_event( 10, 'MS' ), $this->create_tournament_event( 11, 'MS' ) ],
            [
                '10:1010' => (object) [ 'team_id' => 5, 'league_team_id' => 50 ],
                '10:1011' => (object) [ 'team_id' => 7, 'league_team_id' => 70 ],
            ]
        );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )->willReturn( [ (object) [ 'id' => 70 ] ] );
        $this->expect_no_tournament_entry_writes();

        $result = $this->call_service( $this->service, 'request_tournament_entry', $this->create_tournament_entry_request( [ 'event' => [ '10' ] ] ) );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'Existing entries cannot be withdrawn after entries close', $result->messages );
    }

    public function test_tournament_entry_rejects_non_admin_partner_change_after_close(): void {
        $this->arrange_tournament_phase( 'closed', false );
        $this->arrange_tournament_entry_mocks(
            [ $this->create_tournament_event( 20, 'MD' ) ],
            [ '10:1020' => (object) [ 'team_id' => 6, 'league_team_id' => 60 ] ]
        );
        $this->expect_no_tournament_entry_writes();

        $result = $this->call_service(
            $this->service,
            'request_tournament_entry',
            $this->create_tournament_entry_request( [ 'event' => [ '20' ], 'partnerId' => [ '20' => '11' ] ] )
        );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'Partner changes are not permitted after entries close', $result->messages );
    }

    public static function admin_partner_change_closed_phase_provider(): array {
        return [
            'withdrawal' => [ 'withdrawal' ],
            'started'    => [ 'started' ],
        ];
    }

    #[DataProvider( 'admin_partner_change_closed_phase_provider' )]
    public function test_tournament_entry_rejects_admin_partner_change_once_withdrawal_closed( string $phase ): void {
        $this->arrange_tournament_phase( $phase, true );
        $this->arrange_tournament_entry_mocks(
            [ $this->create_tournament_event( 20, 'MD' ) ],
            [ '10:1020' => (object) [ 'team_id' => 6, 'league_team_id' => 60 ] ]
        );
        $this->expect_no_tournament_entry_writes();

        $result = $this->call_service(
            $this->service,
            'request_tournament_entry',
            $this->create_tournament_entry_request( [ 'event' => [ '20' ], 'partnerId' => [ '20' => '11' ] ] )
        );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'Partner changes are not permitted after entries close', $result->messages );
    }

    public function test_tournament_entry_rejects_admin_partner_change_when_fixtures_have_been_played(): void {
        $this->arrange_tournament_phase( 'closed', true );
        $this->arrange_tournament_entry_mocks(
            [ $this->create_tournament_event( 20, 'MD' ) ],
            [ '10:1020' => (object) [ 'team_id' => 6, 'league_team_id' => 60 ] ]
        );
        $played = Fixture_Test_Factory::create( winner_id: 6, status: 1, date_result_entered: '2026-06-01', home_points: '1', away_points: '0' );
        $this->fixture_repository->expects( $this->once() )
            ->method( 'find_by_league_and_team' )
            ->with( 1020, '2026', '6' )
            ->willReturn( [ $played ] );
        $this->expect_no_tournament_entry_writes();

        $result = $this->call_service(
            $this->service,
            'request_tournament_entry',
            $this->create_tournament_entry_request( [ 'event' => [ '20' ], 'partnerId' => [ '20' => '11' ] ] )
        );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'Partner cannot be changed because match play has already started', $result->messages );
    }

    public function test_tournament_entry_allows_admin_partner_change_after_close_when_no_fixtures_played(): void {
        $this->arrange_tournament_phase( 'closed', true );
        $this->arrange_tournament_entry_mocks(
            [ $this->create_tournament_event( 20, 'MD' ) ],
            [ '10:1020' => (object) [ 'team_id' => 6, 'league_team_id' => 60 ] ]
        );
        $unplayed = Fixture_Test_Factory::create( home_team: '6' );
        $this->fixture_repository->method( 'find_by_league_and_team' )->willReturn( [ $unplayed ] );
        $this->team_fixture_lock->method( 'lock_team_fixtures' )->willReturn( [ $unplayed ] );
        $this->fixture_repository->method( 'update_teams' )->willReturn( true );
        $this->league_team_repository->expects( $this->once() )->method( 'delete' )->with( 60 )->willReturn( true );
        $this->league_team_repository->expects( $this->once() )->method( 'save' );

        $result = $this->call_service(
            $this->service,
            'request_tournament_entry',
            $this->create_tournament_entry_request( [ 'event' => [ '20' ], 'partnerId' => [ '20' => '11' ] ] )
        );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
    }

    public function test_tournament_entry_partner_change_aborts_when_fixture_played_after_pre_validation(): void {
        $this->arrange_tournament_phase( 'closed', true );
        $this->arrange_tournament_entry_mocks(
            [ $this->create_tournament_event( 20, 'MD' ) ],
            [ '10:1020' => (object) [ 'team_id' => 6, 'league_team_id' => 60 ] ]
        );
        $unplayed = Fixture_Test_Factory::create( home_team: '6' );
        $played   = Fixture_Test_Factory::create( winner_id: 6, status: 1, date_result_entered: '2026-06-01' );
        $this->fixture_repository->expects( $this->once() )
            ->method( 'find_by_league_and_team' )
            ->willReturn( [ $unplayed ] );
        $this->team_fixture_lock->expects( $this->once() )->method( 'lock_team_fixtures' )
            ->with( 1020, '2026', 6 )->willReturn( [ $played ] );
        $this->league_team_repository->expects( $this->never() )->method( 'delete' );
        $this->league_team_repository->expects( $this->never() )->method( 'save' );

        $result = $this->call_service(
            $this->service,
            'request_tournament_entry',
            $this->create_tournament_entry_request( [ 'event' => [ '20' ], 'partnerId' => [ '20' => '11' ] ] )
        );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'Partner cannot be changed because match play has already started', $result->messages );
    }

    public function test_tournament_entry_partner_swap_repoints_unplayed_home_and_away_fixtures(): void {
        $this->arrange_tournament_phase( 'closed', true );
        $this->arrange_tournament_entry_mocks(
            [ $this->create_tournament_event( 20, 'MD' ) ],
            [ '10:1020' => (object) [ 'team_id' => 6, 'league_team_id' => 60 ] ]
        );
        $home = Fixture_Test_Factory::create( id: 101, home_team: '6', away_team: '8' );
        $away = Fixture_Test_Factory::create( id: 102, home_team: '9', away_team: '6' );
        $this->fixture_repository->method( 'find_by_league_and_team' )->willReturn( [ $home, $away ] );
        $this->team_fixture_lock->expects( $this->once() )->method( 'lock_team_fixtures' )
            ->with( 1020, '2026', 6 )->willReturn( [ $home, $away ] );
        $this->league_team_repository->method( 'delete' )->willReturn( true );
        $this->fixture_repository->expects( $this->exactly( 2 ) )->method( 'update_teams' )
            ->willReturnCallback(
                function ( int $id, string $home_team, string $away_team ): bool {
                    $this->assertContains( [ $id, $home_team, $away_team ], [ [ 101, '1', '8' ], [ 102, '9', '1' ] ] );
                    return true;
                }
            );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $this->create_tournament_entry_request( [ 'event' => [ '20' ], 'partnerId' => [ '20' => '11' ] ] ) );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
    }

    public function test_tournament_entry_partner_swap_fails_closed_when_fixture_lock_fails(): void {
        $this->arrange_tournament_phase( 'closed', true );
        $this->arrange_tournament_entry_mocks(
            [ $this->create_tournament_event( 20, 'MD' ) ],
            [ '10:1020' => (object) [ 'team_id' => 6, 'league_team_id' => 60 ] ]
        );
        $this->team_fixture_lock->method( 'lock_team_fixtures' )->willThrowException( new \RuntimeException( 'Database read failed' ) );
        $this->league_team_repository->expects( $this->never() )->method( 'delete' );
        $this->league_team_repository->expects( $this->never() )->method( 'save' );
        $this->team_repository->expects( $this->never() )->method( 'save_with_players' );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $this->create_tournament_entry_request( [ 'event' => [ '20' ], 'partnerId' => [ '20' => '11' ] ] ) );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertSame( 409, $result->getCode() );
        $this->assertSame( 'Unable to verify team fixtures for partner change', $result->errors['entry_error'] );
    }

    public function test_tournament_entry_partner_swap_rolls_back_without_save_or_event_when_fixture_update_fails(): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;

        $spy = new class() implements \Racketmanager\Application\Ports\Transaction_Manager_Interface {
            public int $depth = 0;
            public ?\Throwable $escaped = null;

            public function run( callable $work ): mixed {
                ++$this->depth;
                try {
                    return $work();
                } catch ( \Throwable $exception ) {
                    $this->escaped = $exception;
                    throw $exception;
                } finally {
                    --$this->depth;
                }
            }
        };
        $this->transactions_override = $spy;

        $this->service = $this->create_competition_entry_service();

        /** @var object[] $dispatched_events */
        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Partner_Removed_Event::class,
            static function ( object $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $this->arrange_tournament_phase( 'closed', true );
        $this->arrange_tournament_entry_mocks(
            [ $this->create_tournament_event( 20, 'MD' ) ],
            [ '10:1020' => (object) [ 'team_id' => 6, 'league_team_id' => 60 ] ]
        );
        $unplayed = Fixture_Test_Factory::create( id: 101, home_team: '6' );
        $this->fixture_repository->method( 'find_by_league_and_team' )->willReturn( [ $unplayed ] );
        $this->team_fixture_lock->method( 'lock_team_fixtures' )->willReturn( [ $unplayed ] );

        $this->league_team_repository->expects( $this->once() )->method( 'delete' )->with( 60 )->willReturnCallback(
            static function () use ( $spy ): bool {
                if ( 1 !== $spy->depth ) {
                    throw new \RuntimeException( 'Should be inside transaction' );
                }
                return true;
            }
        );

        $this->fixture_repository->expects( $this->once() )->method( 'update_teams' )->willReturnCallback(
            static function () use ( $spy ): bool {
                if ( 1 !== $spy->depth ) {
                    throw new \RuntimeException( 'Should be inside transaction' );
                }
                return false;
            }
        );

        $this->league_team_repository->expects( $this->never() )->method( 'save' );
        $this->team_repository->expects( $this->never() )->method( 'save_with_players' );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $this->create_tournament_entry_request( [ 'event' => [ '20' ], 'partnerId' => [ '20' => '11' ] ] ) );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertSame( 409, $result->getCode() );
        $this->assertSame( 'Unable to update fixtures for partner change', $result->errors['entry_error'] );
        $this->assertSame( $result, $spy->escaped );
        $this->assertSame( 0, $spy->depth );
        $this->assertSame( [], $dispatched_events, 'No partner-removed event must be dispatched when the swap rolls back.' );
    }

    public function test_tournament_entry_rejects_season_mismatch(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );

        $dto = $this->create_tournament_entry_request(
            [
                'season' => '2025',
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'season', array_keys( $result->errors ) );
        $this->assertContains( 'Season does not match this tournament', $result->messages );
    }

    public function test_tournament_entry_rejects_nonexistent_tournament_id(): void {
        $this->tournament_repository->method( 'find_by_id' )->willReturn( null );

        $dto = $this->create_tournament_entry_request(
            [
                'tournament_id' => '999',
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'event', array_keys( $result->errors ) );
        $this->assertContains( Tournament_Message_Lookup::tournament_not_found( 999 ), $result->messages );
    }

    public function test_tournament_entry_rejects_season_not_in_competition_seasons(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $tournament->set_competition_id( 1 );

        $competition = Competition_Test_Factory::create(
            id: 1,
            seasons: [ '2024' => [ 'name' => '2024' ], '2025' => [ 'name' => '2025' ] ],
        );
        $this->competition_to_return = $competition;

        $dto = $this->create_tournament_entry_request(
            [
                'season' => '2026',
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'season', array_keys( $result->errors ) );
        $this->assertContains( 'season_not_found', $result->messages );
    }

    public function test_tournament_entry_rejects_nonexistent_player_with_404(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $this->player_service->method( 'get_player' )->willThrowException( new Player_Not_Found_Exception( 'Player 999 not found' ) );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId' => '999',
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'contactno', array_keys( $result->errors ) );
        $this->assertSame( 404, $result->getCode() );
        $this->assertContains( 'Player 999 not found', $result->messages );
    }

    public function test_tournament_entry_preserves_per_field_status_when_multiple_errors_accrue(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $this->player_service->method( 'get_player' )->willThrowException( new Player_Not_Found_Exception( 'Player 999 not found' ) );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId' => '999',
                'event'    => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'contactno', array_keys( $result->errors ) );
        $this->assertContains( 'event', array_keys( $result->errors ) );
        $this->assertSame( 404, $result->getCode() );
    }

    public function test_tournament_entry_preserves_per_field_status_with_mixed_direct_push_and_404_errors(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->club_service->method( 'get_club' )->willThrowException( new Club_Not_Found_Exception( 'Club 888 not found' ) );
        $GLOBALS['wp_stubs_current_user_can'] = false;

        $dto = $this->create_tournament_entry_request(
            [
                'contactno' => '',
                'clubId'    => '888',
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'contactno', array_keys( $result->errors ) );
        $this->assertContains( 'clubId', array_keys( $result->errors ) );
        $this->assertSame( 400, $result->getCode() );
        $this->assertContains( 'telephone_required', $result->messages );
        $this->assertContains( 'Club 888 not found', $result->messages );
    }

    public function test_tournament_entry_rejects_nonexistent_club_with_404(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->club_service->method( 'get_club' )->willThrowException( new Club_Not_Found_Exception( 'Club 888 not found' ) );

        $dto = $this->create_tournament_entry_request(
            [
                'clubId' => '888',
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'clubId', array_keys( $result->errors ) );
        $this->assertSame( 404, $result->getCode() );
        $this->assertContains( 'Club 888 not found', $result->messages );
    }

    public function test_tournament_entry_rejects_empty_phone_number_for_regular_user(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $GLOBALS['wp_stubs_current_user_can'] = false;

        $dto = $this->create_tournament_entry_request(
            [
                'contactno' => '',
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'contactno', array_keys( $result->errors ) );
        $this->assertContains( 'telephone_required', $result->messages );
    }

    public function test_tournament_entry_bypasses_phone_validation_for_admin(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 1 );

        $GLOBALS['wp_stubs_current_user_can'] = true;

        $dto = $this->create_tournament_entry_request(
            [
                'contactno' => '',
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
    }

    public function test_tournament_entry_rejects_missing_email(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $dto = $this->create_tournament_entry_request(
            [
                'contactemail' => '',
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'contactemail', array_keys( $result->errors ) );
        $this->assertContains( 'email_required', $result->messages );
    }

    public function test_tournament_entry_rejects_invalid_email_format(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $dto = $this->create_tournament_entry_request(
            [
                'contactemail' => 'invalid-email-format',
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'contactemail', array_keys( $result->errors ) );
        $this->assertContains( 'email_required', $result->messages );
    }

    public function test_tournament_entry_rejects_email_already_used_by_another_player(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $this->validator_players['email']['taken@test.local'] = Player::from_array( [ 'ID' => 99, 'display_name' => 'Taken Player' ] );

        $dto = $this->create_tournament_entry_request(
            [
                'contactemail' => 'taken@test.local',
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'contactemail', array_keys( $result->errors ) );
        $this->assertContains( 'email_used_by', $result->messages );
        $this->assertSame( 'email_used_by', $result->codes['contactemail'] );
        $this->assertSame( array( 'name' => 'Taken Player' ), $result->contexts['contactemail'] );
    }

    public function test_tournament_entry_rejects_exceeding_max_entries(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $tournament->set_num_entries( 2 );

        $event1 = $this->create_tournament_event( 10, 'MS' );
        $event2 = $this->create_tournament_event( 11, 'MD' );
        $event3 = $this->create_tournament_event( 12, 'XD' );

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event1, $event2, $event3 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnMap(
            [
                [ 10, $event1 ],
                [ 11, $event2 ],
                [ 12, $event3 ],
            ]
        );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $dto = $this->create_tournament_entry_request(
            [
                'tournamentEvents' => '10,11,12',
                'event'            => [ '10', '11', '12' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'event', array_keys( $result->errors ) );
        $this->assertContains( 'too_many_events', $result->messages );
    }

    public function test_tournament_entry_rejects_empty_event_selection(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $dto = $this->create_tournament_entry_request(
            [
                'event' => [],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'event', array_keys( $result->errors ) );
        $this->assertContains( 'event_required', $result->messages );
    }

    public function test_tournament_entry_rejects_doubles_without_selected_partner(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MD' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );

        $dto = $this->create_tournament_entry_request(
            [
                'partnerId' => [ 10 => '' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'partner-10', array_keys( $result->errors ) );
        $this->assertContains( 'Partner not selected', $result->messages );
    }

    public function test_tournament_entry_rejects_nonexistent_doubles_partner_with_404(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MD' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturnCallback(
            function ( $pid ) use ( $player ) {
                if ( 10 === (int) $pid ) {
                      return $player;
                }
                throw new Player_Not_Found_Exception( 'Partner 999 not found' );
            }
        );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );

        $dto = $this->create_tournament_entry_request(
            [
                'partnerId' => [ 10 => '999' ],
                'partner'   => [ 10 => 'Unknown Partner' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'partner-10', array_keys( $result->errors ) );
        $this->assertSame( 404, $result->getCode() );
        $this->assertContains( 'Partner 999 not found', $result->messages );
    }

    public function test_tournament_entry_rejects_partner_in_another_team_in_same_event(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MD' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $partner = $this->create_tournament_player( 20, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturnCallback( fn( $pid ) => 10 === (int) $pid ? $player : ( 20 === (int) $pid ? $partner : null ) );

        $partner_team = new League_Player_Entry_DTO( 101, 501 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturnCallback( fn( $pid ) => 20 === (int) $pid ? $partner_team : null );

        $dto = $this->create_tournament_entry_request(
            [
                'partnerId' => [ 10 => '20' ],
                'partner'   => [ 10 => 'Partner 20' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'partner-10', array_keys( $result->errors ) );
        $this->assertContains( 'Partner is in another team in this event', $result->messages );
    }

    public function test_tournament_entry_rejects_partner_too_old_in_junior_doubles(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'BD', 18, 0 ); // Boys Doubles U18
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 2008 ); // age 18 in 2026 (eligible)
        $partner = $this->create_tournament_player( 20, 'M', 2007 ); // age 19 in 2026 (too old)
        $this->player_service->method( 'get_player' )->willReturnCallback( fn( $pid ) => 10 === (int) $pid ? $player : ( 20 === (int) $pid ? $partner : null ) );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );

        $dto = $this->create_tournament_entry_request(
            [
                'partnerId' => [ 10 => '20' ],
                'partner'   => [ 10 => 'Partner 20' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'partner-10', array_keys( $result->errors ) );
        $this->assertContains( 'partner_too_old', $result->messages );
    }

    public function test_tournament_entry_rejects_partner_with_missing_birth_year_in_age_restricted_event(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'SD', 45, 0 ); // Senior Doubles 45+
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1975 ); // age 51 in 2026 (eligible)
        $partner = $this->create_tournament_player( 20, 'M', 0 ); // missing birth year
        $this->player_service->method( 'get_player' )->willReturnCallback( fn( $pid ) => 10 === (int) $pid ? $player : ( 20 === (int) $pid ? $partner : null ) );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );

        $dto = $this->create_tournament_entry_request(
            [
                'partnerId' => [ 10 => '20' ],
                'partner'   => [ 10 => 'Partner 20' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'partner-10', array_keys( $result->errors ) );
        $this->assertContains( 'partner_no_age', $result->messages );
    }

    public function test_tournament_entry_rejects_wrong_gender_partner_in_womens_doubles(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'WD' ); // Women Doubles
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'F', 1990 );
        $partner = $this->create_tournament_player( 20, 'M', 1990 ); // Male partner in WD
        $this->player_service->method( 'get_player' )->willReturnCallback( fn( $pid ) => 10 === (int) $pid ? $player : ( 20 === (int) $pid ? $partner : null ) );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'  => '10',
                'partnerId' => [ 10 => '20' ],
                'partner'   => [ 10 => 'Partner 20' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'partner-10', array_keys( $result->errors ) );
        $this->assertContains( 'partner_not_eligible', $result->messages );
    }

    public function test_tournament_entry_rejects_wrong_gender_partner_in_mens_doubles(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MD' ); // Men Doubles
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $partner = $this->create_tournament_player( 20, 'F', 1990 ); // Female partner in MD
        $this->player_service->method( 'get_player' )->willReturnCallback( fn( $pid ) => 10 === (int) $pid ? $player : ( 20 === (int) $pid ? $partner : null ) );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'  => '10',
                'partnerId' => [ 10 => '20' ],
                'partner'   => [ 10 => 'Partner 20' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'partner-10', array_keys( $result->errors ) );
        $this->assertContains( 'partner_not_eligible', $result->messages );
    }

    public function test_notify_tournament_entry_open_passes_tournament_dates_view_model_to_player_and_club_templates(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $this->option_service->method( 'get_date_format' )->willReturn( 'd/m/Y' );
        $this->option_service->method( 'get_site_url' )->willReturn( 'https://tennis.example.com' );
        $this->option_service->method( 'get_confirmation_email' )->willReturn( 'tournaments@test.local' );

        $player = $this->create_tournament_player( 10, 'M', 1990, 'opted@test.local' );
        $this->tournament_repository->method( 'find_previous_tournament_players_with_optin' )->willReturn( [ $player ] );

        $club = new Club();
        $club->set_id( 1 );
        $club->set_name( 'Club One' );
        $club->set_shortcode( 'C1' );
        $club->set_match_secretary( (object) [ 'display_name' => 'Sec One', 'email' => 'sec@test.local' ] );
        $this->club_service->method( 'get_clubs_with_details' )->willReturn( [ $club ] );

        $captured_templates = [];
        $shortcodes = $this->view_renderer;
        $shortcodes->method( 'render_to_string' )->willReturnCallback(
            function ( $tpl, $args ) use ( &$captured_templates ) {
                $captured_templates[] = [ 'tpl' => $tpl, 'args' => $args ];
                return 'email-body';
            }
        );

        $sent = $this->service->notify_tournament_entry_open( 1 );

        $this->assertSame( 2, $sent );
        $this->assertCount( 2, $captured_templates );
        $this->assertSame( 'email/tournament-entry-open', $captured_templates[0]['tpl'] );
        $this->assertInstanceOf( \Racketmanager\Domain\DTO\Tournament\Tournament_Date_DTO::class, $captured_templates[0]['args']['tournament_dates'] );
        $this->assertStringContainsString( '30/08/2026', $captured_templates[0]['args']['tournament_dates']->date_display );
        $this->assertStringContainsString( 'https://tennis.example.com/entry-form/', $captured_templates[0]['args']['action_url'] );
        $this->assertSame( 'email/tournament-entry-open', $captured_templates[1]['tpl'] );
        $this->assertInstanceOf( \Racketmanager\Domain\DTO\Tournament\Tournament_Date_DTO::class, $captured_templates[1]['args']['tournament_dates'] );
        $this->assertStringContainsString( '30/08/2026', $captured_templates[1]['args']['tournament_dates']->date_display );
        $this->assertStringContainsString( 'https://tennis.example.com/entry-form/', $captured_templates[1]['args']['action_url'] );
    }

    public function test_confirm_tournament_withdrawal_passes_tournament_dates_view_model_to_template(): void {
        $this->option_service->method( 'get_date_format' )->willReturn( 'd/m/Y' );
        $this->option_service->method( 'get_site_url' )->willReturn( 'https://tennis.example.com' );
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );

        $player = $this->create_tournament_player( 50, 'M', 1990, 'withdraw@test.local' );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );

        $entry_to_withdraw = $this->createMock( League_Team::class );
        $entry_to_withdraw->expects( $this->once() )->method( 'set_entered_state' )->with( Team_Profile::WITHDRAWN );
        $this->league_team_repository->expects( $this->once() )->method( 'save' )->with( $entry_to_withdraw )->willReturn( true );

        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )->willReturn( [ $entry_to_withdraw ] );

        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 0.0 );

        $captured_template = null;
        $shortcodes = $this->view_renderer;
        $shortcodes->method( 'render_to_string' )->willReturnCallback(
            function ( $tpl, $args ) use ( &$captured_template ) {
                $captured_template = [ 'tpl' => $tpl, 'args' => $args ];
                return 'withdrawal-body';
            }
        );

        $refund = $this->service->confirm_tournament_withdrawal( 1, 50 );

        $this->assertSame( 0.0, $refund );
        $this->assertNotNull( $captured_template );
        $this->assertSame( 'email/tournament-withdrawal', $captured_template['tpl'] );
        $this->assertInstanceOf( \Racketmanager\Domain\DTO\Tournament\Tournament_Date_DTO::class, $captured_template['args']['tournament_dates'] );
        $this->assertStringContainsString( '30/08/2026', $captured_template['args']['tournament_dates']->date_display );
        $this->assertStringContainsString( 'https://tennis.example.com/entry-form/', $captured_template['args']['action_url'] );
    }

    public function test_format_tournament_date_matches_legacy_presenter_semantics(): void {
        $method = new \ReflectionMethod( $this->service, 'format_tournament_date' );

        // Default plugin format is Y-m-d (as Tournament_Presenter fallback in HEAD).
        $this->option_service->method( 'get_date_format' )->willReturn( 'Y-m-d', 'd/m/Y', 'd/m/Y', 'd/m/Y', 'd/m/Y', 'd/m/Y', 'd/m/Y' );
        $this->assertSame( '2026-08-30', $method->invoke( $this->service, '2026-08-30', 'TBC' ) );

        $this->assertSame( '30/08/2026', $method->invoke( $this->service, '2026-08-30', 'TBC' ) );

        // Empty and the exact zero date use the fallback.
        $this->assertSame( 'TBC', $method->invoke( $this->service, null, 'TBC' ) );
        $this->assertSame( 'TBC', $method->invoke( $this->service, '', 'TBC' ) );
        $this->assertSame( 'N/A', $method->invoke( $this->service, '0000-00-00', 'N/A' ) );

        // A failed mysql2date() (unparseable) uses the fallback.
        $this->assertSame( 'N/A', $method->invoke( $this->service, 'not-a-date', 'N/A' ) );
    }

    public function test_format_date_matches_legacy_email_date_formatter_semantics(): void {
        $method = new \ReflectionMethod( $this->service, 'format_date' );

        $this->assertSame( '', $method->invoke( $this->service, null ) );
        $this->assertSame( '', $method->invoke( $this->service, '' ) );
        $this->assertSame( '', $method->invoke( $this->service, '0000-00-00' ) );
        $this->assertSame( '', $method->invoke( $this->service, '0000-00-00 00:00:00' ) );
        $this->assertSame( '', $method->invoke( $this->service, 'not-a-date' ) );
    }

    public function test_tournament_entry_singles_creates_new_team_when_no_existing_team(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->expects( $this->once() )->method( 'find_team_by_players' )->with( [ 10 ] )->willReturn( null );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );

        $saved_team = null;
        $saved_player_ids = null;
        $this->team_repository->expects( $this->once() )->method( 'save_with_players' )->willReturnCallback(
            function ( $team, $p_ids ) use ( &$saved_team, &$saved_player_ids ) {
                $saved_team       = $team;
                $saved_player_ids = $p_ids;
                return 501;
            }
        );

        $saved_league_team = null;
        $this->league_team_repository->expects( $this->once() )->method( 'save' )->willReturnCallback(
            function ( $lt ) use ( &$saved_league_team ) {
                if ( $lt instanceof League_Team ) {
                      $saved_league_team = $lt;
                }
                return 1;
            }
        );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId' => '10',
                'event'    => [ 10 ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertInstanceOf( Team::class, $saved_team );
        $this->assertSame( 'Player 10', $saved_team->get_name() );
        $this->assertSame( 'MS', $saved_team->get_type() );
        $this->assertSame( 'P', $saved_team->get_team_type() );
        $this->assertSame( $saved_player_ids, [ 10 ] );
        $this->assertSame( $saved_player_ids, [ 10 ] );

        $this->assertInstanceOf( League_Team::class, $saved_league_team );
        $this->assertSame( 501, $saved_league_team->get_team_id() );
        $this->assertSame( 10, $saved_league_team->get_captain() );
        $this->assertSame( '2026', $saved_league_team->get_season() );
        $this->assertSame( Team_Profile::ACTIVE, $saved_league_team->get_profile_enum() );
    }

    public function test_tournament_entry_singles_reuses_existing_team_from_repository(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->expects( $this->once() )->method( 'find_team_by_players' )->with( [ 10 ] )->willReturn( 301 );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );

        $this->team_repository->expects( $this->never() )->method( 'save' );
        $this->team_repository->expects( $this->never() )->method( 'save_team_players' );

        $saved_league_team = null;
        $this->league_team_repository->expects( $this->once() )->method( 'save' )->willReturnCallback(
            function ( $lt ) use ( &$saved_league_team ) {
                if ( $lt instanceof League_Team ) {
                      $saved_league_team = $lt;
                }
                return 1;
            }
        );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId' => '10',
                'event'    => [ 10 ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertInstanceOf( League_Team::class, $saved_league_team );
        $this->assertSame( 301, $saved_league_team->get_team_id() );
        $this->assertSame( 10, $saved_league_team->get_captain() );
        $this->assertSame( '2026', $saved_league_team->get_season() );
        $this->assertSame( Team_Profile::ACTIVE, $saved_league_team->get_profile_enum() );
    }

    public function test_tournament_entry_singles_resubmitting_retains_league_team_without_creating_teams(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $existing_team = new League_Player_Entry_DTO( 300, 900 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( $existing_team );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );

        $this->team_repository->expects( $this->never() )->method( 'find_team_by_players' );
        $this->league_team_repository->expects( $this->never() )->method( 'delete' );
        $this->team_repository->expects( $this->never() )->method( 'save' );
        $this->team_repository->expects( $this->never() )->method( 'save_team_players' );
        $this->league_team_repository->expects( $this->never() )->method( 'save' );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId' => '10',
                'event'    => [ 10 ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertSame( 3, $result->status );
    }

    public function test_tournament_entry_doubles_reuses_existing_team_from_repository(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MD' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $partner = $this->create_tournament_player( 20, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturnCallback( fn( $pid ) => 10 === (int) $pid ? $player : ( 20 === (int) $pid ? $partner : null ) );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->expects( $this->once() )->method( 'find_team_by_players' )->with( [ 10, 20 ] )->willReturn( 401 );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );

        $this->team_repository->expects( $this->never() )->method( 'save' );
        $this->team_repository->expects( $this->never() )->method( 'save_team_players' );

        $saved_league_team = null;
        $this->league_team_repository->expects( $this->once() )->method( 'save' )->willReturnCallback(
            function ( $lt ) use ( &$saved_league_team ) {
                if ( $lt instanceof League_Team ) {
                      $saved_league_team = $lt;
                }
                return 1;
            }
        );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'  => '10',
                'event'     => [ 10 ],
                'partnerId' => [ 10 => '20' ],
                'partner'   => [ 10 => 'Partner 20' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertInstanceOf( League_Team::class, $saved_league_team );
        $this->assertSame( 401, $saved_league_team->get_team_id() );
        $this->assertSame( 10, $saved_league_team->get_captain() );
        $this->assertSame( '2026', $saved_league_team->get_season() );
        $this->assertSame( Team_Profile::ACTIVE, $saved_league_team->get_profile_enum() );
    }

    public function test_tournament_entry_partner_switch_deletes_old_league_team_and_creates_new_team(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MD' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $new_partner = $this->create_tournament_player( 30, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturnCallback( fn( $pid ) => 10 === (int) $pid ? $player : ( 30 === (int) $pid ? $new_partner : null ) );

        $old_player_team = new League_Player_Entry_DTO( 200, 800 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturnCallback( fn( $pid ) => 10 === (int) $pid ? $old_player_team : null );

        $this->team_repository->expects( $this->once() )->method( 'find_team_by_players' )->with( [ 10, 30 ] )->willReturn( null );

        $saved_team = null;
        $this->team_repository->expects( $this->once() )->method( 'save_with_players' )->with( $this->isInstanceOf( Team::class ), [ 10, 30 ] )->willReturnCallback(
            function ( $team ) use ( &$saved_team ) {
                $saved_team = $team;
                return 201;
            }
        );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );

        $this->league_team_repository->expects( $this->once() )->method( 'delete' )->with( 800 )->willReturn( true );

        $saved_league_team = null;
        $this->league_team_repository->expects( $this->once() )->method( 'save' )->willReturnCallback(
            function ( $lt ) use ( &$saved_league_team ) {
                if ( $lt instanceof League_Team ) {
                      $saved_league_team = $lt;
                }
                return 1;
            }
        );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'  => '10',
                'event'     => [ 10 ],
                'partnerId' => [ 10 => '30' ],
                'partner'   => [ 10 => 'Partner 30' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertInstanceOf( Team::class, $saved_team );
        $this->assertSame( 'Player 10 / Player 30', $saved_team->get_name() );

        $this->assertInstanceOf( League_Team::class, $saved_league_team );
        $this->assertSame( 201, $saved_league_team->get_team_id() );
        $this->assertSame( 10, $saved_league_team->get_captain() );
        $this->assertSame( '2026', $saved_league_team->get_season() );
        $this->assertSame( Team_Profile::ACTIVE, $saved_league_team->get_profile_enum() );
    }

    public function test_tournament_entry_partner_switch_reuses_existing_team_for_new_partner(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MD' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $new_partner = $this->create_tournament_player( 30, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturnCallback( fn( $pid ) => 10 === (int) $pid ? $player : ( 30 === (int) $pid ? $new_partner : null ) );

        $old_player_team = new League_Player_Entry_DTO( 200, 800 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturnCallback( fn( $pid ) => 10 === (int) $pid ? $old_player_team : null );

        $this->team_repository->expects( $this->once() )->method( 'find_team_by_players' )->with( [ 10, 30 ] )->willReturn( 450 );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );

        $this->league_team_repository->expects( $this->once() )->method( 'delete' )->with( 800 )->willReturn( true );
        $this->team_repository->expects( $this->never() )->method( 'save' );
        $this->team_repository->expects( $this->never() )->method( 'save_team_players' );

        $saved_league_team = null;
        $this->league_team_repository->expects( $this->once() )->method( 'save' )->willReturnCallback(
            function ( $lt ) use ( &$saved_league_team ) {
                if ( $lt instanceof League_Team ) {
                      $saved_league_team = $lt;
                }
                return 1;
            }
        );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'  => '10',
                'event'     => [ 10 ],
                'partnerId' => [ 10 => '30' ],
                'partner'   => [ 10 => 'Partner 30' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertInstanceOf( League_Team::class, $saved_league_team );
        $this->assertSame( 450, $saved_league_team->get_team_id() );
        $this->assertSame( 10, $saved_league_team->get_captain() );
        $this->assertSame( '2026', $saved_league_team->get_season() );
        $this->assertSame( Team_Profile::ACTIVE, $saved_league_team->get_profile_enum() );
    }

    public function test_tournament_entry_resubmitting_same_partner_retains_league_team_without_creating_teams(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MD' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $partner = $this->create_tournament_player( 20, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturnCallback( fn( $pid ) => 10 === (int) $pid ? $player : ( 20 === (int) $pid ? $partner : null ) );

        $existing_team = new League_Player_Entry_DTO( 200, 800 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( $existing_team );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );

        $this->team_repository->expects( $this->never() )->method( 'find_team_by_players' );
        $this->league_team_repository->expects( $this->never() )->method( 'delete' );
        $this->team_repository->expects( $this->never() )->method( 'save' );
        $this->team_repository->expects( $this->never() )->method( 'save_team_players' );
        $this->league_team_repository->expects( $this->never() )->method( 'save' );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'  => '10',
                'event'     => [ 10 ],
                'partnerId' => [ 10 => '20' ],
                'partner'   => [ 10 => 'Partner 20' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertSame( 3, $result->status );
    }

    public function test_tournament_entry_returns_error_and_does_not_save_league_team_when_team_creation_fails(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->expects( $this->once() )->method( 'find_team_by_players' )->with( [ 10 ] )->willReturn( null );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );

        // Team save fails, returning 0
        $this->team_repository->expects( $this->once() )->method( 'save_with_players' )->willReturn( false );
        $this->league_team_repository->expects( $this->never() )->method( 'save' );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId' => '10',
                'event'    => [ 10 ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'entry_error', array_keys( $result->errors ) );
        $this->assertSame( 500, $result->getCode() );
        $this->assertSame( 500, $result->getCode() );
    }

    public function test_tournament_entry_partner_switch_failure_does_not_delete_existing_league_team_or_save_new_league_team(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 20, 'MD' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $new_partner = $this->create_tournament_player( 30, 'M', 1992 );
        $this->player_service->method( 'get_player' )->willReturnMap(
            [
                [ 10, $player ],
                [ 30, $new_partner ],
            ]
        );

        // Existing entry with partner 20 (team 200, league_team 800)
        $existing_league_team = new League_Player_Entry_DTO( 200, 800 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturnCallback(
            fn( $pid, $lid, $season ) => 10 === (int) $pid ? $existing_league_team : null // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
        );

        $this->team_repository->expects( $this->once() )
            ->method( 'find_team_by_players' )
            ->with( [ 10, 30 ] )
            ->willReturn( null );

        // Team save fails, returning 0
        $this->team_repository->expects( $this->once() )->method( 'save_with_players' )->willReturn( false );

        // Crucial assertions: old league team must NOT be deleted, no new league team saved, no financials/entry saved
        $this->league_team_repository->expects( $this->never() )->method( 'delete' );
        $this->league_team_repository->expects( $this->never() )->method( 'save' );
        $this->tournament_entry_repository->expects( $this->never() )->method( 'save' );
        $this->finance_service->expects( $this->never() )->method( 'add_player_invoice_for_tournament' );
        $this->player_service->expects( $this->never() )->method( 'handle_tournament_entry_personal_information' );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'   => '10',
                'event'      => [ 20 ],
                'partnerId'  => [ 20 => '30' ],
                'partner'    => [ 20 => 'New Partner' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'entry_error', array_keys( $result->errors ) );
        $this->assertSame( 500, $result->getCode() );
        $this->assertSame( 500, $result->getCode() );
    }

    public function test_tournament_entry_multi_event_second_team_creation_failure_does_not_persist_first_event_or_withdrawals(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MS' );
        $event20 = $this->create_tournament_event( 20, 'MD' );
        $event30 = $this->create_tournament_event( 30, 'XD' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10, $event20, $event30 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnMap(
            [
                [ 10, $event10 ],
                [ 20, $event20 ],
                [ 30, $event30 ],
            ]
        );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $partner = $this->create_tournament_player( 20, 'M', 1992 );
        $this->player_service->method( 'get_player' )->willReturnMap(
            [
                [ 10, $player ],
                [ 20, $partner ],
            ]
        );

        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )->willReturn( [ $this->createMock( \Racketmanager\Domain\Competition\League_Team::class ) ] );
        $this->player_service->expects( $this->never() )->method( 'handle_tournament_entry_personal_information' );

        $this->team_repository->method( 'find_team_by_players' )->willReturnMap(
            [
                [ [ 10 ], null ],
                [ [ 10, 20 ], null ],
            ]
        );

        // Event 10 succeeds creating team 501, Event 20 fails returning 0
        $this->team_repository->expects( $this->exactly( 2 ) )
            ->method( 'save_with_players' )
            ->willReturnOnConsecutiveCalls( 501, false );

        // Crucial assertions: NO league team saves (not for event 10, not for missed event 30 withdrawal)
        $this->league_team_repository->expects( $this->never() )->method( 'save' );
        $this->league_team_repository->expects( $this->never() )->method( 'delete' );
        $this->tournament_entry_repository->expects( $this->never() )->method( 'save' );
        $this->finance_service->expects( $this->never() )->method( 'add_player_invoice_for_tournament' );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '10,20,30',
                'event'            => [ 10, 20 ],
                'partnerId'        => [ 20 => '20' ],
                'partner'          => [ 20 => 'Partner 20' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'entry_error', array_keys( $result->errors ) );
        $this->assertSame( 500, $result->getCode() );
        $this->assertSame( 500, $result->getCode() );
    }

    public function test_tournament_entry_multi_event_success_with_singles_and_partner_switch(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MS' );
        $event10->set_primary_league( 100 );
        $event20 = $this->create_tournament_event( 20, 'MD' );
        $event20->set_primary_league( 200 );

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10, $event20 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnMap(
            [
                [ 10, $event10 ],
                [ 20, $event20 ],
            ]
        );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $new_partner = $this->create_tournament_player( 30, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturnMap(
            [
                [ 10, $player ],
                [ 30, $new_partner ],
            ]
        );

        $old_player_team = new League_Player_Entry_DTO( 200, 800 );
        $this->league_team_repository->method( 'player_already_entered_league' )
            ->willReturnCallback(
                function ( $pid, $lid, $season ) use ( $old_player_team ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
                    if ( 10 === (int) $pid && 200 === (int) $lid ) {
                          return $old_player_team;
                    }
                    return null;
                }
            );

        // Preflight: event 10 (MS) creates new team 501; event 20 (MD) reuses existing team 450
        $this->team_repository->method( 'find_team_by_players' )->willReturnMap(
            [
                [ [ 10 ], null ],
                [ [ 10, 30 ], 450 ],
            ]
        );
        $this->team_repository->expects( $this->once() )->method( 'save_with_players' )->with( $this->isInstanceOf( Team::class ), [ 10 ] )->willReturn( 501 );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 25.0 );

        $operations = [];
        $saved_league_teams = [];

        $this->league_team_repository->expects( $this->once() )
            ->method( 'delete' )
            ->with( 800 )
            ->willReturnCallback(
                function ( $id ) use ( &$operations ) {
                    $operations[] = [
                        'type' => 'delete',
                        'id'   => $id,
                    ];
                    return true;
                }
            );

        $this->league_team_repository->expects( $this->exactly( 2 ) )
            ->method( 'save' )
            ->willReturnCallback(
                function ( $lt ) use ( &$operations, &$saved_league_teams ) {
                    if ( $lt instanceof League_Team ) {
                          $saved_league_teams[] = $lt;
                          $operations[] = [
                              'type'      => 'save_league_team',
                              'team_id'   => $lt->get_team_id(),
                              'league_id' => $lt->get_league_id(),
                          ];
                    }
                    return 1;
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'  => '10',
                'event'     => [ 10, 20 ],
                'partnerId' => [ 20 => '30' ],
                'partner'   => [ 20 => 'Partner 30' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );

        // Verify league team saves
        $this->assertCount( 2, $saved_league_teams );
        $this->assertSame( 501, $saved_league_teams[0]->get_team_id() );
        $this->assertSame( 100, $saved_league_teams[0]->get_league_id() );
        $this->assertSame( '2026', $saved_league_teams[0]->get_season() );
        $this->assertSame( 10, $saved_league_teams[0]->get_captain() );
        $this->assertSame( Team_Profile::ACTIVE, $saved_league_teams[0]->get_profile_enum() );

        $this->assertSame( 450, $saved_league_teams[1]->get_team_id() );
        $this->assertSame( 200, $saved_league_teams[1]->get_league_id() );
        $this->assertSame( '2026', $saved_league_teams[1]->get_season() );
        $this->assertSame( 10, $saved_league_teams[1]->get_captain() );
        $this->assertSame( Team_Profile::ACTIVE, $saved_league_teams[1]->get_profile_enum() );

        // Verify delete(800) occurred before the second league team save
        $this->assertCount( 3, $operations );
        $this->assertSame(
            [
                'type'      => 'save_league_team',
                'team_id'   => 501,
                'league_id' => 100,
            ],
            $operations[0]
        );
        $this->assertSame(
            [
                'type' => 'delete',
                'id'   => 800,
            ],
            $operations[1]
        );
        $this->assertSame(
            [
                'type'      => 'save_league_team',
                'team_id'   => 450,
                'league_id' => 200,
            ],
            $operations[2]
        );
    }

    public function test_add_team_with_players_builds_team_and_delegates_to_save_with_players(): void {
        $player1 = $this->create_tournament_player( 10, 'M', 1990 );
        $player2 = $this->create_tournament_player( 20, 'M', 1992 );

        $saved_team = null;
        $this->team_repository->expects( $this->once() )
            ->method( 'save_with_players' )
            ->with( $this->isInstanceOf( Team::class ), [ 10, 20 ] )
            ->willReturnCallback(
                function ( Team $team ) use ( &$saved_team ) {
                    $saved_team = $team;
                    return 777;
                }
            );
        $this->team_repository->expects( $this->never() )->method( 'save' );
        $this->team_repository->expects( $this->never() )->method( 'save_team_players' );

        $result = $this->service->add_team_with_players( [ $player1, $player2 ], 'MD' );

        $this->assertSame( 777, $result );
        $this->assertInstanceOf( Team::class, $saved_team );
        $this->assertNull( $saved_team->get_id() );
        $this->assertSame( 'Player 10 / Player 20', $saved_team->get_name() );
        $this->assertSame( 'MD', $saved_team->get_type() );
        $this->assertSame( 'P', $saved_team->get_team_type() );
    }

    public function test_add_team_with_players_single_player_uses_player_name_as_team_name(): void {
        $player = $this->create_tournament_player( 10, 'M', 1990 );

        $this->team_repository->expects( $this->once() )
            ->method( 'save_with_players' )
            ->with(
                $this->callback( fn( Team $team ) => 'Player 10' === $team->get_name() && 'MS' === $team->get_type() && 'P' === $team->get_team_type() ),
                [ 10 ]
            )
            ->willReturn( 501 );

        $this->assertSame( 501, $this->service->add_team_with_players( [ $player ], 'MS' ) );
    }

    public function test_add_team_with_players_returns_false_when_repository_rolls_back(): void {
        $player = $this->create_tournament_player( 10, 'M', 1990 );

        $this->team_repository->expects( $this->once() )->method( 'save_with_players' )->willReturn( false );

        $this->assertFalse( $this->service->add_team_with_players( [ $player ], 'MS' ) );
    }

    public function test_tournament_entry_partial_payment_calculates_remaining_balance_and_assigns_fee_and_invoice_dto(): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MS' );
        $event20 = $this->create_tournament_event( 20, 'OS', null, 0 );

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10, $event20 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnMap(
            [
                [ 10, $event10 ],
                [ 20, $event20 ],
            ]
        );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );

        // Fees: Event fee = 10.0, Competition fee = 5.0. 2 events entered => fee = 25.0
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        // Player previously paid 10.0 -> remaining balance due is 15.0
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 10.0 );

        /** @var Tournament_Invoice_Details_DTO|null $captured_invoice */
        $captured_invoice = null;
        $this->finance_service->expects( $this->once() )
            ->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->with( 10, $tournament );
        $this->finance_service->expects( $this->once() )
            ->method( 'add_player_invoice_for_tournament' )
            ->with(
                $tournament,
                $this->callback(
                    function ( $invoice ) use ( &$captured_invoice ) {
                        $captured_invoice = $invoice;
                        return true;
                    }
                )
            );

        /** @var Tournament_Entry|null $captured_entry */
        $captured_entry = null;
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( null );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function ( $entry ) use ( &$captured_entry ) {
                    $captured_entry = $entry;
                    return 1;
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '10,20',
                'event'            => [ '10', '20' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertSame( 1, $result->status );
        $this->assertTrue( $result->payment_required );
        $this->assertSame( '/entry-form/summer-tournament-tournament/payment/', $result->return_link );
        $this->assertSame( 'Tournament entered and payment outstanding', $result->message );
        $this->assertSame( 'success', $result->message_type );

        // Invoice DTO assertions
        $this->assertInstanceOf( Tournament_Invoice_Details_DTO::class, $captured_invoice );
        $this->assertSame( 10, $captured_invoice->id );
        $this->assertSame( 'Player 10', $captured_invoice->name );
        $this->assertSame( 2, $captured_invoice->num_teams );
        $this->assertSame( 20.0, $captured_invoice->fee_events );
        $this->assertSame( 5.0, $captured_invoice->fee_competition );
        $this->assertSame( 25.0, $captured_invoice->fee );
        $this->assertSame( 10.0, $captured_invoice->paid );
        $this->assertSame( 15.0, $captured_invoice->total );

        // Tournament_Entry assertions
        $this->assertInstanceOf( Tournament_Entry::class, $captured_entry );
        $this->assertSame( 1, $captured_entry->get_tournament_id() );
        $this->assertSame( 10, $captured_entry->get_player_id() );
        $this->assertSame( 15, $captured_entry->get_fee() );
        $this->assertSame( 2, $captured_entry->get_status() );
        $this->assertSame( 1, $captured_entry->get_club_id() );
    }

    public function test_tournament_entry_partial_payment_for_club_entry_assigns_status_2_and_invoice_dto(): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MS' );

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event10 );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );

        // Fee: Event fee = 10.0, Competition fee = 5.0 => total fee = 15.0
        // Paid = 5.0 => remaining balance due = 10.0
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 5.0 );

        /** @var Tournament_Invoice_Details_DTO|null $captured_invoice */
        $captured_invoice = null;
        $this->finance_service->expects( $this->once() )
            ->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->with( 10, $tournament );
        $this->finance_service->expects( $this->once() )
            ->method( 'add_player_invoice_for_tournament' )
            ->with(
                $tournament,
                $this->callback(
                    function ( $invoice ) use ( &$captured_invoice ) {
                        $captured_invoice = $invoice;
                        return true;
                    }
                )
            );

        /** @var Tournament_Entry|null $captured_entry */
        $captured_entry = null;
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( null );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function ( $entry ) use ( &$captured_entry ) {
                    $captured_entry = $entry;
                    return 1;
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'clubId'           => '1',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertSame( 1, $result->status );
        $this->assertTrue( $result->payment_required );
        $this->assertSame( '/entry-form/summer-tournament-tournament/payment/', $result->return_link );
        $this->assertSame( 'Tournament entered and payment outstanding', $result->message );
        $this->assertSame( 'success', $result->message_type );

        $this->assertInstanceOf( Tournament_Invoice_Details_DTO::class, $captured_invoice );
        $this->assertSame( 10.0, $captured_invoice->total );

        $this->assertInstanceOf( Tournament_Entry::class, $captured_entry );
        $this->assertSame( 2, $captured_entry->get_status() );
        $this->assertSame( 1, $captured_entry->get_club_id() );
        $this->assertSame( 10, $captured_entry->get_fee() );
    }

    public function test_tournament_entry_partial_payment_by_other_user_sets_status_4(): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 999; // User submitting is not player 10

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MS' );

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event10 );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );

        // Fee = 15.0, paid = 5.0 -> balance due = 10.0
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 5.0 );

        $this->finance_service->expects( $this->once() )->method( 'cancel_player_invoices_after_cancelling_intents' );
        $this->finance_service->expects( $this->never() )->method( 'cancel_player_invoices_by_tournament' );
        $this->finance_service->expects( $this->once() )->method( 'add_player_invoice_for_tournament' );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertSame( 4, $result->status );
        $this->assertFalse( $result->payment_required );
        $this->assertNull( $result->return_link );
        $this->assertSame( 'Tournament entered and payment outstanding for player', $result->message );
        $this->assertSame( 'success', $result->message_type );
    }

    public function test_tournament_entry_full_payment_sets_zero_balance_cancels_invoices_and_no_new_invoice(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MS' );

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event10 );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );

        // Fee = 15.0, paid = 15.0 -> balance due = 0.0
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );

        $this->finance_service->expects( $this->once() )
            ->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->with( 10, $tournament );
        $this->finance_service->expects( $this->never() )
            ->method( 'add_player_invoice_for_tournament' );

        /** @var Tournament_Entry|null $captured_entry */
        $captured_entry = null;
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( null );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function ( $entry ) use ( &$captured_entry ) {
                    $captured_entry = $entry;
                    return 1;
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertSame( 0, $result->status );
        $this->assertFalse( $result->payment_required );
        $this->assertNull( $result->return_link );
        $this->assertSame( 'Tournament entry complete', $result->message );
        $this->assertSame( 'success', $result->message_type );

        $this->assertInstanceOf( Tournament_Entry::class, $captured_entry );
        $this->assertSame( 0, $captured_entry->get_fee() );
        $this->assertSame( 2, $captured_entry->get_status() );
        $this->assertSame( 1, $captured_entry->get_club_id() );
    }

    public function test_tournament_entry_assigns_status_2_when_club_id_provided(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MS' );

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event10 );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );

        /** @var Tournament_Entry|null $captured_entry */
        $captured_entry = null;
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( null );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function ( $entry ) use ( &$captured_entry ) {
                    $captured_entry = $entry;
                    return 1;
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'clubId'           => '1',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertInstanceOf( Tournament_Entry::class, $captured_entry );
        $this->assertSame( 2, $captured_entry->get_status() );
        $this->assertSame( 1, $captured_entry->get_club_id() );
        $this->assertSame( 0, $captured_entry->get_fee() );
    }

    public function test_tournament_entry_rejects_missing_or_empty_club_with_400(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $dto_empty = $this->create_tournament_entry_request(
            [
                'clubId' => '',
            ]
        );

        $result_empty = $this->call_service( $this->service, 'request_tournament_entry', $dto_empty );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result_empty );
        $this->assertContains( 'clubId', array_keys( $result_empty->errors ) );
        $this->assertSame( 400, [ 'status' => $result_empty->getCode() ]['status'] ?? null );
        $this->assertContains( 'club_membership_required', $result_empty->messages );

        $dto_zero = $this->create_tournament_entry_request(
            [
                'clubId' => '0',
            ]
        );

        $result_zero = $this->call_service( $this->service, 'request_tournament_entry', $dto_zero );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result_zero );
        $this->assertContains( 'clubId', array_keys( $result_zero->errors ) );
        $this->assertSame( 400, [ 'status' => $result_zero->getCode() ]['status'] ?? null );
        $this->assertContains( 'club_membership_required', $result_zero->messages );
    }

    public function test_tournament_entry_updates_existing_entry_status_and_fee_for_club(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MS' );

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event10 );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 5.0 );

        $existing_entry = Tournament_Entry::from_object(
            (object) [
                'id'            => 123,
                'tournament_id' => 1,
                'player_id'     => 10,
                'status'        => 0,
                'fee'           => 0,
                'club_id'       => null,
            ]
        );

        /** @var Tournament_Entry|null $captured_entry */
        $captured_entry = null;
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $existing_entry );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function ( $entry ) use ( &$captured_entry ) {
                    $captured_entry = $entry;
                    return 1;
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'clubId'           => '1',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertInstanceOf( Tournament_Entry::class, $captured_entry );
        $this->assertSame( 123, $captured_entry->get_id() );
        $this->assertSame( 2, $captured_entry->get_status() );
        $this->assertSame( 1, $captured_entry->get_club_id() );
        $this->assertSame( 10, $captured_entry->get_fee() );
    }

    public function test_tournament_entry_marks_unselected_prior_events_as_withdrawn(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MS' );
        $event20 = $this->create_tournament_event( 20, 'MD' );

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10, $event20 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnMap(
            [
                [ 10, $event10 ],
                [ 20, $event20 ],
            ]
        );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.0 );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 100 );

        $prior_league_team = new League_Team();
        $prior_league_team->set_id( 333 );
        $prior_league_team->set_team_id( 50 );
        $prior_league_team->set_league_id( 1020 );
        $prior_league_team->set_season( 2026 );
        $prior_league_team->set_captain( 10 );
        $prior_league_team->set_entered_state( Team_Profile::ACTIVE );

        $this->league_team_repository->expects( $this->once() )
            ->method( 'find_player_teams_by_player_for_events' )
            ->with( 10, [ 20 ], '2026' )
            ->willReturn( [ $prior_league_team ] );

        $saved_league_teams = [];
        $this->league_team_repository->expects( $this->exactly( 2 ) )
            ->method( 'save' )
            ->willReturnCallback(
                function ( $lt ) use ( &$saved_league_teams ) {
                    $saved_league_teams[] = $lt;
                    return 1;
                }
            );

        $this->player_service->expects( $this->once() )
            ->method( 'save_opt_in' )
            ->with( 10, '1' );

        // Player enters only event 10, omitting event 20
        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '10,20',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );

        // Verify that prior_league_team was transitioned to WITHDRAWN
        $this->assertSame( Team_Profile::WITHDRAWN, $prior_league_team->get_profile_enum() );

        // First save was the withdrawal, second save was the new league team for event 10
        $this->assertSame( $prior_league_team, $saved_league_teams[0] );
        $this->assertSame( Team_Profile::ACTIVE, $saved_league_teams[1]->get_profile_enum() );
        $this->assertSame( 100, $saved_league_teams[1]->get_team_id() );
        $this->assertSame( 1010, $saved_league_teams[1]->get_league_id() );
        $this->assertSame( '2026', $saved_league_teams[1]->get_season() );
        $this->assertSame( 10, $saved_league_teams[1]->get_captain() );
    }

    public function test_tournament_entry_updates_existing_entry_when_changing_club(): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MS' );

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event10 );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 5.0 );

        $existing_entry = Tournament_Entry::from_object(
            (object) [
                'id'            => 123,
                'tournament_id' => 1,
                'player_id'     => 10,
                'status'        => 2,
                'fee'           => 50,
                'club_id'       => 5,
            ]
        );

        /** @var Tournament_Entry|null $captured_entry */
        $captured_entry = null;
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $existing_entry );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function ( $entry ) use ( &$captured_entry ) {
                    $captured_entry = $entry;
                    return 1;
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'clubId'           => '1',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertSame( 1, $result->status );

        $this->assertInstanceOf( Tournament_Entry::class, $captured_entry );
        $this->assertSame( 123, $captured_entry->id );
        $this->assertSame( 2, $captured_entry->get_status() );
        $this->assertSame( 1, $captured_entry->get_club_id() );
        $this->assertSame( 10, $captured_entry->get_fee() );
    }

    public function test_tournament_entry_overpayment_calculates_negative_balance_sets_status_2_refund_outstanding(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MS' );

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event10 );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );

        // Fees: Event fee = 10.0, Competition fee = 5.0 => total fee = 15.0
        // Paid total = 25.0 => total balance due = -10.0 (refund outstanding)
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 25.0 );

        /** @var Tournament_Invoice_Details_DTO|null $captured_invoice */
        $captured_invoice = null;
        $this->finance_service->expects( $this->once() )
            ->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->with( 10, $tournament );
        $this->finance_service->expects( $this->once() )
            ->method( 'add_player_invoice_for_tournament' )
            ->with(
                $tournament,
                $this->callback(
                    function ( $invoice ) use ( &$captured_invoice ) {
                        $captured_invoice = $invoice;
                        return true;
                    }
                )
            );

        /** @var Tournament_Entry|null $captured_entry */
        $captured_entry = null;
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( null );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function ( $entry ) use ( &$captured_entry ) {
                    $captured_entry = $entry;
                    return 1;
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertSame( 2, $result->status );
        $this->assertFalse( $result->payment_required );
        $this->assertNull( $result->return_link );
        $this->assertSame( 'Tournament entry complete and refund outstanding', $result->message );
        $this->assertSame( 'warning', $result->message_type );

        $this->assertInstanceOf( Tournament_Invoice_Details_DTO::class, $captured_invoice );
        $this->assertSame( -10.0, $captured_invoice->total );

        $this->assertInstanceOf( Tournament_Entry::class, $captured_entry );
        $this->assertSame( -10, $captured_entry->get_fee() );
    }

    public function test_request_tournament_entry_first_time_singles_resolves_primary_league_from_fallback_and_saves_league_team(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        // Event with primary_league not set (0), exercising Event::get_primary_league_id() lazy query fallback
        $event = $this->create_tournament_event( 15, 'MS' );
        $event->set_primary_league( 0 );
        $event->set_settings( [] );
        $event->set_league_index( [] );

        $this->event_repository->method( 'query_leagues' )
            ->willReturn( [ (object) [ 'id' => 2050 ] ] );

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 0.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 10.0 );

        /** @var League_Team|null $captured_league_team */
        $captured_league_team = null;
        $this->league_team_repository->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function ( $lt ) use ( &$captured_league_team ) {
                    $captured_league_team = $lt;
                    return 1;
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '15',
                'event'            => [ '15' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertSame( 0, $result->status );
        $this->assertSame( 'Tournament entry complete', $result->message );
        $this->assertInstanceOf( League_Team::class, $captured_league_team );
        $this->assertSame( 2050, $captured_league_team->get_league_id() );
        $this->assertSame( 500, $captured_league_team->get_team_id() );
        $this->assertSame( '2026', $captured_league_team->get_season() );
        $this->assertSame( 10, $captured_league_team->get_captain() );
        $this->assertSame( Team_Profile::ACTIVE, $captured_league_team->get_profile_enum() );
    }

    public function test_request_tournament_entry_adding_singles_to_existing_doubles_partner_entry_resolves_primary_league_and_saves_singles_team(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );

        // Singles event 15 has unset primary_league (0), falls back to repository query returning league 2050
        $singles_event = $this->create_tournament_event( 15, 'MS' );
        $singles_event->set_primary_league( 0 );
        $singles_event->set_settings( [] );
        $singles_event->set_league_index( [] );

        // Doubles event 16 has primary_league 3050
        $doubles_event = $this->create_tournament_event( 16, 'MD' );
        $doubles_event->set_primary_league( 3050 );
        $doubles_event->set_league_index( [ 3050 => '1' ] );

        $this->event_repository->method( 'query_leagues' )
            ->willReturnCallback(
                function ( $event_id ) {
                    if ( 15 === (int) $event_id ) {
                          return [ (object) [ 'id' => 2050 ] ];
                    }
                    if ( 16 === (int) $event_id ) {
                        return [ (object) [ 'id' => 3050 ] ];
                    }
                    return [];
                }
            );

        $this->tournament_service->method( 'get_events_for_tournament' )
            ->willReturn( [ $singles_event, $doubles_event ] );
        $this->competition_service->method( 'get_event_by_id' )
            ->willReturnCallback( fn( $id ) => 15 === (int) $id ? $singles_event : ( 16 === (int) $id ? $doubles_event : null ) );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $partner = $this->create_tournament_player( 20, 'M', 1992 );
        $this->player_service->method( 'get_player' )
            ->willReturnCallback( fn( $pid ) => 10 === (int) $pid ? $player : ( 20 === (int) $pid ? $partner : null ) );

        // Player 10 and Partner 20 are already entered in doubles event 16 (league 3050, team 999, league_team 888)
        // Player 10 is NOT yet entered in singles event 15 (league 2050)
        $existing_doubles_team = new League_Player_Entry_DTO( 999, 888 );
        $this->league_team_repository->method( 'player_already_entered_league' )
            ->willReturnCallback(
                function ( $pid, $lid, $season ) use ( $existing_doubles_team ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
                    if ( 3050 === (int) $lid && in_array( (int) $pid, [ 10, 20 ], true ) ) {
                          return $existing_doubles_team;
                    }
                    return null;
                }
            );

        $this->team_repository->method( 'find_team_by_players' )
            ->willReturnCallback(
                function ( array $players ) {
                    if ( 1 === count( $players ) && 10 === (int) $players[0] ) {
                          return 500; // existing single-player team
                    }
                    if ( count( $players ) === 2 ) {
                        return 999; // existing doubles team
                    }
                    return null;
                }
            );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 0.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 20.0 );

        /** @var League_Team|null $captured_singles_league_team */
        $captured_singles_league_team = null;
        $this->league_team_repository->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function ( $lt ) use ( &$captured_singles_league_team ) {
                    $captured_singles_league_team = $lt;
                    return 1;
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '15,16',
                'event'            => [ '15', '16' ],
                'partnerId'        => [ 16 => '20' ],
                'partner'          => [ 16 => 'Partner 20' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertSame( 0, $result->status );
        $this->assertSame( 'Tournament entry complete', $result->message );
        $this->assertSame( 'success', $result->message_type );

        $this->assertInstanceOf( League_Team::class, $captured_singles_league_team );
        $this->assertSame( 2050, $captured_singles_league_team->get_league_id() );
        $this->assertSame( 500, $captured_singles_league_team->get_team_id() );
        $this->assertSame( '2026', $captured_singles_league_team->get_season() );
        $this->assertSame( 10, $captured_singles_league_team->get_captain() );
        $this->assertSame( Team_Profile::ACTIVE, $captured_singles_league_team->get_profile_enum() );
    }

    public function test_request_tournament_entry_returns_error_when_event_has_no_primary_league(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        // Event with no primary league and query_leagues returning empty
        $event = $this->create_tournament_event( 16, 'MS' );
        $event->set_primary_league( 0 );
        $event->set_settings( [] );

        $this->event_query_service = $this->createMock( Event_Query_Service::class );
        $this->event_query_service->expects( $this->once() )
            ->method( 'get_primary_league_id' )
            ->with( $event )
            ->willReturn( null );
        $this->service = $this->create_competition_entry_service();

        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '16',
                'event'            => [ '16' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'event', array_keys( $result->errors ) );
        $this->assertContains( 'No league configured for event', $result->messages );
    }

    public function test_validate_tournament_partner_resolves_primary_league_and_validates_partner(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 20, 'MD' );
        $event->set_primary_league( 0 );
        $event->set_settings( [] );

        $this->event_query_service = $this->createMock( Event_Query_Service::class );
        $this->event_query_service->expects( $this->once() )
            ->method( 'get_primary_league_id' )
            ->with( $event )
            ->willReturn( 3050 );
        $this->service = $this->create_competition_entry_service();

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $partner = $this->create_tournament_player( 20, 'M', 1992 );
        $this->player_service->method( 'get_player' )->willReturn( $partner );

        // Partner is already in a different team in league 3050
        $partner_team = new League_Player_Entry_DTO( 999, 777 );
        $this->league_team_repository->expects( $this->exactly( 2 ) )
            ->method( 'player_already_entered_league' )
            ->willReturnCallback(
                function ( $pid, $lid, $season ) use ( $partner_team ) {
                    $this->assertSame( 3050, $lid );
                    $this->assertSame( 2026, $season );
                    if ( 20 === $pid ) {
                          return $partner_team;
                    }
                    return null;
                }
            );

        $partner_request = Tournament_Request_Factory::partner(
            [
                'playerId'     => 10,
                'partnerId'    => 20,
                'tournamentId' => 1,
                'eventId'      => 20,
            ]
        );

        $result = $this->call_service( $this->service, 'validate_tournament_partner', $partner_request, true );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'Partner is in another team in this event', $result->messages );
    }

    public function test_validate_tournament_partner_returns_error_when_event_has_no_primary_league(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 21, 'MD' );
        $event->set_primary_league( 0 );
        $event->set_settings( [] );

        $this->event_repository->method( 'query_leagues' )
            ->willReturn( [] );

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $partner = $this->create_tournament_player( 20, 'M', 1992 );
        $this->player_service->method( 'get_player' )->willReturn( $partner );

        $partner_request = Tournament_Request_Factory::partner(
            [
                'playerId'     => 10,
                'partnerId'    => 20,
                'tournamentId' => 1,
                'eventId'      => 21,
            ]
        );

        $result = $this->call_service( $this->service, 'validate_tournament_partner', $partner_request, true );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'No league configured for event', $result->messages );
    }

    public function test_request_cup_entry_returns_error_when_event_has_no_primary_league(): void {
        $competition = $this->create_competition();
        $competition->set_is_open( true );
        $this->competition_to_return = $competition;

        $event = $this->create_tournament_event( 30, 'MD' );
        $event->set_primary_league( 0 );
        $event->set_settings( [] );

        $this->event_repository->method( 'query_leagues' )
            ->willReturn( [] );

        $competition->set_events( [ 30 => $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $request = (object) [
            'competition_id' => 1,
            'season'         => '2026',
            'club_id'        => 5,
            'events_entered' => [
                30 => (object) [
                    'team_id'    => 100,
                    'captain_id' => 10,
                    'captain'    => 'John Doe',
                    'phone'      => '01234567890',
                    'email'      => 'john@test.local',
                    'match_day'  => 1,
                    'match_time' => '19:00',
                ],
            ],
            'acceptance'     => true,
            'comments'       => '',
        ];

        $team = new Team();
        $team->set_id( 100 );
        $team->set_club_id( 5 );
        $team->set_type( 'MD' );
        $team->set_name( 'Test Team' );
        $this->team_repository->method( 'find_by_id' )->willReturn( $team );

        $result = $this->call_service( $this->service, 'request_cup_entry', $request );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'event-30', array_keys( $result->errors ) );
        $this->assertContains( 'No league configured for event', $result->messages );
    }

    public function test_cup_entry_valid_throws_exception_when_no_league_configured_and_no_existing_teams(): void {
        $club_id = 1;
        $club = new Club();
        $club->set_id( $club_id );

        $club_entry = (object) [
            'season' => '2026',
            'events' => [
                (object) [
                    'id'   => 50,
                    'name' => 'Cup Event',
                    'team' => (object) [
                        'id'         => 100,
                        'league_id'  => 0,
                        'captain_id' => 10,
                        'captain'    => 'John Doe',
                        'telephone'  => '01234567890',
                        'email'      => 'john@test.local',
                        'match_day'  => 1,
                        'match_time' => '19:00',
                        'team_name'  => 'Test Team',
                    ],
                ],
            ],
        ];

        $this->club_repository->method( 'find_by_id' )->willReturn( $club );
        $this->league_team_repository->method( 'find_by_event_id' )->willReturn( [] );

        $this->expectException( League_Not_Found_Exception::class );
        $this->league_team_repository->expects( $this->never() )->method( 'save' );

        $this->service->cup_entry_valid( $club_id, $club_entry );
    }

    public function test_notify_team_entry_open_sends_email_with_formatted_dates_for_league_competition(): void {
        $this->option_service->method( 'get_date_format' )->willReturn( 'd/m/Y' );

        $captured_mails = [];
        $fake_mailer = new class( $captured_mails ) implements Mailer_Interface {
            public function __construct( private array &$captured_mails ) {}
            public function send( string|array|null $to, ?string $subject, ?string $message, string|array|null $headers = '', ?array $attachments = [] ): bool {
                $this->captured_mails[] = [
                    'to'      => $to,
                    'subject' => $subject,
                    'message' => $message,
                    'headers' => $headers,
                ];
                return true;
            }
        };

        $this->event_query_service = $this->createMock( Event_Query_Service::class );
        $service = new Competition_Entry_Service(
            view_renderer: $this->view_renderer,
            club_repository: $this->club_repository,
            league_repository: $this->createStub( League_Repository::class ),
            league_team_repository: $this->league_team_repository,
            team_repository: $this->team_repository,
            tournament_repository: $this->tournament_repository,
            tournament_entry_repository: $this->tournament_entry_repository,
            club_service: $this->club_service,
            club_command_service: $this->club_service,
            competition_service: $this->competition_service,
            finance_service: $this->finance_service,
            player_service: $this->player_service,
            tournament_service: $this->tournament_service,
            event_dispatcher: $this->event_dispatcher,
            event_query_service: $this->event_query_service,
            mailer: $fake_mailer,
            option_service: $this->option_service,
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ),
            transactions: new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager(),
            player_repository: $this->createStub( Player_Repository_Interface::class ),
            event_repository: $this->createStub( Event_Repository_Interface::class ),
            fixture_repository: $this->createMock( \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class ),
            team_fixture_lock: $this->createMock( \Racketmanager\Domain\Fixture\Ports\Team_Fixture_Lock_Interface::class ),
            logger: $this->createStub( \Racketmanager\Application\Ports\Logger_Interface::class )
        );

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Summer League',
            type: Competition_Type::LEAGUE,
            seasons: Competition_Test_Factory::season_map(
                '2026',
                [
                    'date_closing' => '2026-04-15 00:00:00',
                    'date_start'   => '2026-05-01 00:00:00',
                    'date_end'     => '2026-08-31 00:00:00',
                    'venue'        => null,
                ]
            )
        );
        $this->competition_to_return = $competition;

        $this->competition_service->method( 'is_season_valid_for_competition' )
            ->willReturn(
                [
                    'name'         => '2026',
                    'date_closing' => '2026-04-15 00:00:00',
                    'date_start'   => '2026-05-01 00:00:00',
                    'date_end'     => '2026-08-31 00:00:00',
                    'venue'        => null,
                ]
            );

        $event = $this->create_event( 10, 'MD' );
        $event->set_seasons( [ '2025' => [ 'name' => '2025' ], '2026' => [ 'name' => '2026' ] ] );
        $this->event_query_service->expects( $this->once() )->method( 'get_constitution' )
            ->with( $event, [ 'season' => 2026, 'count' => true ] )
            ->willReturn( 1 );
        $this->competition_service->method( 'get_events_for_competition' )
            ->willReturn( [ $event ] );
        $this->competition_service->method( 'get_leagues_for_event' )
            ->willReturn( [ (object) [ 'id' => 101 ] ] );

        $club = new Club();
        $club->set_id( 1 );
        $club->set_name( 'Leigh Tennis Club' );
        $club->set_shortcode( 'Leigh' );

        $this->club_repository->expects( $this->once() )->method( 'find_all' )->with( array( 'type' => false ) )->willReturn( [ $club ] );
        $this->option_service->method( 'get_confirmation_email' )->willReturn( 'league@test.local' );
        $this->option_service->method( 'get_site_name' )->willReturn( 'Test Tennis League' );
        $this->option_service->method( 'get_site_url' )->willReturn( 'https://example.com' );

        $secretary = Player_Test_Factory::create( id: 99, display_name: 'Alice Secretary', email: 'alice@test.local' );

        $this->player_service->method( 'get_match_secretary_details' )
            ->willReturn( $secretary );

        $view_renderer      = $this->create_view_renderer();
        $shortcodes         = $this->view_renderer;
        $warnings           = [];
        $shortcodes->method( 'render_to_string' )->willReturnCallback(
            function ( string $template, array $args ) use ( $view_renderer, &$warnings ): string {
                set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
                    static function ( int $errno, string $errstr, string $errfile, int $errline ) use ( &$warnings ): bool {
                        if ( ! ( error_reporting() & $errno ) ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting
                            return false;
                        }
                        $warnings[] = [ 'errno' => $errno, 'errstr' => $errstr, 'errfile' => $errfile, 'errline' => $errline ];
                        return true;
                    }
                );
                try {
                    return $view_renderer->render_to_string( $template, $args );
                } finally {
                    restore_error_handler();
                }
            }
        );

        $result = $service->notify_team_entry_open( 1, 2026 );

        $this->assertFalse( property_exists( $result, 'error' ) && $result->error );
        $this->assertSame( '1 match secretaries notified', $result->msg );
        $this->assertCount( 1, $captured_mails );

        $mail = $captured_mails[0];
        $this->assertSame( 'Alice Secretary <alice@test.local>', $mail['to'] );
        $this->assertSame( 'Test Tennis League - Summer League 2026 Entry Open - Leigh Tennis Club', $mail['subject'] );
        $this->assertSame( [], $warnings, 'Rendering competition-entry-open template via service must produce zero warnings' );

        $body = $mail['message'];
        $this->assertStringContainsString( 'The closing date for entries is 15/04/2026.', $body );
        $this->assertStringContainsString( 'The competition will run from 01/05/2026 until 31/08/2026.', $body );
        $this->assertStringContainsString( 'https://example.com', $body );
        $this->assertStringContainsString( 'Test Tennis League', $body );
        $this->assertStringContainsString( 'https://example.com/entry-form/summer-league/2026/leigh/', $body );
        $this->assertStringNotContainsString( 'Finals day will held at', $body );
    }

    public function test_notify_team_entry_open_falls_back_to_default_date_format_when_option_is_empty(): void {
        $this->option_service->method( 'get_date_format' )->willReturn( '' );

        $captured_mails = [];
        $fake_mailer = new class( $captured_mails ) implements Mailer_Interface {
            public function __construct( private array &$captured_mails ) {}
            public function send( string|array|null $to, ?string $subject, ?string $message, string|array|null $headers = '', ?array $attachments = [] ): bool {
                $this->captured_mails[] = [
                    'to'      => $to,
                    'subject' => $subject,
                    'message' => $message,
                    'headers' => $headers,
                ];
                return true;
            }
        };

        $this->event_query_service = $this->createMock( Event_Query_Service::class );
        $service = new Competition_Entry_Service(
            view_renderer: $this->view_renderer,
            club_repository: $this->club_repository,
            league_repository: $this->createStub( League_Repository::class ),
            league_team_repository: $this->league_team_repository,
            team_repository: $this->team_repository,
            tournament_repository: $this->tournament_repository,
            tournament_entry_repository: $this->tournament_entry_repository,
            club_service: $this->club_service,
            club_command_service: $this->club_service,
            competition_service: $this->competition_service,
            finance_service: $this->finance_service,
            player_service: $this->player_service,
            tournament_service: $this->tournament_service,
            event_dispatcher: $this->event_dispatcher,
            event_query_service: $this->event_query_service,
            mailer: $fake_mailer,
            option_service: $this->option_service,
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ),
            transactions: new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager(),
            player_repository: $this->createStub( Player_Repository_Interface::class ),
            event_repository: $this->createStub( Event_Repository_Interface::class ),
            fixture_repository: $this->createMock( \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class ),
            team_fixture_lock: $this->createMock( \Racketmanager\Domain\Fixture\Ports\Team_Fixture_Lock_Interface::class ),
            logger: $this->createStub( \Racketmanager\Application\Ports\Logger_Interface::class )
        );

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Summer League',
            type: Competition_Type::LEAGUE,
            seasons: Competition_Test_Factory::season_map(
                '2026',
                [
                    'date_closing' => '2026-04-15 00:00:00',
                    'date_start'   => '2026-05-01 00:00:00',
                    'date_end'     => '2026-08-31 00:00:00',
                    'venue'        => null,
                ]
            )
        );
        $this->competition_to_return = $competition;

        $this->competition_service->method( 'is_season_valid_for_competition' )
            ->willReturn(
                [
                    'name'         => '2026',
                    'date_closing' => '2026-04-15 00:00:00',
                    'date_start'   => '2026-05-01 00:00:00',
                    'date_end'     => '2026-08-31 00:00:00',
                    'venue'        => null,
                ]
            );

        $event = $this->create_event( 10, 'MD' );
        $event->set_seasons( [ '2025' => [ 'name' => '2025' ], '2026' => [ 'name' => '2026' ] ] );
        $this->event_query_service->expects( $this->once() )->method( 'get_constitution' )
            ->with( $event, [ 'season' => 2026, 'count' => true ] )
            ->willReturn( 1 );
        $this->competition_service->method( 'get_events_for_competition' )
            ->willReturn( [ $event ] );
        $this->competition_service->method( 'get_leagues_for_event' )
            ->willReturn( [ (object) [ 'id' => 101 ] ] );

        $club = new Club();
        $club->set_id( 1 );
        $club->set_name( 'Leigh Tennis Club' );
        $club->set_shortcode( 'Leigh' );

        $this->club_repository->expects( $this->once() )->method( 'find_all' )->with( array( 'type' => false ) )->willReturn( [ $club ] );
        $this->option_service->method( 'get_confirmation_email' )->willReturn( 'league@test.local' );
        $this->option_service->method( 'get_site_name' )->willReturn( 'Test Tennis League' );
        $this->option_service->method( 'get_site_url' )->willReturn( 'https://example.com' );

        $secretary = Player_Test_Factory::create( id: 99, display_name: 'Alice Secretary', email: 'alice@test.local' );

        $this->player_service->method( 'get_match_secretary_details' )
            ->willReturn( $secretary );

        $view_renderer      = $this->create_view_renderer();
        $shortcodes         = $this->view_renderer;
        $shortcodes->method( 'render_to_string' )->willReturnCallback(
            function ( string $template, array $args ) use ( $view_renderer ): string {
                return $view_renderer->render_to_string( $template, $args );
            }
        );

        $result = $service->notify_team_entry_open( 1, 2026 );

        $this->assertFalse( property_exists( $result, 'error' ) && $result->error );
        $this->assertCount( 1, $captured_mails );

        $body = $captured_mails[0]['message'];
        $this->assertStringContainsString( 'The closing date for entries is 15/04/2026.', $body );
        $this->assertStringContainsString( 'The competition will run from 01/05/2026 until 31/08/2026.', $body );
    }

    public function test_notify_team_entry_open_sends_email_with_venue_for_cup_competition(): void {
        $this->option_service->method( 'get_date_format' )->willReturn( 'd/m/Y' );

        $captured_mails = [];
        $fake_mailer = new class( $captured_mails ) implements Mailer_Interface {
            public function __construct( private array &$captured_mails ) {}
            public function send( string|array|null $to, ?string $subject, ?string $message, string|array|null $headers = '', ?array $attachments = [] ): bool {
                $this->captured_mails[] = [
                    'to'      => $to,
                    'subject' => $subject,
                    'message' => $message,
                    'headers' => $headers,
                ];
                return true;
            }
        };

        $venue_club = new Club();
        $venue_club->set_id( 10 );
        $venue_club->set_name( 'Westcliff Lawn Tennis Club' );
        $venue_club->set_shortcode( 'Westcliff' );

        $club_service = $this->createStub( Club_Service::class );
        $club_service->method( 'get_club' )->willReturn( $venue_club );

        $competition = Competition_Test_Factory::create(
            id: 2,
            name: 'Summer Cup',
            type: Competition_Type::CUP,
            seasons: Competition_Test_Factory::season_map(
                '2026',
                [
                    'date_closing' => '2026-04-15 00:00:00',
                    'date_start'   => '2026-05-01 00:00:00',
                    'date_end'     => '2026-08-31 00:00:00',
                    'venue'        => 10,
                ]
            )
        );
        $this->competition_to_return = $competition;

        $this->competition_service->method( 'is_season_valid_for_competition' )
            ->willReturn(
                [
                    'name'         => '2026',
                    'date_closing' => '2026-04-15 00:00:00',
                    'date_start'   => '2026-05-01 00:00:00',
                    'date_end'     => '2026-08-31 00:00:00',
                    'venue'        => 10,
                ]
            );

        $service = new Competition_Entry_Service(
            view_renderer: $this->view_renderer,
            club_repository: $this->club_repository,
            league_repository: $this->createStub( League_Repository::class ),
            league_team_repository: $this->league_team_repository,
            team_repository: $this->team_repository,
            tournament_repository: $this->tournament_repository,
            tournament_entry_repository: $this->tournament_entry_repository,
            club_service: $club_service,
            club_command_service: $club_service,
            competition_service: $this->competition_service,
            finance_service: $this->finance_service,
            player_service: $this->player_service,
            tournament_service: $this->tournament_service,
            event_dispatcher: $this->event_dispatcher,
            event_query_service: $this->event_query_service,
            mailer: $fake_mailer,
            option_service: $this->option_service,
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ),
            transactions: new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager(),
            player_repository: $this->createStub( Player_Repository_Interface::class ),
            event_repository: $this->createStub( Event_Repository_Interface::class ),
            fixture_repository: $this->createMock( \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class ),
            team_fixture_lock: $this->createMock( \Racketmanager\Domain\Fixture\Ports\Team_Fixture_Lock_Interface::class ),
            logger: $this->createStub( \Racketmanager\Application\Ports\Logger_Interface::class )
        );

        $club = new Club();
        $club->set_id( 1 );
        $club->set_name( 'Leigh Tennis Club' );
        $club->set_shortcode( 'Leigh' );

        $this->club_repository->expects( $this->once() )->method( 'find_all' )->with( array( 'type' => false ) )->willReturn( [ $club ] );
        $this->option_service->method( 'get_confirmation_email' )->willReturn( 'cup@test.local' );
        $this->option_service->method( 'get_site_name' )->willReturn( 'Test Tennis League' );
        $this->option_service->method( 'get_site_url' )->willReturn( 'https://example.com' );

        $secretary = Player_Test_Factory::create( id: 99, display_name: 'Alice Secretary', email: 'alice@test.local' );

        $this->player_service->method( 'get_match_secretary_details' )
            ->willReturn( $secretary );

        $view_renderer      = $this->create_view_renderer();
        $shortcodes         = $this->view_renderer;
        $warnings           = [];
        $shortcodes->method( 'render_to_string' )->willReturnCallback(
            function ( string $template, array $args ) use ( $view_renderer, &$warnings ): string {
                set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
                    static function ( int $errno, string $errstr, string $errfile, int $errline ) use ( &$warnings ): bool {
                        if ( ! ( error_reporting() & $errno ) ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting
                            return false;
                        }
                        $warnings[] = [ 'errno' => $errno, 'errstr' => $errstr, 'errfile' => $errfile, 'errline' => $errline ];
                        return true;
                    }
                );
                try {
                    return $view_renderer->render_to_string( $template, $args );
                } finally {
                    restore_error_handler();
                }
            }
        );

        $result = $service->notify_team_entry_open( 2, 2026 );

        $this->assertFalse( property_exists( $result, 'error' ) && $result->error );
        $this->assertSame( '1 match secretaries notified', $result->msg );
        $this->assertCount( 1, $captured_mails );

        $mail = $captured_mails[0];
        $this->assertSame( 'Alice Secretary <alice@test.local>', $mail['to'] );
        $this->assertSame( 'Test Tennis League - Summer Cup 2026 Entry Open - Leigh Tennis Club', $mail['subject'] );
        $this->assertSame( [], $warnings, 'Rendering competition-entry-open template via service must produce zero warnings' );

        $body = $mail['message'];
        $this->assertStringContainsString( 'The closing date for entries is 15/04/2026.', $body );
        $this->assertStringContainsString( 'The competition will run from 01/05/2026 until 31/08/2026.', $body );
        $this->assertStringContainsString( 'Finals day will held at Westcliff.', $body );
        $this->assertStringContainsString( 'https://example.com', $body );
        $this->assertStringContainsString( 'Test Tennis League', $body );
        $this->assertStringContainsString( 'https://example.com/entry-form/summer-cup/2026/leigh/', $body );
    }

    public function test_tournament_entry_submission_dispatches_submitted_event(): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        /** @var list<Tournament_Entry_Submitted_Event> $dispatched_events */
        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Entry_Submitted_Event::class,
            function ( Tournament_Entry_Submitted_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 15.50, 'competition' => 0.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 0.0 );

        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( null );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function ( Tournament_Entry $entry ): int {
                    $entry->set_id( 77 );
                    return 77;
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'clubId'           => '1',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertCount( 1, $dispatched_events );
        $event = $dispatched_events[0];
        $this->assertSame( 77, $event->entry_id );
        $this->assertSame( 1, $event->tournament_id );
        $this->assertSame( 10, $event->player_id );
        $this->assertSame( 1, $event->club_id );
        $this->assertSame( 1550, $event->fee_cents );
        $this->assertSame( 'GBP', $event->currency->value );
        $this->assertInstanceOf( Money::class, $event->fee );
        $this->assertSame( 1550, $event->fee->get_cents() );
    }

    /**
     * Arrange collaborators for a club tournament entry request and return the dispatched events collector.
     *
     * @param float $fee Event fee.
     * @return object{events: list<object>}
     */
    private function arrange_club_entry_request( float $fee, ?League_Player_Entry_DTO $existing_team = null ): object {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;
        $dispatcher             = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service          = $this->create_competition_entry_service();

        $collector         = new \stdClass();
        $collector->events = [];
        $collect           = function ( object $event ) use ( $collector ): void {
            $collector->events[] = $event;
        };
        $dispatcher->subscribe( Tournament_Entry_Submitted_Event::class, $collect );
        $dispatcher->subscribe( Tournament_Entry_Accepted_Event::class, $collect );

        $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $this->player_service->method( 'get_player' )->willReturn( $this->create_tournament_player( 10, 'M', 1990 ) );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( $existing_team );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => $fee, 'competition' => 0.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 0.0 );

        return $collector;
    }

    private function request_club_entry(): Tournament_Entry_Response_DTO {
        return $this->call_service(
            $this->service,
            'request_tournament_entry',
            $this->create_tournament_entry_request(
                [
                    'playerId'         => '10',
                    'clubId'           => '1',
                    'tournamentEvents' => '10',
                    'event'            => [ '10' ],
                ]
            )
        );
    }

    public function test_new_club_entry_is_saved_once_confirmed_and_dispatches_submitted_then_accepted(): void {
        $collector = $this->arrange_club_entry_request( 15.50 );

        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( null );
        $saved_statuses = [];
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function ( Tournament_Entry $entry ) use ( &$saved_statuses ): int {
                    $saved_statuses[] = $entry->get_status();
                    $entry->set_id( 77 );
                    return 77;
                }
            );

        $this->request_club_entry();

        $this->assertSame( [ Tournament_Entry::STATUS_CONFIRMED ], $saved_statuses, 'Entry must be persisted once, already confirmed' );
        $this->assertCount( 2, $collector->events );
        $this->assertInstanceOf( Tournament_Entry_Submitted_Event::class, $collector->events[0] );
        $this->assertInstanceOf( Tournament_Entry_Accepted_Event::class, $collector->events[1] );
        $this->assertSame( 77, $collector->events[1]->entry_id );
        $this->assertSame( 1, $collector->events[1]->club_id );
    }

    public function test_new_club_entry_dispatches_nothing_if_save_fails(): void {
        $collector = $this->arrange_club_entry_request( 15.50 );

        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( null );
        $this->tournament_entry_repository->expects( $this->once() )->method( 'save' )->willReturn( false );

        $this->request_club_entry();

        $this->assertSame( [], $collector->events );
    }

    public function test_existing_pending_entry_with_club_applies_fee_then_accepts_and_dispatches_accepted_only(): void {
        $collector = $this->arrange_club_entry_request( 15.50 );

        $existing_entry = Tournament_Entry::from_array(
            [
                'id'            => 90,
                'tournament_id' => 1,
                'player_id'     => 10,
                'status'        => Tournament_Entry::STATUS_PENDING,
                'fee'           => '0.00',
            ]
        );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $existing_entry );
        $this->tournament_entry_repository->expects( $this->once() )->method( 'save' )->willReturn( 90 );

        $this->request_club_entry();

        $this->assertSame( Tournament_Entry::STATUS_CONFIRMED, $existing_entry->get_status() );
        $this->assertSame( 1550, $existing_entry->get_fee_money()?->get_cents() );
        $this->assertSame( 1, $existing_entry->get_club_id() );
        $this->assertCount( 1, $collector->events );
        $this->assertInstanceOf( Tournament_Entry_Accepted_Event::class, $collector->events[0] );
    }

    public function test_existing_pending_entry_with_club_keeps_events_buffered_if_save_fails(): void {
        $collector = $this->arrange_club_entry_request( 15.50 );

        $existing_entry = Tournament_Entry::from_array(
            [
                'id'            => 91,
                'tournament_id' => 1,
                'player_id'     => 10,
                'status'        => Tournament_Entry::STATUS_PENDING,
                'fee'           => '0.00',
            ]
        );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $existing_entry );
        $this->tournament_entry_repository->expects( $this->once() )->method( 'save' )->willReturn( false );

        $this->request_club_entry();

        $this->assertSame( [], $collector->events );
        $this->assertTrue( $existing_entry->has_domain_events(), 'Accepted event must stay buffered when persistence fails' );
    }

    public function test_tournament_entry_submission_does_not_dispatch_if_save_fails(): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Entry_Submitted_Event::class,
            function ( Tournament_Entry_Submitted_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 0.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 10.0 );

        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( null );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->willReturn( false );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertCount( 0, $dispatched_events );
    }

    public function test_tournament_entry_update_of_existing_active_entry_does_not_dispatch_duplicate_event(): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Entry_Submitted_Event::class,
            function ( Tournament_Entry_Submitted_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 0.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 10.0 );

        // Existing entry rehydrated from storage (already confirmed active status 2)
        $existing_entry = Tournament_Entry::from_array(
            [
                'id'            => 88,
                'tournament_id' => 1,
                'player_id'     => 10,
                'status'        => 2,
                'club_id'       => 1,
                'fee'           => '10.00',
            ]
        );

        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $existing_entry );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->willReturn( 88 );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'clubId'           => '1',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertCount( 0, $dispatched_events, 'Updating an already active rehydrated entry must not emit duplicate submitted events' );
    }

    public function test_tournament_entry_reentry_without_club_clears_stale_club_on_active_entry(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Entry_Submitted_Event::class,
            function ( Tournament_Entry_Submitted_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $existing_entry = Tournament_Entry::from_array(
            [
                'id'            => 88,
                'tournament_id' => 1,
                'player_id'     => 10,
                'status'        => Tournament_Entry::STATUS_CONFIRMED,
                'club_id'       => 7,
                'fee'           => '10.00',
            ]
        );

        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $existing_entry );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $existing_entry )
            ->willReturn( 88 );

        $this->invoke_set_tournament_entry( 1, 10, null, 10.0 );

        $this->assertNull( $existing_entry->get_club_id(), 'Re-entering without a club must clear the stale club id' );
        $this->assertSame( Tournament_Entry::STATUS_PENDING, $existing_entry->get_status() );
        $this->assertCount( 0, $dispatched_events, 'Updating an already active entry must not emit a duplicate submitted event' );
    }

    private function invoke_set_tournament_entry( int $tournament_id, int $player_id, ?int $club_id, int|float $payment_required ): void {
        $method = new \ReflectionMethod( Competition_Entry_Service::class, 'set_tournament_entry' );
        $method->invoke( $this->service, $tournament_id, $player_id, $club_id, $payment_required );
    }

    public function test_tournament_entry_reentry_without_club_clears_stale_club_on_withdrawn_entry(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Entry_Submitted_Event::class,
            function ( Tournament_Entry_Submitted_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $withdrawn_entry = Tournament_Entry::from_array(
            [
                'id'            => 123,
                'tournament_id' => 1,
                'player_id'     => 10,
                'status'        => Tournament_Entry::STATUS_WITHDRAWN,
                'club_id'       => 7,
                'fee'           => '10.00',
            ]
        );

        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $withdrawn_entry );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $withdrawn_entry )
            ->willReturn( 123 );

        $this->invoke_set_tournament_entry( 1, 10, null, 10.0 );

        $this->assertNull( $withdrawn_entry->get_club_id(), 'Re-entering a withdrawn entry without a club must clear the stale club id' );
        $this->assertSame( Tournament_Entry::STATUS_PENDING, $withdrawn_entry->get_status() );
        $this->assertCount( 1, $dispatched_events, 'Re-submitting a withdrawn entry must emit a Tournament_Entry_Submitted_Event' );
        $this->assertNull( $dispatched_events[0]->club_id );
    }

    public function test_confirm_tournament_withdrawal_dispatches_withdrawn_event(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        /** @var list<Tournament_Entry_Withdrawn_Event> $dispatched_events */
        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Entry_Withdrawn_Event::class,
            function ( Tournament_Entry_Withdrawn_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );

        $player = $this->create_tournament_player( 50, 'M', 1990, 'withdraw@test.local' );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $existing_entry = Tournament_Entry::from_array(
            [
                'id'            => 99,
                'tournament_id' => 1,
                'player_id'     => 50,
                'status'        => 2,
                'club_id'       => 1,
                'fee'           => '15.00',
            ]
        );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $existing_entry );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $existing_entry )
            ->willReturn( 99 );

        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );

        $entry_to_withdraw = $this->createMock( League_Team::class );
        $entry_to_withdraw->expects( $this->once() )->method( 'set_entered_state' )->with( Team_Profile::WITHDRAWN );
        $this->league_team_repository->expects( $this->once() )->method( 'save' )->with( $entry_to_withdraw )->willReturn( true );
        $this->league_team_repository->method( 'save' )->willReturn( true );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )->willReturn( [ $entry_to_withdraw ] );

        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 0.0 );

        $shortcodes = $this->view_renderer;
        $shortcodes->method( 'render_to_string' )->willReturn( 'withdrawal-body' );

        $refund = $this->service->confirm_tournament_withdrawal( 1, 50 );

        $this->assertSame( 0.0, $refund );
        $this->assertSame( Tournament_Entry::STATUS_WITHDRAWN, $existing_entry->get_status() );
        $this->assertCount( 1, $dispatched_events );
        $withdrawn_event = $dispatched_events[0];
        $this->assertSame( 99, $withdrawn_event->entry_id );
        $this->assertSame( 1, $withdrawn_event->tournament_id );
        $this->assertSame( 50, $withdrawn_event->player_id );
    }

    public function test_tournament_entry_listeners_trigger_expected_wordpress_actions(): void {
        $audit_listener = new \Racketmanager\Application\Tournament\Listeners\Tournament_Entry_Audit_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher() );
        $withdrawn_listener = new \Racketmanager\Application\Tournament\Listeners\Tournament_Entry_Withdrawn_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher() );

        $action_records = [];
        $GLOBALS['wp_stubs_do_action_callback'] = function ( string $tag, ...$args ) use ( &$action_records ): void {
            $action_records[ $tag ][] = $args;
        };

        $submitted_event = new Tournament_Entry_Submitted_Event(
            entry_id: 101,
            tournament_id: 2,
            player_id: 15,
            club_id: 3,
            fee: Money::from_cents( 2500 ),
            currency: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );
        $audit_listener( $submitted_event );

        $this->assertArrayHasKey( 'racketmanager_tournament_entry_submitted', $action_records );
        $this->assertSame(
            [ [ 101, 2, 15, 3, 2500 ] ],
            $action_records['racketmanager_tournament_entry_submitted']
        );

        $withdrawn_event = new Tournament_Entry_Withdrawn_Event(
            entry_id: 101,
            tournament_id: 2,
            player_id: 15,
            reason: 'Injury',
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );
        $withdrawn_listener( $withdrawn_event );

        $this->assertArrayHasKey( 'racketmanager_tournament_entry_withdrawn', $action_records );
        $this->assertSame(
            [ [ 101, 2, 15, 'Injury' ] ],
            $action_records['racketmanager_tournament_entry_withdrawn']
        );

        unset( $GLOBALS['wp_stubs_do_action_callback'] );
    }

    public function test_tournament_entry_reentry_of_withdrawn_entry_dispatches_submitted_event(): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Entry_Submitted_Event::class,
            function ( Tournament_Entry_Submitted_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 500 );

        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 12.0, 'competition' => 0.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 0.0 );

        // Existing entry that was previously withdrawn (status 3)
        $withdrawn_entry = Tournament_Entry::from_array(
            [
                'id'            => 123,
                'tournament_id' => 1,
                'player_id'     => 10,
                'status'        => Tournament_Entry::STATUS_WITHDRAWN,
                'club_id'       => null,
                'fee'           => '10.00',
            ]
        );

        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $withdrawn_entry );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $withdrawn_entry )
            ->willReturn( 0 ); // update returns 0 rows changed or unchanged

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'clubId'           => '1',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertSame( Tournament_Entry::STATUS_CONFIRMED, $withdrawn_entry->get_status() );
        $this->assertCount( 1, $dispatched_events, 'Re-submitting a withdrawn entry must emit a Tournament_Entry_Submitted_Event' );
        $event = $dispatched_events[0];
        $this->assertSame( 123, $event->entry_id );
        $this->assertSame( 1, $event->tournament_id );
        $this->assertSame( 10, $event->player_id );
        $this->assertSame( 1, $event->club_id );
        $this->assertSame( 1200, $event->fee_cents );
    }

    public function test_confirm_tournament_withdrawal_accepts_save_returning_zero(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        /** @var list<Tournament_Entry_Withdrawn_Event> $dispatched_events */
        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Entry_Withdrawn_Event::class,
            function ( Tournament_Entry_Withdrawn_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );

        $player = $this->create_tournament_player( 50, 'M', 1990, 'withdraw0@test.local' );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $existing_entry = Tournament_Entry::from_array(
            [
                'id'            => 99,
                'tournament_id' => 1,
                'player_id'     => 50,
                'status'        => 2,
                'club_id'       => 1,
                'fee'           => '15.00',
            ]
        );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $existing_entry );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $existing_entry )
            ->willReturn( 0 ); // wpdb->update returns 0 when no rows were changed

        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );

        $entry_to_withdraw = $this->createMock( League_Team::class );
        $this->league_team_repository->method( 'save' )->willReturn( true );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )->willReturn( [ $entry_to_withdraw ] );

        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 0.0 );
        $shortcodes = $this->view_renderer;

        $refund = $this->service->confirm_tournament_withdrawal( 1, 50 );

        $this->assertSame( 0.0, $refund );
        $this->assertSame( Tournament_Entry::STATUS_WITHDRAWN, $existing_entry->get_status() );
        $this->assertCount( 1, $dispatched_events, 'A save returning 0 (0 rows changed) must still be treated as successful and dispatch the event' );
    }

    public function test_confirm_tournament_withdrawal_does_not_dispatch_when_save_returns_false(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Entry_Withdrawn_Event::class,
            function ( Tournament_Entry_Withdrawn_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );

        $player = $this->create_tournament_player( 50, 'M', 1990, 'withdraw_fail@test.local' );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $existing_entry = Tournament_Entry::from_array(
            [
                'id'            => 99,
                'tournament_id' => 1,
                'player_id'     => 50,
                'status'        => 2,
                'club_id'       => 1,
                'fee'           => '15.00',
            ]
        );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $existing_entry );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $existing_entry )
            ->willReturn( false );

        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );

        $entry_to_withdraw = $this->createMock( League_Team::class );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )->willReturn( [ $entry_to_withdraw ] );

        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 0.0 );
        $shortcodes = $this->view_renderer;

        try {
            $this->service->confirm_tournament_withdrawal( 1, 50 );
            $this->fail( 'Expected withdrawal failure' );
        } catch ( \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception ) {
            $this->assertTrue( true );
        }
        $this->assertCount( 0, $dispatched_events, 'Failed repository save (false) must not dispatch domain event' );
    }

    public function test_confirm_tournament_withdrawal_on_already_withdrawn_entry_is_idempotent(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Entry_Withdrawn_Event::class,
            function ( Tournament_Entry_Withdrawn_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );

        $player = $this->create_tournament_player( 50, 'M', 1990, 'withdraw_repeat@test.local' );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $already_withdrawn_entry = Tournament_Entry::from_array(
            [
                'id'            => 99,
                'tournament_id' => 1,
                'player_id'     => 50,
                'status'        => Tournament_Entry::STATUS_WITHDRAWN,
                'club_id'       => 1,
                'fee'           => '15.00',
            ]
        );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $already_withdrawn_entry );
        $this->tournament_entry_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $already_withdrawn_entry )
            ->willReturn( 0 );

        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );

        $entry_to_withdraw = $this->createMock( League_Team::class );
        $this->league_team_repository->method( 'save' )->willReturn( true );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )->willReturn( [ $entry_to_withdraw ] );

        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 0.0 );
        $shortcodes = $this->view_renderer;

        $refund = $this->service->confirm_tournament_withdrawal( 1, 50 );

        $this->assertSame( 0.0, $refund );
        $this->assertCount( 0, $dispatched_events, 'Withdrawing an already withdrawn entry must not emit duplicate withdrawn event' );
    }

    public function test_confirm_tournament_withdrawal_refunds_removed_partner_and_preserves_remaining_events(): void {
        $scenario = $this->run_partner_withdrawal_scenario( 'MD', [ 11 ], 15.00, [ (object) [ 'status' => 'paid' ], (object) [ 'status' => 'open' ] ] );

        self::assertCount( 1, $scenario['events'] );
        $event = $scenario['events'][0];
        self::assertInstanceOf( Tournament_Partner_Removed_Event::class, $event );
        self::assertSame( 1, $event->tournament_id );
        self::assertSame( 50, $event->player_id );
        self::assertSame( 60, $event->partner_id );
        self::assertSame( [ 'Tournament Event 10' ], $event->event_names );
        self::assertSame( [ 'Tournament Event 11' ], $event->remaining_events );
        self::assertSame( 5.25, $event->refund_amount );
        self::assertSame( 101, $event->entry_id );

        self::assertSame( Tournament_Entry::STATUS_CONFIRMED, $scenario['partner_entry']->get_status() );
        self::assertSame( 975, $scenario['partner_entry']->get_fee_money()->get_cents() );
        self::assertCount( 1, $scenario['invoices'] );
        self::assertSame( 1, $scenario['invoices'][0]->num_teams );
        self::assertSame( 15.00, $scenario['invoices'][0]->paid );
        self::assertSame( -5.25, $scenario['invoices'][0]->total );
        self::assertContains( 60, $scenario['cancelled_players'], 'Existing open invoices for the removed partner must be replaced.' );
        self::assertSame( [ 'add:60', 'cancel:60' ], array_values( array_filter( $scenario['finance_calls'], static fn( string $call ): bool => ! str_ends_with( $call, ':50' ) ) ) );
        self::assertSame( [ 900 ], $scenario['excluded_invoice_ids'] );
    }

    public function test_confirm_tournament_withdrawal_updates_unbilled_partner_with_remaining_event_without_invoice(): void {
        $scenario = $this->run_partner_withdrawal_scenario( 'MD', [ 11 ], 0.0, [] );

        self::assertCount( 1, $scenario['events'] );
        self::assertSame( 0.0, $scenario['events'][0]->refund_amount );
        self::assertSame( [ 'Tournament Event 11' ], $scenario['events'][0]->remaining_events );
        self::assertSame( Tournament_Entry::STATUS_CONFIRMED, $scenario['partner_entry']->get_status() );
        self::assertSame( 975, $scenario['partner_entry']->get_fee_money()->get_cents() );
        self::assertSame( [], $scenario['invoices'], 'An unbilled partner must not receive a new invoice.' );
        self::assertNotContains( 60, $scenario['cancelled_players'], 'There are no partner invoices to cancel.' );
    }

    public function test_confirm_tournament_withdrawal_replaces_open_invoice_with_positive_remaining_balance(): void {
        $scenario = $this->run_partner_withdrawal_scenario( 'MD', [ 11 ], 0.0, [ (object) [ 'status' => 'open' ] ] );

        self::assertCount( 1, $scenario['invoices'] );
        self::assertSame( 0.0, $scenario['invoices'][0]->paid, 'Open invoices are not included in the paid total.' );
        self::assertSame( 9.75, $scenario['invoices'][0]->total );
        self::assertContains( 60, $scenario['cancelled_players'] );
        self::assertSame( 0.0, $scenario['events'][0]->refund_amount );
        self::assertSame( [ 900 ], $scenario['excluded_invoice_ids'] );
    }

    public function test_confirm_tournament_withdrawal_throws_and_does_not_emit_partner_event_when_partner_invoice_fails(): void {
        $this->expectException( \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception::class );
        $this->run_partner_withdrawal_scenario( 'MD', [ 11 ], 15.00, [ (object) [ 'status' => 'paid' ] ], true, false );
    }

    public function test_confirm_tournament_withdrawal_throws_and_does_not_emit_partner_event_when_entry_save_fails(): void {
        $this->expectException( \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception::class );
        $this->run_partner_withdrawal_scenario( 'MD', [ 11 ], 15.00, [ (object) [ 'status' => 'paid' ] ], true, true, false );
    }

    public function test_confirm_tournament_withdrawal_with_doubles_partner_and_failed_refund_dispatches_no_events(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;

        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Partner_Removed_Event::class,
            static function ( Tournament_Partner_Removed_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );
        $dispatcher->subscribe(
            Tournament_Entry_Withdrawn_Event::class,
            static function ( Tournament_Entry_Withdrawn_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10    = $this->create_tournament_event( 10, 'MD' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 7.25, 'competition' => 2.50 ] );

        $withdrawing_player = $this->create_tournament_player( 50, 'M', 1990, 'withdrawing@test.local' );
        $partner            = $this->create_tournament_player( 60, 'M', 1990, 'partner@test.local' );
        $this->player_service->method( 'get_player' )->willReturnCallback(
            static fn( $player_id ) => 50 === (int) $player_id ? $withdrawing_player : $partner
        );

        $entry = new Tournament_Entry();
        $entry->set_id( 99 );
        $entry->set_tournament_id( 1 );
        $entry->set_player_id( 50 );
        $entry->set_status( Tournament_Entry::STATUS_CONFIRMED );

        $partner_entry = new Tournament_Entry();
        $partner_entry->set_id( 101 );
        $partner_entry->set_tournament_id( 1 );
        $partner_entry->set_player_id( 60 );
        $partner_entry->set_status( Tournament_Entry::STATUS_CONFIRMED );

        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )
            ->willReturnCallback( static fn( $t_id, $p_id ) => 50 === (int) $p_id ? $entry : $partner_entry );
        $this->tournament_entry_repository->method( 'save' )->willReturn( 1 );

        $withdrawal_team = $this->createMock( League_Team::class );
        $withdrawal_team->method( 'get_team_id' )->willReturn( 500 );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )
            ->willReturnCallback(
                static fn( int $player_id, array $event_ids ): array => 50 === $player_id ? [ $withdrawal_team ] : [] // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
            );
        $this->league_team_repository->method( 'save' )->willReturn( true );

        $doubles_team = $this->create_existing_doubles_team( 500, [ 50, 60 ] );
        $this->team_repository->method( 'find_by_id' )->willReturn( $doubles_team );

        $this->finance_service->method( 'get_tournament_paid_total_for_player' )
            ->willReturnCallback( static fn( $player_id ) => 50 === (int) $player_id ? 20.0 : 0.0 );
        $this->finance_service->method( 'get_invoices_by_criteria' )->willReturn( [] );

        $this->finance_service->method( 'add_player_invoice_for_tournament' )->willReturn( false );

        $this->service = $this->create_competition_entry_service();

        try {
            $this->service->confirm_tournament_withdrawal( 1, 50 );
            $this->fail( 'Expected Tournament_Withdrawal_Failed_Exception' );
        } catch ( \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception ) {
            $this->assertSame( [], $dispatched_events, 'No events must be dispatched when withdrawal transaction fails.' );
        }
    }

    public function test_confirm_tournament_withdrawal_aborts_without_events_when_partner_in_flight_payment_cannot_be_cancelled(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;

        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Partner_Removed_Event::class,
            static function ( Tournament_Partner_Removed_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );
        $dispatcher->subscribe(
            Tournament_Entry_Withdrawn_Event::class,
            static function ( Tournament_Entry_Withdrawn_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10    = $this->create_tournament_event( 10, 'MD' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 7.25, 'competition' => 2.50 ] );

        $withdrawing_player = $this->create_tournament_player( 50, 'M', 1990, 'withdrawing@test.local' );
        $partner            = $this->create_tournament_player( 60, 'M', 1990, 'partner@test.local' );
        $this->player_service->method( 'get_player' )->willReturnCallback(
            static fn( $player_id ) => 50 === (int) $player_id ? $withdrawing_player : $partner
        );

        $entry = new Tournament_Entry();
        $entry->set_id( 99 );
        $entry->set_tournament_id( 1 );
        $entry->set_player_id( 50 );
        $entry->set_status( Tournament_Entry::STATUS_CONFIRMED );

        $partner_entry = new Tournament_Entry();
        $partner_entry->set_id( 101 );
        $partner_entry->set_tournament_id( 1 );
        $partner_entry->set_player_id( 60 );
        $partner_entry->set_status( Tournament_Entry::STATUS_CONFIRMED );

        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )
            ->willReturnCallback( static fn( $t_id, $p_id ) => 50 === (int) $p_id ? $entry : $partner_entry );
        $this->tournament_entry_repository->method( 'save' )->willReturn( 1 );

        $withdrawal_team = $this->createMock( League_Team::class );
        $withdrawal_team->method( 'get_team_id' )->willReturn( 500 );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )
            ->willReturnCallback(
                static fn( int $player_id, array $event_ids ): array => 50 === $player_id ? [ $withdrawal_team ] : [] // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
            );
        $this->league_team_repository->method( 'save' )->willReturn( true );

        $doubles_team = $this->create_existing_doubles_team( 500, [ 50, 60 ] );
        $this->team_repository->method( 'find_by_id' )->willReturn( $doubles_team );

        $this->finance_service->method( 'get_tournament_paid_total_for_player' )
            ->willReturnCallback( static fn( $player_id ) => 50 === (int) $player_id ? 20.0 : 0.0 );
        $this->finance_service->method( 'get_invoices_by_criteria' )->willReturn( [ (object) [ 'status' => 'open' ] ] );

        $replacement = new Invoice();
        $replacement->set_id( 777 );
        $this->finance_service->method( 'add_player_invoice_for_tournament' )->willReturn( $replacement );
        $this->finance_service->expects( $this->never() )->method( 'cancel_player_invoices_by_tournament' );
        $this->finance_service->method( 'cancel_player_invoices_after_cancelling_intents' )->willReturnCallback(
            static function ( ?int $player_id ): void {
                if ( 60 === $player_id ) {
                    throw new \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception( 'A payment is being processed' );
                }
            }
        );

        $this->service = $this->create_competition_entry_service();

        try {
            $this->service->confirm_tournament_withdrawal( 1, 50 );
            $this->fail( 'Expected Tournament_Withdrawal_Failed_Exception' );
        } catch ( \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception ) {
            $this->assertSame( [], $dispatched_events, 'No events must be dispatched when withdrawal transaction fails.' );
        }
    }


    public function test_confirm_tournament_withdrawal_cancels_partner_invoices_excluding_replacement_when_partner_keeps_event(): void {
        $captured_cancels = [];
        $this->arrange_partner_remaining_event_withdrawal(
            static function ( ?int $player_id, $tournament, ?int $except_invoice_id = null ) use ( &$captured_cancels ): void {
                $captured_cancels[] = [ $player_id, $except_invoice_id ];
            }
        );

        $this->service = $this->create_competition_entry_service();
        $this->service->confirm_tournament_withdrawal( 1, 50 );

        $partner_cancels = array_values( array_filter( $captured_cancels, static fn( array $call ): bool => 60 === $call[0] ) );
        $this->assertSame( [ [ 60, 777 ] ], $partner_cancels );
    }

    public function test_confirm_tournament_withdrawal_aborts_without_events_or_email_when_partner_replacement_in_flight_payment_cannot_be_cancelled(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Partner_Removed_Event::class,
            static function ( Tournament_Partner_Removed_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );
        $dispatcher->subscribe(
            Tournament_Entry_Withdrawn_Event::class,
            static function ( Tournament_Entry_Withdrawn_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );
        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( $this->never() )->method( 'send' );
        $this->mailer_override = $mailer;

        $this->arrange_partner_remaining_event_withdrawal(
            static function ( ?int $player_id ): void {
                if ( 60 === $player_id ) {
                    throw new \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception( 'A payment is being processed' );
                }
            }
        );

        $this->service = $this->create_competition_entry_service();
        try {
            $this->service->confirm_tournament_withdrawal( 1, 50 );
            $this->fail( 'Expected Tournament_Withdrawal_Failed_Exception' );
        } catch ( \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception $e ) {
            $this->assertSame( 'A payment is being processed', $e->getMessage() );
        }
        $this->assertSame( [], $dispatched_events );
    }

    /**
     * @param callable $cancel_callback Invoice cancel behaviour for after_cancelling_intents.
     */
    private function arrange_partner_remaining_event_withdrawal( callable $cancel_callback ): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10    = $this->create_tournament_event( 10, 'MD' );
        $event11    = $this->create_tournament_event( 11, 'MS' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10, $event11 ] );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 7.25, 'competition' => 2.50 ] );

        $withdrawing_player = $this->create_tournament_player( 50, 'M', 1990, 'withdrawing@test.local' );
        $partner            = $this->create_tournament_player( 60, 'M', 1990, 'partner@test.local' );
        $this->player_service->method( 'get_player' )->willReturnCallback(
            static fn( $player_id ) => 50 === (int) $player_id ? $withdrawing_player : $partner
        );

        $entry = new Tournament_Entry();
        $entry->set_id( 99 );
        $entry->set_tournament_id( 1 );
        $entry->set_player_id( 50 );
        $entry->set_status( Tournament_Entry::STATUS_CONFIRMED );

        $partner_entry = new Tournament_Entry();
        $partner_entry->set_id( 101 );
        $partner_entry->set_tournament_id( 1 );
        $partner_entry->set_player_id( 60 );
        $partner_entry->set_status( Tournament_Entry::STATUS_CONFIRMED );

        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )
            ->willReturnCallback( static fn( $t_id, $p_id ) => 50 === (int) $p_id ? $entry : $partner_entry );
        $this->tournament_entry_repository->method( 'save' )->willReturn( 1 );

        $withdrawal_team = $this->createMock( League_Team::class );
        $withdrawal_team->method( 'get_team_id' )->willReturn( 500 );
        $remaining_team  = $this->createMock( League_Team::class );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )
            ->willReturnCallback(
                static function ( int $player_id, array $event_ids ) use ( $withdrawal_team, $remaining_team ): array {
                    if ( 50 === $player_id ) {
                        return [ $withdrawal_team ];
                    }
                    if ( 60 === $player_id && in_array( 11, $event_ids, true ) ) {
                        return [ $remaining_team ];
                    }
                    return [];
                }
            );
        $this->league_team_repository->method( 'save' )->willReturn( true );

        $doubles_team = $this->create_existing_doubles_team( 500, [ 50, 60 ] );
        $this->team_repository->method( 'find_by_id' )->willReturn( $doubles_team );

        $this->finance_service->method( 'get_tournament_paid_total_for_player' )
            ->willReturnCallback( static fn( $player_id ) => 50 === (int) $player_id ? 20.0 : 0.0 );
        $this->finance_service->method( 'get_invoices_by_criteria' )->willReturn( [ (object) [ 'status' => 'open' ] ] );
        $this->finance_service->method( 'add_player_invoice_for_tournament' )
            ->willReturnCallback(
                static function ( $tournament, Tournament_Invoice_Details_DTO $details ): Invoice {
                    $invoice = new Invoice();
                    $invoice->set_id( 60 === $details->id ? 777 : 888 );
                    return $invoice;
                }
            );
        $this->finance_service->expects( $this->never() )->method( 'cancel_player_invoices_by_tournament' );
        $this->finance_service->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->willReturnCallback( $cancel_callback );
    }

    public function test_confirm_tournament_withdrawal_dispatches_events_in_order_after_transaction_commit(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;

        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Entry_Withdrawn_Event::class,
            static function ( Tournament_Entry_Withdrawn_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );
        $dispatcher->subscribe(
            Tournament_Partner_Removed_Event::class,
            static function ( Tournament_Partner_Removed_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10    = $this->create_tournament_event( 10, 'MD' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 7.25, 'competition' => 2.50 ] );

        $withdrawing_player = $this->create_tournament_player( 50, 'M', 1990, 'withdrawing@test.local' );
        $partner            = $this->create_tournament_player( 60, 'M', 1990, 'partner@test.local' );
        $this->player_service->method( 'get_player' )->willReturnCallback(
            static fn( $player_id ) => 50 === (int) $player_id ? $withdrawing_player : $partner
        );

        $entry = new Tournament_Entry();
        $entry->set_id( 99 );
        $entry->set_tournament_id( 1 );
        $entry->set_player_id( 50 );
        $entry->set_status( Tournament_Entry::STATUS_CONFIRMED );

        $partner_entry = new Tournament_Entry();
        $partner_entry->set_id( 101 );
        $partner_entry->set_tournament_id( 1 );
        $partner_entry->set_player_id( 60 );
        $partner_entry->set_status( Tournament_Entry::STATUS_CONFIRMED );

        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )
            ->willReturnCallback( static fn( $t_id, $p_id ) => 50 === (int) $p_id ? $entry : $partner_entry );
        $this->tournament_entry_repository->method( 'save' )->willReturn( 1 );

        $withdrawal_team = $this->createMock( League_Team::class );
        $withdrawal_team->method( 'get_team_id' )->willReturn( 500 );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )
            ->willReturnCallback(
                static fn( int $player_id, array $event_ids ): array => 50 === $player_id ? [ $withdrawal_team ] : [] // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
            );
        $this->league_team_repository->method( 'save' )->willReturn( true );

        $doubles_team = $this->create_existing_doubles_team( 500, [ 50, 60 ] );
        $this->team_repository->method( 'find_by_id' )->willReturn( $doubles_team );

        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 0.0 );
        $this->finance_service->method( 'get_invoices_by_criteria' )->willReturn( [] );

        $this->service = $this->create_competition_entry_service();
        $refund        = $this->service->confirm_tournament_withdrawal( 1, 50 );

        $this->assertSame( 0.0, $refund );
        $this->assertCount( 3, $dispatched_events );
        $this->assertInstanceOf( Tournament_Entry_Withdrawn_Event::class, $dispatched_events[0] );
        $this->assertSame( 99, $dispatched_events[0]->entry_id );
        $this->assertInstanceOf( Tournament_Entry_Withdrawn_Event::class, $dispatched_events[1] );
        $this->assertSame( 101, $dispatched_events[1]->entry_id );
        $this->assertInstanceOf( Tournament_Partner_Removed_Event::class, $dispatched_events[2] );
        $this->assertSame( 60, $dispatched_events[2]->partner_id );
    }

    public function test_confirm_tournament_withdrawal_executes_within_transaction_and_propagates_rollback(): void {
        $tx_spy = new class() implements \Racketmanager\Application\Ports\Transaction_Manager_Interface {
            public int $run_calls = 0;
            public bool $is_active = false;
            public array $active_during = [];

            public function run( callable $work ): mixed {
                ++$this->run_calls;
                $this->is_active = true;
                try {
                    return $work();
                } finally {
                    $this->is_active = false;
                }
            }
        };

        $this->transactions_override = $tx_spy;

        $this->arrange_paid_withdrawal( true );
        $this->league_team_repository->method( 'save' )->willReturnCallback(
            function () use ( $tx_spy ): bool {
                $tx_spy->active_during[] = 'league_team_save';
                $this->assertTrue( $tx_spy->is_active, 'Save must happen inside active transaction.' );
                return true;
            }
        );
        $refund_invoice = new Invoice();
        $refund_invoice->set_id( 888 );
        $this->finance_service->method( 'add_player_invoice_for_tournament' )->willReturnCallback(
            function () use ( $tx_spy, $refund_invoice ) {
                $tx_spy->active_during[] = 'add_refund_invoice';
                $this->assertTrue( $tx_spy->is_active, 'Invoice addition must happen inside active transaction.' );
                return $refund_invoice;
            }
        );

        $this->service = $this->create_competition_entry_service();
        $refund = $this->service->confirm_tournament_withdrawal( 1, 50 );

        $this->assertSame( 1, $tx_spy->run_calls );
        $this->assertContains( 'league_team_save', $tx_spy->active_during );
        $this->assertContains( 'add_refund_invoice', $tx_spy->active_during );
        $this->assertSame( -20.0, $refund );
    }

    public function test_confirm_tournament_withdrawal_propagates_in_flight_payment_failure_without_events_or_email(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $dispatched = [];
        $dispatcher->subscribe(
            Tournament_Entry_Withdrawn_Event::class,
            static function ( Tournament_Entry_Withdrawn_Event $event ) use ( &$dispatched ): void {
                $dispatched[] = $event;
            }
        );
        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( $this->never() )->method( $this->anything() );
        $this->mailer_override = $mailer;

        $this->arrange_paid_withdrawal( true );
        $this->league_team_repository->method( 'save' )->willReturn( true );
        $refund_invoice = new Invoice();
        $refund_invoice->set_id( 888 );
        $this->finance_service->method( 'add_player_invoice_for_tournament' )->willReturn( $refund_invoice );
        $this->finance_service->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->willThrowException( new \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception( 'A payment is being processed' ) );

        $this->service = $this->create_competition_entry_service();
        try {
            $this->service->confirm_tournament_withdrawal( 1, 50 );
            $this->fail( 'Expected Tournament_Withdrawal_Failed_Exception' );
        } catch ( \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception $e ) {
            $this->assertSame( 'A payment is being processed', $e->getMessage() );
        }
        $this->assertSame( [], $dispatched );
    }

    public function test_confirm_tournament_withdrawal_withdraws_unbilled_partner_when_no_events_remain(): void {
        $scenario = $this->run_partner_withdrawal_scenario( 'MD', [], 0.0, [] );

        self::assertCount( 1, $scenario['events'] );
        self::assertSame( [], $scenario['events'][0]->remaining_events );
        self::assertSame( 0.0, $scenario['events'][0]->refund_amount );
        self::assertSame( Tournament_Entry::STATUS_WITHDRAWN, $scenario['partner_entry']->get_status() );
        self::assertSame( [], $scenario['invoices'] );
        self::assertNotContains( 60, $scenario['cancelled_players'] );
    }

    public function test_confirm_tournament_withdrawal_does_not_rebill_partner_whose_prior_invoice_is_cancelled(): void {
        $cancelled = new Invoice();
        $cancelled->set_id( 77 );
        $cancelled->set_status_enum( \Racketmanager\Domain\Enums\Invoice_Status::CANCELLED );

        $scenario = $this->run_partner_withdrawal_scenario( 'MD', [ 11 ], 0.0, [ $cancelled ] );

        self::assertCount( 1, $scenario['events'] );
        self::assertSame( 0.0, $scenario['events'][0]->refund_amount );
        self::assertSame( [], $scenario['invoices'] );
        self::assertNotContains( 60, $scenario['cancelled_players'] );
    }

    public function test_confirm_tournament_withdrawal_does_not_reconcile_partner_for_singles_or_when_no_team_is_removed(): void {
        $singles = $this->run_partner_withdrawal_scenario( 'MS', [], 0.0, [] );
        self::assertSame( [], $singles['events'] );
        self::assertSame( [], $singles['invoices'] );
        self::assertFalse( $singles['partner_entry_saved'] );

        $no_removal = $this->run_partner_withdrawal_scenario( 'MD', [], 0.0, [], false );
        self::assertSame( [], $no_removal['events'] );
        self::assertSame( [], $no_removal['invoices'] );
        self::assertFalse( $no_removal['partner_entry_saved'] );
    }

    public static function admin_partner_swap_delete_provider(): array {
        return [
            'old league team deleted'      => [ true ],
            'old league team delete fails' => [ false ],
        ];
    }

    #[DataProvider( 'admin_partner_swap_delete_provider' )]
    public function test_tournament_entry_admin_partner_swap_reconciles_removed_partner( bool $delete_succeeds ): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        /** @var Tournament_Partner_Removed_Event[] $dispatched_events */
        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Partner_Removed_Event::class,
            static function ( Tournament_Partner_Removed_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->arrange_tournament_phase( 'closed', true );
        $event10 = $this->create_tournament_event( 10, 'MD' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->fixture_repository->method( 'find_by_league_and_team' )->willReturn( [] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event10 );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $old_partner = $this->create_tournament_player( 60, 'M', 1990, 'old@test.local' );
        $new_partner = $this->create_tournament_player( 70, 'M', 1990, 'new@test.local' );
        $this->player_service->method( 'get_player' )->willReturnCallback(
            static function ( int $id ) use ( $player, $old_partner, $new_partner ) {
                return match ( $id ) {
                    10 => $player,
                    60 => $old_partner,
                    70 => $new_partner,
                    default => null,
                };
            }
        );

        // Player currently has a team entered for event 10 with old partner 60
        $old_league_team = new League_Player_Entry_DTO( 500, 55 );
        $this->league_team_repository->method( 'player_already_entered_league' )
            ->willReturnCallback(
                static function ( int $player_id, int $league_id ) use ( $old_league_team ) {
                    if ( 10 === $player_id && 1010 === $league_id ) {
                        return $old_league_team;
                    }
                    return null; // new partner 70 has not entered
                }
            );

        $old_team = $this->create_existing_doubles_team( 500, [ 10, 60 ] );
        $this->team_repository->method( 'find_by_id' )->willReturnCallback(
            static fn( int $id ) => 500 === $id ? $old_team : null
        );
        $this->team_repository->method( 'find_team_by_players' )->willReturnCallback(
            static function ( array $players ) {
                if ( in_array( 70, $players, true ) ) {
                    return 501; // new team id
                }
                return 500;
            }
        );

        $deleted_league_team_ids = [];
        $this->league_team_repository->method( 'delete' )
            ->willReturnCallback(
                static function ( int $id ) use ( &$deleted_league_team_ids, $delete_succeeds ) {
                    $deleted_league_team_ids[] = $id;
                    return $delete_succeeds;
                }
            );

        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )
            ->willReturnCallback(
                static function ( int $player_id, array $event_ids ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
                    // Partner 60 has no remaining events
                    return [];
                }
            );

        $old_partner_entry = Tournament_Entry::from_array(
            [
                'id'            => 101,
                'tournament_id' => 1,
                'player_id'     => 60,
                'status'        => Tournament_Entry::STATUS_CONFIRMED,
                'fee'           => '15.00',
            ]
        );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )
            ->willReturnCallback(
                static function ( int $t_id, int $p_id ) use ( $old_partner_entry ) {
                    if ( 60 === $p_id ) {
                        return $old_partner_entry;
                    }
                    return null;
                }
            );
        $this->tournament_entry_repository->method( 'save' )->willReturn( 1 );

        $prior_invoice = new \Racketmanager\Domain\Finance\Invoice();
        $prior_invoice->set_id( 801 );
        $this->finance_service->method( 'get_invoices_by_criteria' )
            ->willReturnCallback(
                static function ( array $criteria ) use ( $prior_invoice ) {
                    if ( 60 === ( $criteria['billable'] ?? null ) ) {
                        return [ $prior_invoice ];
                    }
                    return [];
                }
            );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )
            ->willReturnCallback(
                static function ( int $p_id ) {
                    if ( 60 === $p_id ) {
                        return 15.0; // fully paid 15.0, new fee = 0 => refund due 15.0
                    }
                    return 15.0;
                }
            );

        $created_invoices = [];
        $this->finance_service->method( 'add_player_invoice_for_tournament' )
            ->willReturnCallback(
                static function ( Tournament $t, Tournament_Invoice_Details_DTO $details ) use ( &$created_invoices ) {
                    $created_invoices[] = $details;
                    $inv = new \Racketmanager\Domain\Finance\Invoice();
                    $inv->set_id( 905 );
                    return $inv;
                }
            );

        $cancelled_partner_invoices = [];
        $this->finance_service->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->willReturnCallback(
                static function ( ?int $p_id, Tournament $t, ?int $except_id = null ) use ( &$cancelled_partner_invoices ) {
                    $cancelled_partner_invoices[] = [ 'player_id' => $p_id, 'except' => $except_id ];
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
                'partnerId'        => [ 10 => '70' ],
                'partner'          => [ 10 => 'New Partner' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        if ( $result instanceof Validation_Failed_Exception ) {
            self::fail( 'Unexpected validation failure: ' . $result->getMessage() . ' errors: ' . json_encode( $result->errors ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
        }

        self::assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        self::assertContains( 55, $deleted_league_team_ids, 'Old league team must be deleted' );
        $created_invoice_player_ids = array_map( static fn( Tournament_Invoice_Details_DTO $details ): int => $details->id, $created_invoices );
        self::assertNotContains( 70, $created_invoice_player_ids, 'Reconciliation must not bill the new partner' );
        self::assertNotContains( 70, array_column( $cancelled_partner_invoices, 'player_id' ), 'Reconciliation must not cancel the new partner invoices' );

        if ( ! $delete_succeeds ) {
            self::assertSame( [], $dispatched_events, 'No partner event when the old league team delete fails' );
            self::assertNotContains( 60, $created_invoice_player_ids, 'No partner refund when the old league team delete fails' );
            self::assertNotContains( 60, array_column( $cancelled_partner_invoices, 'player_id' ), 'No partner invoice cancel when the old league team delete fails' );
            self::assertSame( Tournament_Entry::STATUS_CONFIRMED, $old_partner_entry->get_status() );
            return;
        }

        self::assertSame( Tournament_Entry::STATUS_WITHDRAWN, $old_partner_entry->get_status() );
        self::assertCount( 1, $dispatched_events, 'Exactly one removal event emitted for old partner' );
        self::assertSame( 60, $dispatched_events[0]->partner_id );
        self::assertSame( 10, $dispatched_events[0]->player_id );
        self::assertSame( [ $event10->get_name() ], $dispatched_events[0]->event_names );
        self::assertSame( 15.0, $dispatched_events[0]->refund_amount );
        self::assertSame( [], $dispatched_events[0]->remaining_events );

        $partner_invoices = array_values( array_filter( $created_invoices, static fn( Tournament_Invoice_Details_DTO $details ): bool => 60 === $details->id ) );
        self::assertCount( 1, $partner_invoices, 'Old partner receives exactly one replacement invoice' );
        self::assertSame( -15.0, $partner_invoices[0]->total, 'Replacement invoice carries the -15.00 refund balance' );
        self::assertSame( [], $partner_invoices[0]->events );
        self::assertSame(
            [ [ 'player_id' => 60, 'except' => 905 ] ],
            array_values( array_filter( $cancelled_partner_invoices, static fn( array $cancel ): bool => 60 === $cancel['player_id'] ) ),
            'Old partner open invoices are cancelled excluding the persisted replacement'
        );
    }

    #[DataProvider( 'resubmission_cancel_failure_provider' )]
    public function test_tournament_entry_partner_swap_aborts_without_events_or_email_when_intent_safe_cancel_fails( int $failing_player_id ): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( $this->never() )->method( 'send' );
        $this->mailer_override = $mailer;
        $this->service = $this->create_competition_entry_service();

        /** @var object[] $dispatched_events */
        $dispatched_events = [];
        foreach ( [ Tournament_Partner_Removed_Event::class, Tournament_Entry_Submitted_Event::class, Tournament_Entry_Accepted_Event::class, Tournament_Entry_Withdrawn_Event::class ] as $event_class ) {
            $dispatcher->subscribe(
                $event_class,
                static function ( object $event ) use ( &$dispatched_events ): void {
                    $dispatched_events[] = $event;
                }
            );
        }

        $tournament = $this->arrange_tournament_phase( 'closed', true );
        $event10 = $this->create_tournament_event( 10, 'MD' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10 ] );
        $this->fixture_repository->method( 'find_by_league_and_team' )->willReturn( [] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event10 );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $old_partner = $this->create_tournament_player( 60, 'M', 1990, 'old@test.local' );
        $new_partner = $this->create_tournament_player( 70, 'M', 1990, 'new@test.local' );
        $this->player_service->method( 'get_player' )->willReturnCallback(
            static function ( int $id ) use ( $player, $old_partner, $new_partner ) {
                return match ( $id ) {
                    10 => $player,
                    60 => $old_partner,
                    70 => $new_partner,
                    default => null,
                };
            }
        );

        // Player currently has a team entered for event 10 with old partner 60
        $old_league_team = new League_Player_Entry_DTO( 500, 55 );
        $this->league_team_repository->method( 'player_already_entered_league' )
            ->willReturnCallback(
                static function ( int $player_id, int $league_id ) use ( $old_league_team ) {
                    if ( 10 === $player_id && 1010 === $league_id ) {
                        return $old_league_team;
                    }
                    return null; // new partner 70 has not entered
                }
            );

        $old_team = $this->create_existing_doubles_team( 500, [ 10, 60 ] );
        $this->team_repository->method( 'find_by_id' )->willReturnCallback(
            static fn( int $id ) => 500 === $id ? $old_team : null
        );
        $this->team_repository->method( 'find_team_by_players' )->willReturnCallback(
            static function ( array $players ) {
                if ( in_array( 70, $players, true ) ) {
                    return 501; // new team id
                }
                return 500;
            }
        );

        $deleted_league_team_ids = [];
        $this->league_team_repository->method( 'delete' )
            ->willReturnCallback(
                static function ( int $id ) use ( &$deleted_league_team_ids ) {
                    $deleted_league_team_ids[] = $id;
                    return true;
                }
            );

        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )
            ->willReturnCallback(
                static function ( int $player_id, array $event_ids ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
                    // Partner 60 has no remaining events
                    return [];
                }
            );

        $old_partner_entry = Tournament_Entry::from_array(
            [
                'id'            => 101,
                'tournament_id' => 1,
                'player_id'     => 60,
                'status'        => Tournament_Entry::STATUS_CONFIRMED,
                'fee'           => '15.00',
            ]
        );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )
            ->willReturnCallback(
                static function ( int $t_id, int $p_id ) use ( $old_partner_entry ) {
                    if ( 60 === $p_id ) {
                        return $old_partner_entry;
                    }
                    return null;
                }
            );
        $this->tournament_entry_repository->method( 'save' )->willReturn( 1 );

        $prior_invoice = new \Racketmanager\Domain\Finance\Invoice();
        $prior_invoice->set_id( 801 );
        $this->finance_service->method( 'get_invoices_by_criteria' )
            ->willReturnCallback(
                static function ( array $criteria ) use ( $prior_invoice ) {
                    if ( 60 === ( $criteria['billable'] ?? null ) ) {
                        return [ $prior_invoice ];
                    }
                    return [];
                }
            );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )
            ->willReturnCallback(
                static function ( int $p_id ) {
                    if ( 60 === $p_id ) {
                        return 15.0; // fully paid 15.0, new fee = 0 => refund due 15.0
                    }
                    return 15.0;
                }
            );

        $created_invoices = [];
        $this->finance_service->method( 'add_player_invoice_for_tournament' )
            ->willReturnCallback(
                static function ( Tournament $t, Tournament_Invoice_Details_DTO $details ) use ( &$created_invoices ) {
                    $created_invoices[] = $details;
                    $inv = new \Racketmanager\Domain\Finance\Invoice();
                    $inv->set_id( 905 );
                    return $inv;
                }
            );

        $this->finance_service->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->willReturnCallback(
                static function ( ?int $p_id ) use ( $failing_player_id ): void {
                    if ( $failing_player_id === $p_id ) {
                        throw new \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception( 'A payment is being processed' );
                    }
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
                'partnerId'        => [ 10 => '70' ],
                'partner'          => [ 10 => 'New Partner' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        self::assertInstanceOf( Validation_Failed_Exception::class, $result );
        self::assertSame( 500, $result->getCode() );
        self::assertSame( [], $dispatched_events, 'No entry or partner events when the cancel aborts the transaction' );
    }

    public static function resubmission_cancel_failure_provider(): array {
        return [
            'partner cancel fails' => [ 60 ],
            'player cancel fails'  => [ 10 ],
        ];
    }

    public static function omitted_event_save_provider(): array {
        return [
            'league team withdrawal saved'  => [ true ],
            'league team withdrawal fails'  => [ false ],
        ];
    }

    #[DataProvider( 'omitted_event_save_provider' )]
    public function test_tournament_entry_omitted_event_with_doubles_partner_reconciles_partner_and_deduplicates( bool $save_succeeds ): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        /** @var Tournament_Partner_Removed_Event[] $dispatched_events */
        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Partner_Removed_Event::class,
            static function ( Tournament_Partner_Removed_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MD' );
        $event20 = $this->create_tournament_event( 20, 'XD' );
        $event30 = $this->create_tournament_event( 30, 'MS' );
        $events = [ $event10, $event20, $event30 ];

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( $events );
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback(
            static fn( int $id ) => match ( $id ) {
                10 => $event10,
                20 => $event20,
                30 => $event30,
                default => null,
            }
        );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $partner_a = $this->create_tournament_player( 60, 'M', 1990, 'partnerA@test.local' );
        $this->player_service->method( 'get_player' )->willReturnCallback(
            static fn( int $id ) => match ( $id ) {
                10 => $player,
                60 => $partner_a,
                default => null,
            }
        );

        // Player was in event 10 and event 20 both with partnerA (60). Player now enters ONLY event 30 (singles).
        $team10 = $this->createMock( League_Team::class );
        $team10->method( 'get_team_id' )->willReturn( 510 );
        $team10->method( 'get_league_id' )->willReturn( 1010 );
        $team20 = $this->createMock( League_Team::class );
        $team20->method( 'get_team_id' )->willReturn( 520 );
        $team20->method( 'get_league_id' )->willReturn( 1020 );

        $doubles_team10 = $this->create_existing_doubles_team( 510, [ 10, 60 ] );
        $doubles_team20 = $this->create_existing_doubles_team( 520, [ 10, 60 ] );
        $this->team_repository->method( 'find_by_id' )->willReturnCallback(
            static fn( int $id ) => match ( $id ) {
                510 => $doubles_team10,
                520 => $doubles_team20,
                default => null,
            }
        );

        $this->league_team_repository->method( 'player_already_entered_league' )->willReturn( null );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 530 );

        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )
            ->willReturnCallback(
                static function ( int $p_id, array $event_ids ) use ( $team10, $team20 ) {
                    if ( 10 === $p_id && in_array( 10, $event_ids, true ) && in_array( 20, $event_ids, true ) ) {
                        return [ $team10, $team20 ];
                    }
                    if ( 60 === $p_id ) {
                        // Partner 60 has no other active teams in this tournament
                        return [];
                    }
                    return [];
                }
            );
        $this->league_team_repository->method( 'save' )->willReturn( $save_succeeds );

        $partner_a_entry = Tournament_Entry::from_array(
            [
                'id'            => 102,
                'tournament_id' => 1,
                'player_id'     => 60,
                'status'        => Tournament_Entry::STATUS_CONFIRMED,
                'fee'           => '25.00',
            ]
        );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )
            ->willReturnCallback(
                static fn( int $t_id, int $p_id ) => 60 === $p_id ? $partner_a_entry : null
            );
        $this->tournament_entry_repository->method( 'save' )->willReturn( 1 );

        // Partner 60 is unbilled (no prior invoices)
        $this->finance_service->method( 'get_invoices_by_criteria' )->willReturn( [] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 0.0 );
        $created_invoice_player_ids = [];
        $this->finance_service->method( 'add_player_invoice_for_tournament' )->willReturnCallback(
            static function ( Tournament $t, Tournament_Invoice_Details_DTO $details ) use ( &$created_invoice_player_ids ): \Racketmanager\Domain\Finance\Invoice {
                $created_invoice_player_ids[] = $details->id;
                $invoice = new \Racketmanager\Domain\Finance\Invoice();
                $invoice->set_id( 906 );

                return $invoice;
            }
        );

        // Submit entry with only event 30, omitting events 10 and 20
        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '10,20,30',
                'event'            => [ '30' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        self::assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        self::assertNotContains( 60, $created_invoice_player_ids, 'Unbilled partner must not receive an invoice' );

        if ( ! $save_succeeds ) {
            self::assertSame( [], $dispatched_events, 'No partner event when the withdrawn league team save fails' );
            self::assertSame( Tournament_Entry::STATUS_CONFIRMED, $partner_a_entry->get_status() );
            return;
        }

        // Event should be dispatched ONCE for partner 60, grouping both removed event names
        self::assertCount( 1, $dispatched_events );
        self::assertSame( 60, $dispatched_events[0]->partner_id );
        self::assertSame( [ $event10->get_name(), $event20->get_name() ], $dispatched_events[0]->event_names );
        self::assertSame( 0.0, $dispatched_events[0]->refund_amount );
        self::assertSame( [], $dispatched_events[0]->remaining_events );
        self::assertSame( Tournament_Entry::STATUS_WITHDRAWN, $partner_a_entry->get_status() );
    }

    public function test_tournament_entry_partner_retains_entry_with_recalculated_fee_when_other_events_remain(): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        /** @var Tournament_Partner_Removed_Event[] $dispatched_events */
        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Partner_Removed_Event::class,
            static function ( Tournament_Partner_Removed_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10 = $this->create_tournament_event( 10, 'MD' );
        $event11 = $this->create_tournament_event( 11, 'MS' );
        $events = [ $event10, $event11 ];

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( $events );
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback(
            static fn( int $id ) => 10 === $id ? $event10 : $event11
        );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $old_partner = $this->create_tournament_player( 60, 'M', 1990, 'old@test.local' );
        $new_partner = $this->create_tournament_player( 70, 'M', 1990, 'new@test.local' );
        $this->player_service->method( 'get_player' )->willReturnCallback(
            static fn( int $id ) => match ( $id ) {
                10 => $player,
                60 => $old_partner,
                70 => $new_partner,
                default => null,
            }
        );

        // Player currently has a team entered for event 10 with old partner 60
        $old_league_team2 = new League_Player_Entry_DTO( 500, 55 );
        $this->league_team_repository->method( 'player_already_entered_league' )
            ->willReturnCallback(
                static function ( int $p_id, int $l_id ) use ( $old_league_team2 ) {
                    if ( 10 === $p_id && 1010 === $l_id ) {
                        return $old_league_team2;
                    }
                    return null;
                }
            );

        $old_team = $this->create_existing_doubles_team( 500, [ 10, 60 ] );
        $this->team_repository->method( 'find_by_id' )->willReturnCallback(
            static fn( int $id ) => 500 === $id ? $old_team : null
        );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 501 );
        $this->league_team_repository->method( 'delete' )->willReturn( true );

        // Partner 60 remains entered in event 11!
        $remaining_team = $this->createMock( League_Team::class );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )
            ->willReturnCallback(
                static function ( int $p_id, array $event_ids ) use ( $remaining_team ) {
                    if ( 60 === $p_id && in_array( 11, $event_ids, true ) ) {
                        return [ $remaining_team ];
                    }
                    return [];
                }
            );

        $old_partner_entry = Tournament_Entry::from_array(
            [
                'id'            => 101,
                'tournament_id' => 1,
                'player_id'     => 60,
                'status'        => Tournament_Entry::STATUS_CONFIRMED,
                'fee'           => '25.00',
            ]
        );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )
            ->willReturnCallback(
                static fn( int $t_id, int $p_id ) => 60 === $p_id ? $old_partner_entry : null
            );
        $this->tournament_entry_repository->method( 'save' )->willReturn( 1 );

        // Partner paid 25.0, new fee for 1 event = 10.0 + 5.0 comp fee = 15.0 => refund 10.0
        $prior_invoice = new \Racketmanager\Domain\Finance\Invoice();
        $prior_invoice->set_id( 801 );
        $this->finance_service->method( 'get_invoices_by_criteria' )->willReturn( [ $prior_invoice ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )
            ->willReturnCallback( static fn( int $p_id ) => 60 === $p_id ? 25.0 : 0.0 );

        $this->finance_service->method( 'add_player_invoice_for_tournament' )
            ->willReturnCallback(
                static function ( Tournament $t, Tournament_Invoice_Details_DTO $details ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
                    $inv = new \Racketmanager\Domain\Finance\Invoice();
                    $inv->set_id( 920 );
                    return $inv;
                }
            );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
                'partnerId'        => [ 10 => '70' ],
                'partner'          => [ 10 => 'New Partner' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        self::assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        self::assertCount( 1, $dispatched_events );
        self::assertSame( 60, $dispatched_events[0]->partner_id );
        self::assertSame( [ $event10->get_name() ], $dispatched_events[0]->event_names );
        self::assertSame( [ $event11->get_name() ], $dispatched_events[0]->remaining_events );
        self::assertSame( 10.0, $dispatched_events[0]->refund_amount );
        self::assertSame( Tournament_Entry::STATUS_CONFIRMED, $old_partner_entry->get_status() );
        self::assertSame( 15, $old_partner_entry->get_fee() );
    }

    /**
     * Arrange and execute a full-withdrawal scenario with an optional doubles partner.
     *
     * @param string $withdrawal_event_type Event type of the event being withdrawn.
     * @param array<int> $remaining_event_ids Event identifiers in which the partner remains active.
     * @param float $paid_total Paid invoice total for the partner.
     * @param array $prior_invoices Existing invoices found for the partner.
     * @param bool $has_withdrawal_team Whether the withdrawing player has an active team row.
     * @param bool $invoice_created Whether invoice creation succeeds.
     * @param bool $partner_save_succeeds Whether the partner entry persists.
     * @return array<string, mixed>
     */
    private function run_partner_withdrawal_scenario(
        string $withdrawal_event_type,
        array $remaining_event_ids,
        float $paid_total,
        array $prior_invoices,
        bool $has_withdrawal_team = true,
        bool $invoice_created = true,
        bool $partner_save_succeeds = true
    ): array {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher = $dispatcher;
        $this->service = $this->create_competition_entry_service();

        $dispatched_events = [];
        $dispatcher->subscribe(
            Tournament_Partner_Removed_Event::class,
            static function ( Tournament_Partner_Removed_Event $event ) use ( &$dispatched_events ): void {
                $dispatched_events[] = $event;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $events     = [ $this->create_tournament_event( 10, $withdrawal_event_type ) ];
        if ( in_array( 11, $remaining_event_ids, true ) ) {
            $events[] = $this->create_tournament_event( 11, 'MS' );
        }
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( $events );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 7.25, 'competition' => 2.50 ] );

        $withdrawing_player = $this->create_tournament_player( 50, 'M', 1990, 'withdrawing@test.local' );
        $partner            = $this->create_tournament_player( 60, 'M', 1990, 'partner@test.local' );
        $this->player_service->method( 'get_player' )->willReturnCallback(
            static fn( $player_id ) => 50 === (int) $player_id ? $withdrawing_player : $partner
        );

        $partner_entry = Tournament_Entry::from_array(
            [
                'id'            => 101,
                'tournament_id' => 1,
                'player_id'     => 60,
                'status'        => Tournament_Entry::STATUS_CONFIRMED,
                'fee'           => '15.00',
            ]
        );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )
            ->willReturnCallback( static fn( $tournament_id, $player_id ) => 60 === (int) $player_id ? $partner_entry : null );
        $partner_entry_saved = false;
        $this->tournament_entry_repository->method( 'save' )
            ->willReturnCallback(
                static function ( Tournament_Entry $entry ) use ( &$partner_entry_saved, $partner_save_succeeds ): int|bool {
                    $partner_entry_saved = 60 === $entry->get_player_id();
                    return $partner_entry_saved && ! $partner_save_succeeds ? false : ( $entry->get_id() ?? 101 );
                }
            );

        $withdrawal_team = $this->createMock( League_Team::class );
        $withdrawal_team->method( 'get_team_id' )->willReturn( 500 );
        $remaining_team = $this->createMock( League_Team::class );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )
            ->willReturnCallback(
                static function ( int $player_id, array $event_ids ) use ( $has_withdrawal_team, $remaining_event_ids, $withdrawal_team, $remaining_team ): array {
                    if ( 50 === $player_id && $has_withdrawal_team && [ 10 ] === $event_ids ) {
                        return [ $withdrawal_team ];
                    }
                    if ( 60 === $player_id && count( array_intersect( $event_ids, $remaining_event_ids ) ) > 0 ) {
                        return [ $remaining_team ];
                    }
                    return [];
                }
            );
        $this->league_team_repository->method( 'save' )->willReturn( true );

        if ( 'D' === substr( $withdrawal_event_type, 1, 1 ) && $has_withdrawal_team ) {
            $team = $this->create_existing_doubles_team( 500, [ 50, 60 ] );
            $this->team_repository->method( 'find_by_id' )->willReturn( $team );
        }

        $this->finance_service->method( 'get_tournament_paid_total_for_player' )
            ->willReturnCallback( static fn( $player_id ) => 60 === (int) $player_id ? $paid_total : 0.0 );
        $this->finance_service->method( 'get_invoices_by_criteria' )
            ->willReturnCallback(
                static function ( array $criteria ) use ( $prior_invoices ): array {
                    self::assertSame( [ 'billable' => 60, 'type' => 'player', 'competition' => 1, 'season' => 2026 ], $criteria );
                    return $prior_invoices;
                }
            );
        $invoice_details = [];
        $finance_calls = [];
        $this->finance_service->method( 'add_player_invoice_for_tournament' )
            ->willReturnCallback(
                static function ( Tournament $invoice_tournament, Tournament_Invoice_Details_DTO $details ) use ( &$invoice_details, &$finance_calls, $invoice_created ): \Racketmanager\Domain\Finance\Invoice|bool {
                    $invoice_details[] = $details;
                    $finance_calls[] = 'add:' . $details->id;
                    if ( 60 === $details->id && ! $invoice_created ) {
                        return false;
                    }
                    $invoice = new \Racketmanager\Domain\Finance\Invoice();
                    $invoice->set_id( 60 === $details->id ? 900 : 901 );
                    return $invoice;
                }
            );
        $cancelled_players = [];
        $excluded_invoice_ids = [];
        $this->finance_service->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->willReturnCallback(
                static function ( ?int $player_id, Tournament $invoice_tournament, ?int $except_invoice_id = null ) use ( &$cancelled_players, &$excluded_invoice_ids, &$finance_calls ): void {
                    $cancelled_players[] = $player_id;
                    if ( 60 === $player_id ) {
                        $excluded_invoice_ids[] = $except_invoice_id;
                    }
                    $finance_calls[] = 'cancel:' . $player_id;
                }
            );
        $this->finance_service->method( 'cancel_player_invoices_by_tournament' )
            ->willReturnCallback(
                static function ( ?int $player_id, Tournament $invoice_tournament, ?int $except_invoice_id = null ) use ( &$cancelled_players, &$excluded_invoice_ids, &$finance_calls ): void {
                    $cancelled_players[] = $player_id;
                    if ( 60 === $player_id ) {
                        $excluded_invoice_ids[] = $except_invoice_id;
                    }
                    $finance_calls[] = 'cancel:' . $player_id;
                }
            );

        $shortcodes = $this->view_renderer;
        $shortcodes->method( 'render_to_string' )->willReturn( 'withdrawal-body' );

        $this->service->confirm_tournament_withdrawal( 1, 50 );

        return [
            'events'               => $dispatched_events,
            'partner_entry'        => $partner_entry,
            'partner_entry_saved'  => $partner_entry_saved,
            'invoices'             => $invoice_details,
            'cancelled_players'    => $cancelled_players,
            'excluded_invoice_ids' => $excluded_invoice_ids,
            'finance_calls'        => $finance_calls,
            'withdrawing_player'   => $withdrawing_player,
        ];
    }
    public function test_confirm_tournament_withdrawal_with_fractional_refund_amount(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );

        $player = $this->create_tournament_player( 50, 'M', 1990, 'withdrawing@test.local' );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $entry = new \Racketmanager\Domain\Tournament\Tournament_Entry();
        $entry->set_id( 99 );
        $entry->set_tournament_id( 1 );
        $entry->set_player_id( 50 );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $entry );
        $this->tournament_entry_repository->method( 'save' )->willReturn( 1 );

        $withdrawal_team = $this->createMock( League_Team::class );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )->willReturn( [ $withdrawal_team ] );
        $this->league_team_repository->method( 'save' )->willReturn( true );

        // Mock finance service to return 15.25 for a payment
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 15.25 );
        $refund_invoice = new Invoice();
        $refund_invoice->set_id( 777 );
        $calls = [];
        $this->finance_service->expects( $this->once() )->method( 'add_player_invoice_for_tournament' )
            ->willReturnCallback(
                function ( $t, $details ) use ( &$calls, $refund_invoice ) {
                    $calls[] = 'create';
                    $this->assertSame( 15.25, $details->paid );
                    return $refund_invoice;
                }
            );
        $this->finance_service->expects( $this->once() )->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->willReturnCallback(
                function ( $pid, $t, $except ) use ( &$calls ) {
                    $calls[] = 'cancel';
                    $this->assertSame( 777, $except );
                }
            );

        $shortcodes = $this->view_renderer;
        $shortcodes->method( 'render_to_string' )->willReturn( 'withdrawal-body' );
        $this->service = $this->create_competition_entry_service();

        $refund = $this->service->confirm_tournament_withdrawal( 1, 50 );

        $this->assertSame( -15.25, $refund );
        $this->assertSame( [ 'create', 'cancel' ], $calls );
    }

    public function test_confirm_tournament_withdrawal_with_small_fractional_refund_amount(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $event = $this->create_tournament_event( 10, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );

        $player = $this->create_tournament_player( 50, 'M', 1990, 'withdrawing@test.local' );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $entry = new \Racketmanager\Domain\Tournament\Tournament_Entry();
        $entry->set_id( 99 );
        $entry->set_tournament_id( 1 );
        $entry->set_player_id( 50 );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $entry );
        $this->tournament_entry_repository->method( 'save' )->willReturn( 1 );

        $withdrawal_team = $this->createMock( League_Team::class );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )->willReturn( [ $withdrawal_team ] );
        $this->league_team_repository->method( 'save' )->willReturn( true );

        // Mock finance service to return 0.40 for a payment
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 0.40 );
        $refund_invoice = new Invoice();
        $refund_invoice->set_id( 777 );
        $calls = [];
        $this->finance_service->expects( $this->once() )->method( 'add_player_invoice_for_tournament' )
            ->willReturnCallback(
                function ( $t, $details ) use ( &$calls, $refund_invoice ) {
                    $calls[] = 'create';
                    $this->assertSame( 0.40, $details->paid );
                    return $refund_invoice;
                }
            );
        $this->finance_service->expects( $this->once() )->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->willReturnCallback(
                function ( $pid, $t, $except ) use ( &$calls ) {
                    $calls[] = 'cancel';
                    $this->assertSame( 777, $except );
                }
            );

        $shortcodes = $this->view_renderer;
        $shortcodes->method( 'render_to_string' )->willReturn( 'withdrawal-body' );
        $this->service = $this->create_competition_entry_service();

        $refund = $this->service->confirm_tournament_withdrawal( 1, 50 );

        $this->assertSame( -0.40, $refund );
        $this->assertSame( [ 'create', 'cancel' ], $calls );
    }

    public function test_confirm_tournament_withdrawal_throws_and_keeps_invoices_when_refund_invoice_not_created(): void {
        $this->arrange_paid_withdrawal( true );
        $this->finance_service->method( 'add_player_invoice_for_tournament' )->willReturn( false );
        $this->finance_service->expects( $this->never() )->method( 'cancel_player_invoices_after_cancelling_intents' );
        $this->mailer_override = $this->createMock( Mailer_Interface::class );
        $this->mailer_override->expects( $this->never() )->method( 'send' );
        $this->service = $this->create_competition_entry_service();

        $this->expectException( \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception::class );
        $this->service->confirm_tournament_withdrawal( 1, 50 );
    }

    public function test_confirm_tournament_withdrawal_throws_before_team_or_finance_work_when_entry_save_fails(): void {
        $this->arrange_paid_withdrawal( true );
        $entry = $this->createMock( \Racketmanager\Domain\Tournament\Tournament_Entry::class );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $entry );
        $this->tournament_entry_repository->method( 'save' )->willReturn( false );
        $this->league_team_repository->expects( $this->never() )->method( 'save' );
        $this->finance_service->expects( $this->never() )->method( 'add_player_invoice_for_tournament' );
        $this->finance_service->expects( $this->never() )->method( 'cancel_player_invoices_after_cancelling_intents' );

        $this->expectException( \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception::class );
        $this->service->confirm_tournament_withdrawal( 1, 50 );
    }

    public function test_confirm_tournament_withdrawal_does_not_touch_invoices_when_team_save_fails(): void {
        $this->arrange_paid_withdrawal( false );
        $this->finance_service->expects( $this->never() )->method( 'add_player_invoice_for_tournament' );
        $this->finance_service->expects( $this->never() )->method( 'cancel_player_invoices_after_cancelling_intents' );

        $this->expectException( \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception::class );
        $this->service->confirm_tournament_withdrawal( 1, 50 );
    }

    private function arrange_paid_withdrawal( bool $team_saved ): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $this->create_tournament_event( 10, 'MS' ) ] );
        $this->player_service->method( 'get_player' )->willReturn( $this->create_tournament_player( 50, 'M', 1990, 'withdrawing@test.local' ) );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )->willReturn( [ $this->createMock( League_Team::class ) ] );
        $this->league_team_repository->method( 'save' )->willReturn( $team_saved );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 20.0 );
        $this->view_renderer->method( 'render_to_string' )->willReturn( 'body' );
        $this->service = $this->create_competition_entry_service();
    }

    private function create_hydrated_tournament_event( int $id, string $type = 'MS', ?int $age_limit = null, int $age_offset = 0, string $season = '2026' ): Event {
        $raw                 = new stdClass();
        $raw->id             = $id;
        $raw->name           = 'Tournament Event ' . $id;
        $raw->type           = $type;
        $raw->num_rubbers    = 1;
        $raw->seasons        = json_encode( [ [ 'name' => $season ] ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
        $raw->competition_id = 1;
        $raw->settings       = array(
            'age_limit'          => $age_limit,
            'age_offset'         => $age_offset,
            'match_days_allowed' => [ '1' => '1', '2' => '1' ],
            'primary_league'     => 1000 + $id,
            'league_index'       => [ ( 1000 + $id ) => '1' ],
        );
        return Event::from_object( $raw );
    }

    public function test_tournament_entry_rejects_resubmission_when_player_has_active_entry_in_hidden_disallowed_event(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $tournament->set_entry_events( [ 10 ] ); // Event 11 is disallowed

        $event10 = $this->create_hydrated_tournament_event( 10, 'MS' );
        $event11 = $this->create_hydrated_tournament_event( 11, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10, $event11 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback( fn( $id ) => 10 === (int) $id ? $event10 : $event11 );

        $player = $this->create_tournament_player( 70, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        // Player has an active existing team in disallowed event 11
        $disallowed_team = $this->createMock( League_Team::class );
        $disallowed_team->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )
            ->willReturnCallback(
                function ( $player_id, array $event_ids, $season ) use ( $disallowed_team ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
                    if ( in_array( 11, $event_ids, true ) ) {
                        return [ $disallowed_team ];
                    }
                    return [];
                }
            );

        // Guard must prevent team mutation and invoice changes
        $this->league_team_repository->expects( $this->never() )->method( 'save' );
        $this->finance_service->expects( $this->never() )->method( 'cancel_player_invoices_by_tournament' );
        $this->finance_service->expects( $this->never() )->method( 'add_player_invoice_for_tournament' );
        $this->tournament_entry_repository->expects( $this->never() )->method( 'save' );

        // Form resubmission payload from filtered UI (only shows allowed event 10)
        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '70',
                'tournamentEvents' => '10',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'event', array_keys( $result->errors ) );
        $this->assertContains(
            'You have an existing entry in an event that is no longer available for this tournament. Please contact the organiser.',
            $result->messages
        );
    }

    /**
     * Builds a resubmission where the player holds (or does not hold) an active team in event 11,
     * with event 11 hidden by the supplied season and/or tournament allowlists.
     *
     * @param array|null $season_allowlist     Season entry_events (null = absent).
     * @param array|null $tournament_allowlist Tournament entry_events (null = absent).
     * @param bool       $has_active_team      Whether the player has an active team in event 11.
     */
    private function submit_resubmission_with_hidden_event( ?array $season_allowlist, ?array $tournament_allowlist, bool $has_active_team ): Tournament_Entry_Response_DTO|Validation_Failed_Exception {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        if ( null !== $tournament_allowlist ) {
            $tournament->set_entry_events( $tournament_allowlist );
        }
        $this->create_competition( [], null === $season_allowlist ? [] : [ 'entry_events' => $season_allowlist ] );

        $event10 = $this->create_hydrated_tournament_event( 10, 'MS' );
        $event11 = $this->create_hydrated_tournament_event( 11, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10, $event11 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback( fn( $id ) => 10 === (int) $id ? $event10 : $event11 );

        $player = $this->create_tournament_player( 70, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 170 );

        $player_team10 = new League_Player_Entry_DTO( 170, 501 );
        $this->league_team_repository->method( 'player_already_entered_league' )
            ->willReturnCallback( fn( $pid, $lid, $season ) => 1010 === (int) $lid ? $player_team10 : null ); // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed

        $team11 = $this->createMock( League_Team::class );
        $team11->method( 'get_profile_enum' )->willReturn( Team_Profile::ACTIVE );
        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )
            ->willReturnCallback(
                static fn( $pid, array $event_ids, $season ): array => $has_active_team && in_array( 11, $event_ids, true ) ? [ $team11 ] : [] // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
            );

        if ( $has_active_team ) {
            $this->league_team_repository->expects( $this->never() )->method( 'save' );
            $this->finance_service->expects( $this->never() )->method( 'cancel_player_invoices_by_tournament' );
            $this->finance_service->expects( $this->never() )->method( 'add_player_invoice_for_tournament' );
            $this->tournament_entry_repository->expects( $this->never() )->method( 'save' );
        } else {
            $this->finance_service->method( 'add_player_invoice_for_tournament' )->willReturn( new \Racketmanager\Domain\Finance\Invoice() );
        }

        return $this->call_service(
            $this->service,
            'request_tournament_entry',
            $this->create_tournament_entry_request(
                [
                    'playerId'         => '70',
                    'tournamentEvents' => '10',
                    'event'            => [ '10' ],
                ]
            )
        );
    }

    private function assert_hidden_event_entry_rejected( Tournament_Entry_Response_DTO|Validation_Failed_Exception $result ): void {
        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'event', array_keys( $result->errors ) );
        $this->assertContains(
            'You have an existing entry in an event that is no longer available for this tournament. Please contact the organiser.',
            $result->messages
        );
    }

    public function test_tournament_entry_rejects_resubmission_when_season_allowlist_hides_event_with_active_team(): void {
        $result = $this->submit_resubmission_with_hidden_event( [ 10 ], null, true );

        $this->assert_hidden_event_entry_rejected( $result );
    }

    public function test_tournament_entry_rejects_resubmission_when_season_allowlist_narrows_explicit_tournament_allowlist(): void {
        // Tournament allowlist still lists 11, but the season allowlist (also applied by the form) hides it.
        $result = $this->submit_resubmission_with_hidden_event( [ 10 ], [ 10, 11 ], true );

        $this->assert_hidden_event_entry_rejected( $result );
    }

    public static function hidden_event_without_active_team_provider(): array {
        return [
            'season allowlist only'          => [ [ 10 ], null ],
            'season narrows tournament list' => [ [ 10 ], [ 10, 11 ] ],
            'tournament allowlist only'      => [ null, [ 10 ] ],
        ];
    }

    #[DataProvider( 'hidden_event_without_active_team_provider' )]
    public function test_tournament_entry_allows_resubmission_when_hidden_event_has_no_active_team( ?array $season_allowlist, ?array $tournament_allowlist ): void {
        $result = $this->submit_resubmission_with_hidden_event( $season_allowlist, $tournament_allowlist, false );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
    }

    public function test_tournament_entry_withdraws_permitted_visible_event_when_explicitly_deselected(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $tournament->set_entry_events( [ 10, 11 ] ); // Both 10 and 11 allowed

        $event10 = $this->create_hydrated_tournament_event( 10, 'MS' );
        $event11 = $this->create_hydrated_tournament_event( 11, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10, $event11 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback( fn( $id ) => 10 === (int) $id ? $event10 : $event11 );

        $player = $this->create_tournament_player( 70, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        // Player previously paid 25.0 (for 2 events). Dropping to 1 event leaves fee due = -10.0 (refund outstanding).
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 25.0 );
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 170 );

        // Player already entered in event 10, and has an existing team in event 11
        $player_team10 = new League_Player_Entry_DTO( 170, 501 );
        $this->league_team_repository->method( 'player_already_entered_league' )
            ->willReturnCallback( fn( $pid, $lid, $season ) => 1010 === (int) $lid ? $player_team10 : null ); // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed

        $team11_to_withdraw = $this->createMock( League_Team::class );
        $team11_to_withdraw->method( 'get_league_id' )->willReturn( 1011 );
        $team11_to_withdraw->method( 'get_team_id' )->willReturn( 171 );
        $team11_to_withdraw->expects( $this->once() )->method( 'set_entered_state' )->with( Team_Profile::WITHDRAWN );

        $this->league_team_repository->method( 'find_player_teams_by_player_for_events' )
            ->willReturnCallback(
                function ( $pid, array $event_ids, $season ) use ( $team11_to_withdraw ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
                    if ( in_array( 11, $event_ids, true ) ) {
                        return [ $team11_to_withdraw ];
                    }
                    return [];
                }
            );

        $this->league_team_repository->expects( $this->once() )->method( 'save' )->with( $team11_to_withdraw )->willReturn( 502 );

        // Old invoice cancelled and new invoice created for event 10 only
        $this->finance_service->expects( $this->once() )->method( 'cancel_player_invoices_after_cancelling_intents' );
        $this->finance_service->expects( $this->once() )->method( 'add_player_invoice_for_tournament' )
            ->willReturn( new \Racketmanager\Domain\Finance\Invoice() );

        // User explicitly submits only event 10, omitting visible event 11
        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '70',
                'tournamentEvents' => '10,11',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
    }


    public function test_tournament_entry_resubmission_aborts_without_new_invoice_when_in_flight_payment_succeeded(): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10    = $this->create_hydrated_tournament_event( 10, 'MS' );
        $event11    = $this->create_hydrated_tournament_event( 11, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10, $event11 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback( fn( $id ) => 10 === (int) $id ? $event10 : $event11 );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 10.0 );

        $player_team10 = new League_Player_Entry_DTO( 170, 501 );
        $this->league_team_repository->method( 'player_already_entered_league' )
            ->willReturnCallback( fn( $pid, $lid, $season ) => 1010 === (int) $lid ? $player_team10 : null ); // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 170 );

        $existing = new Tournament_Entry();
        $existing->set_id( 99 );
        $existing->set_tournament_id( 1 );
        $existing->set_player_id( 10 );
        $existing->set_status( Tournament_Entry::STATUS_CONFIRMED );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $existing );

        $this->finance_service->expects( $this->once() )
            ->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->willThrowException( new \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception( 'A payment is being processed' ) );
        $this->finance_service->expects( $this->never() )->method( 'cancel_player_invoices_by_tournament' );
        $this->finance_service->expects( $this->never() )->method( 'add_player_invoice_for_tournament' );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '10,11',
                'event'            => [ '10', '11' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertSame( 500, $result->getCode() );
        $this->assertContains( 'A payment is being processed', $result->messages );
    }

    public function test_tournament_entry_resubmission_writes_league_teams_inside_transaction_and_defers_events_on_abort(): void {
        $GLOBALS['wp_stubs_get_current_user_id'] = 10;
        $spy = new class() implements \Racketmanager\Application\Ports\Transaction_Manager_Interface {
            public int $depth = 0;
            public function run( callable $work ): mixed {
                ++$this->depth;
                try {
                    return $work();
                } finally {
                    --$this->depth;
                }
            }
        };
        $this->transactions_override = $spy;
        $outside_writes              = 0;
        $inside_writes               = 0;
        $this->league_team_repository->method( 'save' )->willReturnCallback(
            static function () use ( $spy, &$outside_writes, &$inside_writes ): bool {
                if ( 0 === $spy->depth ) {
                    ++$outside_writes;
                } else {
                    ++$inside_writes;
                }
                return true;
            }
        );

        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $event10    = $this->create_hydrated_tournament_event( 10, 'MS' );
        $event11    = $this->create_hydrated_tournament_event( 11, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10, $event11 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback( fn( $id ) => 10 === (int) $id ? $event10 : $event11 );

        $player = $this->create_tournament_player( 10, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );
        $this->tournament_service->method( 'get_fees' )->willReturn( (object) [ 'event' => 10.0, 'competition' => 5.0 ] );
        $this->finance_service->method( 'get_tournament_paid_total_for_player' )->willReturn( 10.0 );

        $player_team10 = new League_Player_Entry_DTO( 170, 501 );
        $this->league_team_repository->method( 'player_already_entered_league' )
            ->willReturnCallback( fn( $pid, $lid, $season ) => 1010 === (int) $lid ? $player_team10 : null ); // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
        $this->team_repository->method( 'find_team_by_players' )->willReturn( 170 );

        $existing = new Tournament_Entry();
        $existing->set_id( 99 );
        $existing->set_tournament_id( 1 );
        $existing->set_player_id( 10 );
        $existing->set_status( Tournament_Entry::STATUS_CONFIRMED );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( $existing );

        $this->finance_service->expects( $this->once() )
            ->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->willThrowException( new \Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception( 'A payment is being processed' ) );
        $this->finance_service->expects( $this->never() )->method( 'cancel_player_invoices_by_tournament' );
        $this->finance_service->expects( $this->never() )->method( 'add_player_invoice_for_tournament' );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '10',
                'tournamentEvents' => '10,11',
                'event'            => [ '10', '11' ],
            ]
        );

        $this->service = $this->create_competition_entry_service();
        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertSame( 500, $result->getCode() );
        $this->assertContains( 'A payment is being processed', $result->messages );
        $this->assertSame( 0, $outside_writes );
        $this->assertGreaterThan( 0, $inside_writes, 'League team saves must run inside the transaction' );
    }

    public function test_tournament_entry_closed_phase_rejects_withdrawal_of_existing_entry(): void {
        $tournament = $this->create_tournament( 1, '2026', '2026-08-30' );
        $tournament->set_is_closed( true );
        $tournament->set_is_open( false );

        $event10 = $this->create_hydrated_tournament_event( 10, 'MS' );
        $event11 = $this->create_hydrated_tournament_event( 11, 'MS' );
        $this->tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event10, $event11 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturnCallback( fn( $id ) => 10 === (int) $id ? $event10 : $event11 );

        $player = $this->create_tournament_player( 70, 'M', 1990 );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $player_team10 = new League_Player_Entry_DTO( 170, 501 );
        $this->league_team_repository->method( 'player_already_entered_league' )
            ->willReturnCallback( fn( $pid, $lid, $season ) => 1010 === (int) $lid ? $player_team10 : null ); // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed

        $team11 = $this->createMock( League_Team::class );
        $this->league_team_repository->expects( $this->once() )
            ->method( 'find_player_teams_by_player_for_events' )
            ->with( 70, [ 11 ], 2026 )
            ->willReturn( [ $team11 ] );

        $this->league_team_repository->expects( $this->never() )->method( 'save' );
        $this->finance_service->expects( $this->never() )->method( 'cancel_player_invoices_by_tournament' );

        $dto = $this->create_tournament_entry_request(
            [
                'playerId'         => '70',
                'tournamentEvents' => '10,11',
                'event'            => [ '10' ],
            ]
        );

        $result = $this->call_service( $this->service, 'request_tournament_entry', $dto );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $result );
        $this->assertContains( 'event', array_keys( $result->errors ) );
        $this->assertContains(
            'Existing entries cannot be withdrawn after entries close',
            $result->messages
        );
    }

    /**
     * @return array{0: list<\Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event>, 1: array<int, array{0: string, 1: array}>}
     */
    private function capture_entry_emails(): array {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $captured   = new \ArrayObject();
        $rendered   = new \ArrayObject();
        $dispatcher->subscribe(
            \Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event::class,
            function ( $event ) use ( $captured ): void {
                $captured[] = $event;
            }
        );
        $renderer = $this->createMock( \Racketmanager\Application\Ports\View_Renderer_Interface::class );
        $renderer->method( 'render_to_string' )->willReturnCallback(
            function ( string $path, $args ) use ( $rendered ): string {
                $rendered[] = array( $path, $args );
                return '<p>Entry for ' . ( $args['club'] ?? '' ) . ' – café ✓ ' . ( $args['comments'] ?? '' ) . '</p>';
            }
        );
        $this->view_renderer    = $renderer;
        $this->event_dispatcher = $dispatcher;
        $this->service          = $this->create_competition_entry_service();
        return array( $captured, $rendered );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'entry_form_templates' )]
    public function test_send_entry_form_dispatches_rendered_snapshot_without_direct_mail( string $template ): void {
        [ $captured, $rendered ] = $this->capture_entry_emails();
        $this->player_service->method( 'get_match_secretary_details' )->willReturn( $this->create_tournament_player( 5, 'M', 1980, 'sam@test.local' ) );
        $this->option_service->method( 'get_site_name' )->willReturn( 'Test Tennis' );
        $entry = (object) array( 'season' => 2026, 'competition' => (object) array( 'name' => 'Summer' ), 'club_name' => 'Test Club', 'comments' => 'Need Sunday ✓' );
        $headers = array( 'From: League <league@test.local>', 'cc: League <league@test.local>' );

        $this->service->send_entry_form( 1, array( 'x' => 1 ), $entry, 'league@test.local', $template, 'Subject Z', $headers );

        $this->assertCount( 1, $captured );
        $event = $captured[0];
        $this->assertSame( 'Player 5 <sam@test.local> ', $event->email_to );
        $this->assertSame( 'Subject Z', $event->email_subject );
        $this->assertSame( $headers, $event->headers );
        $this->assertSame( '<p>Entry for Test Club – café ✓ Need Sunday ✓</p>', $event->email_message );
        $this->assertSame( 'email/' . $template, $rendered[0][0] );
        $this->assertSame( 'Test Tennis', $rendered[0][1]['organisation'] );
        $this->assertSame( 'league@test.local', $rendered[0][1]['contact_email'] );
        $this->assertSame( 2026, $rendered[0][1]['season'] );
        $this->assertSame( 'Summer', $rendered[0][1]['competition_name'] );
    }

    public static function secretary_routing_cases(): array {
        return array(
            'valid secretary'          => array( 'sam@test.local', 'cup@test.local', 'Player 5 <sam@test.local> ', 0, true ),
            'missing secretary email'  => array( '', 'cup@test.local', 'cup@test.local', 1, true ),
            'invalid secretary email'  => array( 'not-an-email', 'cup@test.local', 'cup@test.local', 1, true ),
            'both absent'              => array( '', '', '', 1, false ),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'secretary_routing_cases' )]
    public function test_send_entry_form_routing_guards( string $sec_email, string $from, string $expected_to, int $log_calls, bool $dispatched ): void {
        [ $captured ] = $this->capture_entry_emails_with_logger( $log_calls );
        $this->player_service->method( 'get_match_secretary_details' )->willReturn( $this->create_tournament_player( 5, 'M', 1980, $sec_email ) );
        $this->option_service->method( 'get_site_name' )->willReturn( 'Test Tennis' );
        $entry = (object) array( 'season' => 2026, 'competition' => (object) array( 'name' => 'Cup' ), 'club_name' => 'Test Club', 'comments' => '' );

        $this->service->send_entry_form( 1, array(), $entry, $from, 'cup-entry', 'Subj', array() );

        $this->assertCount( $dispatched ? 1 : 0, $captured );
        if ( $dispatched ) {
            $this->assertSame( $expected_to, $captured[0]->email_to );
            $this->assertStringNotContainsString( '<>', $captured[0]->email_to );
        }
    }

    private function capture_entry_emails_with_logger( int $log_calls ): array {
        $logger = $this->createMock( \Racketmanager\Application\Ports\Logger_Interface::class );
        $logger->expects( $this->exactly( $log_calls ) )->method( 'error' );
        $this->logger_override = $logger;
        return $this->capture_entry_emails();
    }

    public static function secretary_lookup_exception_cases(): array {
        return array(
            'no role assignment' => array( new \Racketmanager\Domain\Club\Exceptions\Role_Assignment_Not_Found_Exception( 'none' ), 'cup@test.local', 'cup@test.local', 1, true ),
            'no player'          => array( new \Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception( 'none' ), 'cup@test.local', 'cup@test.local', 1, true ),
            'no role, no from'   => array( new \Racketmanager\Domain\Club\Exceptions\Role_Assignment_Not_Found_Exception( 'none' ), '', '', 1, false ),
            'malformed from'     => array( new \Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception( 'none' ), 'bad@@', '', 1, false ),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'secretary_lookup_exception_cases' )]
    public function test_send_entry_form_handles_secretary_lookup_exceptions( \Throwable $ex, string $from, string $expected_to, int $log_calls, bool $dispatched ): void {
        [ $captured ] = $this->capture_entry_emails_with_logger( $log_calls );
        $this->player_service->method( 'get_match_secretary_details' )->willThrowException( $ex );
        $this->option_service->method( 'get_site_name' )->willReturn( 'Test Tennis' );
        $entry = (object) array( 'season' => 2026, 'competition' => (object) array( 'name' => 'Cup' ), 'club_name' => 'Test Club', 'comments' => '' );

        $this->service->send_entry_form( 1, array(), $entry, $from, 'cup-entry', 'Subj', array() );

        $this->assertCount( $dispatched ? 1 : 0, $captured );
        if ( $dispatched ) {
            $this->assertSame( $expected_to, $captured[0]->email_to );
        }
    }

    public static function confirmation_email_header_cases(): array {
        return array(
            'empty'     => array( '' ),
            'malformed' => array( 'not-an-email' ),
            'spaces'    => array( '   ' ),
        );
    }

    public static function padded_confirmation_email_header_cases(): array {
        return array(
            'padded valid' => array( ' cup@test.local ' ),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'padded_confirmation_email_header_cases' )]
    public function test_request_cup_entry_trims_padded_confirmation_email_in_headers( string $confirmation ): void {
        $capture = $this->arrange_entry_email_capture();
        $this->option_service = $this->createMock( Option_Service::class );
        $this->option_service->method( 'get_site_name' )->willReturn( 'Test Tennis' );
        $this->option_service->method( 'get_confirmation_email' )->willReturnMap(
            [
                [ 'cup', $confirmation ],
                [ 'league', 'league@test.local' ],
            ]
        );
        $this->event_dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher->subscribe(
            \Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event::class,
            function ( object $event ) use ( $capture ): void {
                $capture->emails[] = $event;
            }
        );
        $this->service = $this->create_competition_entry_service();
        $competition   = $this->create_competition();
        $competition->set_is_open( true );
        $event = $this->create_event( 10 );
        $event->set_type( 'LD' );
        $event->set_primary_league( 100 );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_entry_events' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1', 1, 'XD' ) );
        $this->setup_match_secretary_and_notifications();

        $request = Competition_Entry_Request_Factory::cup(
            [
                'competitionId' => '1',
                'season' => '2026',
                'clubId' => '1',
                'acceptance' => '1',
                'event' => [ 10 ],
                'team' => [ 10 => 101 ],
                'captain' => [ 10 => 'Alice' ],
                'captainId' => [ 10 => '1' ],
                'contactno' => [ 10 => '0123456789' ],
                'contactemail' => [ 10 => 'alice@test.local' ],
                'matchday' => [ 10 => 1 ],
                'matchtime' => [ 10 => '19:00:00' ],
            ]
        );

        $this->assertTrue( $this->call_service( $this->service, 'request_cup_entry', $request ) );
        $this->assertCount( 1, $capture->emails );
        $this->assertSame( 'Match Secretary <secretary@test.local> ', $capture->emails[0]->email_to );
        $this->assertCount( 2, $capture->emails[0]->headers );
        $this->assertStringContainsString( 'Cup Secretary <cup@test.local>', $capture->emails[0]->headers[0] );
        $this->assertStringContainsString( 'Cup Secretary <cup@test.local>', $capture->emails[0]->headers[1] );
        $this->assertStringNotContainsString( '<>', $capture->emails[0]->headers[0] );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'confirmation_email_header_cases' )]
    public function test_request_league_entry_omits_headers_for_invalid_confirmation_email( string $confirmation ): void {
        $capture = $this->arrange_entry_email_capture();
        $logger  = $this->createMock( \Racketmanager\Application\Ports\Logger_Interface::class );
        $logger->expects( $this->once() )->method( 'error' )->with(
            'League entry email: confirmation email missing or invalid, From/CC headers omitted',
            [ 'club_id' => 1 ]
        );
        $this->logger_override = $logger;
        $this->option_service  = $this->createMock( Option_Service::class );
        $this->option_service->method( 'get_site_name' )->willReturn( 'Test Tennis' );
        $this->option_service->method( 'get_confirmation_email' )->willReturnMap(
            [
                [ 'league', $confirmation ],
                [ 'cup', 'cup@test.local' ],
            ]
        );
        $this->event_dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher->subscribe(
            \Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event::class,
            function ( object $event ) use ( $capture ): void {
                $capture->emails[] = $event;
            }
        );
        $this->setup_match_secretary_and_notifications();
        $this->service = $this->create_competition_entry_service();
        $this->create_competition( [], [ 'entry_events' => [ 10 ] ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $this->create_league_entry_data() ) );

        $this->assertTrue( $result );
        $this->assertCount( 1, $capture->emails );
        $this->assertSame( 'Match Secretary <secretary@test.local> ', $capture->emails[0]->email_to );
        $this->assertSame( [], $capture->emails[0]->headers );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'confirmation_email_header_cases' )]
    public function test_request_cup_entry_omits_headers_for_invalid_confirmation_email( string $confirmation ): void {
        $this->league_team_repository->method( 'save' )->willReturn( 1 );
        $capture = $this->arrange_entry_email_capture();
        $logger  = $this->createMock( \Racketmanager\Application\Ports\Logger_Interface::class );
        $logger->expects( $this->once() )->method( 'error' )->with(
            'Cup entry email: confirmation email missing or invalid, From/CC headers omitted',
            [ 'club_id' => 1 ]
        );
        $this->logger_override = $logger;
        $this->option_service  = $this->createMock( Option_Service::class );
        $this->option_service->method( 'get_site_name' )->willReturn( 'Test Tennis' );
        $this->option_service->method( 'get_confirmation_email' )->willReturn( $confirmation );
        $this->event_dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher->subscribe(
            \Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event::class,
            function ( object $event ) use ( $capture ): void {
                $capture->emails[] = $event;
            }
        );
        $this->service = $this->create_competition_entry_service();
        $competition   = $this->create_competition();
        $competition->set_is_open( true );
        $event = $this->create_event( 10 );
        $event->set_type( 'LD' );
        $event->set_primary_league( 100 );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_entry_events' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1', 1, 'XD' ) );
        $this->setup_match_secretary_and_notifications();

        $request = Competition_Entry_Request_Factory::cup(
            [
                'competitionId' => '1',
                'season' => '2026',
                'clubId' => '1',
                'acceptance' => '1',
                'event' => [ 10 ],
                'team' => [ 10 => 101 ],
                'captain' => [ 10 => 'Alice' ],
                'captainId' => [ 10 => '1' ],
                'contactno' => [ 10 => '0123456789' ],
                'contactemail' => [ 10 => 'alice@test.local' ],
                'matchday' => [ 10 => 1 ],
                'matchtime' => [ 10 => '19:00:00' ],
            ]
        );

        $this->assertTrue( $this->call_service( $this->service, 'request_cup_entry', $request ) );
        $this->assertCount( 1, $capture->emails );
        $this->assertSame( 'Match Secretary <secretary@test.local> ', $capture->emails[0]->email_to );
        $this->assertSame( [], $capture->emails[0]->headers );
    }

    public static function entry_form_templates(): array {
        return array( 'league' => array( 'league-entry' ), 'cup' => array( 'cup-entry' ) );
    }

    public function test_entry_submitted_event_round_trips_realistic_unicode_html(): void {
        $html  = '<html><body><style>td{color:#333}</style><a href="https://x.test/a?b=1&c=2">Link</a> café – ✓ 日本 "quoted" ' . str_repeat( '<tr><td>Row ü</td></tr>', 400 ) . '</body></html>';
        $event = new \Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event( 'Zoë <z@test.local> ', 'Sub ✓', $html, array( 'From: A <a@t.local>', 'cc: B <b@t.local>' ), new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $serializer = new \Racketmanager\Infrastructure\Events\Json_Domain_Event_Serializer();
        $copy = $serializer->deserialize( $serializer->serialize( $event ) );
        $this->assertInstanceOf( \Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event::class, $copy );
        $this->assertSame( $html, $copy->email_message );
        $this->assertSame( $event->email_to, $copy->email_to );
        $this->assertSame( $event->headers, $copy->headers );
    }

    /**
     * Subscribe a collector for entry emails and capture rendered templates.
     *
     * @return object{emails: list<object>, rendered: list<array>}
     */
    private function arrange_entry_email_capture(): object {
        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( $this->never() )->method( 'send' );
        $this->mailer_override = $mailer;
        $collector             = new \stdClass();
        $collector->emails     = [];
        $collector->rendered   = [];
        $renderer              = $this->createMock( \Racketmanager\Application\Ports\View_Renderer_Interface::class );
        $renderer->method( 'render_to_string' )->willReturnCallback(
            function ( string $path, $args ) use ( $collector ): string {
                $collector->rendered[] = [ $path, $args ];
                return '<p>' . $path . '</p>';
            }
        );
        $this->view_renderer = $renderer;
        return $collector;
    }

    public function test_tournament_entry_dispatches_rendered_confirmation_through_public_flow(): void {
        $capture = $this->arrange_entry_email_capture();
        $this->option_service->method( 'get_site_name' )->willReturn( 'Test Tennis' );
        $this->option_service->method( 'get_site_url' )->willReturn( 'https://example.com' );
        $collector = $this->arrange_club_entry_request( 15.50 );
        $this->event_dispatcher->subscribe(
            \Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event::class,
            function ( object $event ) use ( $capture ): void {
                $capture->emails[] = $event;
            }
        );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( null );
        $this->tournament_entry_repository->method( 'save' )->willReturn( 77 );

        $this->request_club_entry();

        $this->assertNotEmpty( $collector->events );
        $this->assertCount( 1, $capture->emails );
        $email = $capture->emails[0];
        $this->assertStringStartsWith( 'Player 10 <', $email->email_to );
        $this->assertStringContainsString( 'Test Tennis - ', $email->email_subject );
        $this->assertStringContainsString( 'Tournament Entry', $email->email_subject );
        $this->assertCount( 2, $email->headers );
        $this->assertStringContainsString( 'Tournament Secretary <league@test.local>', $email->headers[0] );
        $this->assertStringContainsString( 'Tournament Secretary <league@test.local>', $email->headers[1] );
        $this->assertSame( '<p>email/tournament-entry</p>', $email->email_message );
        $this->assertSame( 'email/tournament-entry', $capture->rendered[0][0] );
        foreach ( [ 'player', 'tournament_entries', 'tournament_link', 'action_url', 'club', 'comments' ] as $key ) {
            $this->assertArrayHasKey( $key, $capture->rendered[0][1] );
        }
        $this->assertSame( 'league@test.local', $capture->rendered[0][1]['contact_email'] );
    }

    public function test_tournament_entry_without_updates_dispatches_no_entry_email(): void {
        $capture = $this->arrange_entry_email_capture();
        $existing_team = new League_Player_Entry_DTO( 500, 600 );
        $this->arrange_club_entry_request( 15.50, $existing_team );
        $this->event_dispatcher->subscribe(
            \Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event::class,
            function ( object $event ) use ( $capture ): void {
                $capture->emails[] = $event;
            }
        );
        $this->tournament_entry_repository->method( 'find_by_tournament_and_player' )->willReturn( null );
        $this->tournament_entry_repository->method( 'save' )->willReturn( 77 );

        $result = $this->request_club_entry();

        $this->assertInstanceOf( Tournament_Entry_Response_DTO::class, $result );
        $this->assertSame( 3, $result->status );
        $this->assertSame( [], $capture->emails );
        $this->assertSame( [], $capture->rendered );
    }

    public function test_request_league_entry_dispatches_league_email_through_public_flow(): void {
        $capture = $this->arrange_entry_email_capture();
        $this->option_service->method( 'get_site_name' )->willReturn( 'Test Tennis' );
        $this->event_dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher->subscribe(
            \Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event::class,
            function ( object $event ) use ( $capture ): void {
                $capture->emails[] = $event;
            }
        );
        $this->setup_match_secretary_and_notifications();
        $this->service = $this->create_competition_entry_service();
        $this->create_competition( [], [ 'entry_events' => [ 10 ] ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $this->create_event( 10 ) );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1' ), $this->create_mock_team( 102, 'Club Team 2' ) );

        $result = $this->call_service( $this->service, 'request_league_entry', Competition_Entry_Request_Factory::league( $this->create_league_entry_data() ) );

        $this->assertTrue( $result );
        $this->assertCount( 1, $capture->emails );
        $email = $capture->emails[0];
        $this->assertSame( 'Match Secretary <secretary@test.local> ', $email->email_to );
        $this->assertStringStartsWith( 'Test Tennis - ', $email->email_subject );
        $this->assertStringContainsString( 'League Entry - ', $email->email_subject );
        $this->assertCount( 2, $email->headers );
        $this->assertStringContainsString( 'League Secretary <league@test.local>', $email->headers[0] );
        $this->assertStringContainsString( 'League Secretary <league@test.local>', $email->headers[1] );
        $this->assertSame( 'email/league-entry', $capture->rendered[0][0] );
        $this->assertSame( '<p>email/league-entry</p>', $email->email_message );
        $this->assertArrayHasKey( 'event_entries', $capture->rendered[0][1] );
    }

    private function run_cup_entry_for_new_league_team(): bool {
        $this->arrange_entry_email_capture();
        $this->option_service = $this->createMock( Option_Service::class );
        $this->option_service->method( 'get_site_name' )->willReturn( 'Test Tennis' );
        $this->option_service->method( 'get_confirmation_email' )->willReturn( 'cup@test.local' );
        $this->service = $this->create_competition_entry_service();
        $competition   = $this->create_competition();
        $competition->set_is_open( true );
        $event = $this->create_event( 10 );
        $event->set_type( 'LD' );
        $event->set_primary_league( 100 );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_entry_events' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1', 1, 'XD' ) );
        $this->setup_match_secretary_and_notifications();

        $request = Competition_Entry_Request_Factory::cup(
            [
                'competitionId' => '1',
                'season'        => '2026',
                'clubId'        => '1',
                'acceptance'    => '1',
                'event'         => [ 10 ],
                'team'          => [ 10 => 101 ],
                'captain'       => [ 10 => 'Alice' ],
                'captainId'     => [ 10 => '1' ],
                'contactno'     => [ 10 => '0123456789' ],
                'contactemail'  => [ 10 => 'alice@test.local' ],
                'matchday'      => [ 10 => 1 ],
                'matchtime'     => [ 10 => '19:00:00' ],
            ]
        );
        return $this->call_service( $this->service, 'request_cup_entry', $request );
    }

    public function test_request_cup_entry_saves_new_league_team_with_active_profile(): void {
        $saved = array();
        $this->league_team_repository->method( 'save' )->willReturnCallback(
            function ( $league_team ) use ( &$saved ) {
                $saved[] = $league_team;
                return 1;
            }
        );

        $this->assertTrue( $this->run_cup_entry_for_new_league_team() );
        $this->assertCount( 1, $saved );
        $this->assertInstanceOf( League_Team::class, $saved[0] );
        $this->assertSame( 1, $saved[0]->get_profile() );
    }

    public function test_request_cup_entry_logs_error_when_new_league_team_save_fails(): void {
        $logger = $this->createMock( \Racketmanager\Application\Ports\Logger_Interface::class );
        $logger->expects( $this->once() )->method( 'error' )->with(
            'Cup entry: failed to save new league team.',
            $this->callback( static fn( array $ctx ): bool => 101 === $ctx['team_id'] )
        );
        $this->logger_override = $logger;
        $this->league_team_repository->method( 'save' )->willReturn( false );

        $this->run_cup_entry_for_new_league_team();
    }

    public function test_request_cup_entry_dispatches_cup_email_through_public_flow(): void {
        $capture = $this->arrange_entry_email_capture();
        $this->option_service = $this->createMock( Option_Service::class );
        $this->option_service->method( 'get_site_name' )->willReturn( 'Test Tennis' );
        $this->option_service->method( 'get_confirmation_email' )->willReturnMap(
            [
                [ 'cup', 'cup@test.local' ],
                [ 'league', 'league@test.local' ],
            ]
        );
        $this->event_dispatcher = new Simple_Domain_Event_Dispatcher();
        $this->event_dispatcher->subscribe(
            \Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event::class,
            function ( object $event ) use ( $capture ): void {
                $capture->emails[] = $event;
            }
        );
        $this->service = $this->create_competition_entry_service();
        $competition   = $this->create_competition();
        $competition->set_is_open( true );
        $event = $this->create_event( 10 );
        $event->set_type( 'LD' );
        $event->set_primary_league( 100 );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_entry_events' )->willReturn( [ $event ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $this->setup_mock_teams( $this->create_mock_team( 101, 'Club Team 1', 1, 'XD' ) );
        $this->setup_match_secretary_and_notifications();

        $request = Competition_Entry_Request_Factory::cup(
            [
                'competitionId' => '1',
                'season'        => '2026',
                'clubId'        => '1',
                'acceptance'    => '1',
                'event'         => [ 10 ],
                'team'          => [ 10 => 101 ],
                'captain'       => [ 10 => 'Alice' ],
                'captainId'     => [ 10 => '1' ],
                'contactno'     => [ 10 => '0123456789' ],
                'contactemail'  => [ 10 => 'alice@test.local' ],
                'matchday'      => [ 10 => 1 ],
                'matchtime'     => [ 10 => '19:00:00' ],
            ]
        );

        $this->assertTrue( $this->call_service( $this->service, 'request_cup_entry', $request ) );
        $this->assertCount( 1, $capture->emails );
        $email = $capture->emails[0];
        $this->assertSame( 'email/cup-entry', $capture->rendered[0][0] );
        $this->assertStringStartsWith( 'Test Tennis - Summer League 2026 Entry - ', $email->email_subject );
        $this->assertSame( 'Match Secretary <secretary@test.local> ', $email->email_to );
        $this->assertCount( 2, $email->headers );
        $this->assertStringContainsString( 'Cup Secretary <cup@test.local>', $email->headers[0] );
        $this->assertStringContainsString( 'Cup Secretary <cup@test.local>', $email->headers[1] );
        $this->assertSame( 'cup@test.local', $capture->rendered[0][1]['contact_email'] );
        $this->assertSame(
            [
                'event'        => 'Mens Doubles Event 10',
                'teamName'     => 'Club Team 1',
                'captain'      => 'Alice',
                'contactno'    => '0123456789',
                'contactemail' => 'alice@test.local',
                'matchday'     => Match_Day_Lookup::label( 1 ),
                'matchtime'    => '19:00:00',
            ],
            $capture->rendered[0][1]['cup_entries'][0]
        );
    }
}
