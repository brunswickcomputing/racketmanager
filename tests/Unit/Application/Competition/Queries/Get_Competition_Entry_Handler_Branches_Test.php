<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Competition\Queries;

use Racketmanager\Application\Tournament\Ports\Tournament_Player_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Overview_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Racketmanager\Application\Competition\Ports\Event_Club_Team_Query_Interface;
use Racketmanager\Application\Competition\Queries\Club_Entry_Selection_Service;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Query;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Ports\Payment_Service_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Tests\Helpers\Club_Test_Factory;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Tests\Helpers\Player_Test_Factory;

class Get_Competition_Entry_Handler_Branches_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function build_handler( array $stubs = [] ): Get_Competition_Entry_Handler {
        return new Get_Competition_Entry_Handler(
            club_entry_selection: $stubs['club_entry_selection'] ?? $this->createStub( Club_Entry_Selection_Service::class ),
            competition_service: $stubs['competition_service'] ?? $this->createStub( Competition_Event_Lookup_Interface::class ),
            tournament_event: $stubs['tournament_service'] ?? $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) ),
            tournament_lookup: $stubs['tournament_service'] ?? $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) ),
            tournament_overview: $stubs['tournament_service'] ?? $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) ),
            tournament_player: $stubs['tournament_service'] ?? $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) ),
            player_service: $stubs['player_service'] ?? $this->createStub( Player_Reader_Interface::class ),
            club_service: $stubs['club_service'] ?? $this->createStub( Club_Query_Service_Interface::class ),
            team_service: $stubs['team_service'] ?? $this->createStub( Team_Service_Interface::class ),
            registration_service: $stubs['registration_service'] ?? $this->createStub( Registration_Service_Interface::class ),
            competition_entry_service: $stubs['competition_entry_service'] ?? $this->createStub( Competition_Entry_Service_Interface::class ),
            finance_service: $stubs['finance_service'] ?? $this->createStub( Payment_Service_Interface::class ),
            event_query_service: $stubs['event_query_service'] ?? $this->createStub( Event_Club_Team_Query_Interface::class ),
            clock: $stubs['clock'] ?? new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ),
        );
    }

    public function test_tournament_service_returns_null_falls_back_to_competition_name(): void {
        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Club Championships',
            type: Competition_Type::TOURNAMENT,
        );

        $comp_service = $this->createMock( Competition_Event_Lookup_Interface::class );
        $comp_service->expects( $this->once() )
            ->method( 'get_by_id' )
            ->with( 'Club Championships' )
            ->willReturn( $competition );

        $tournament_service = $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) );
        $tournament_service->method( 'get_tournament_by_name' )->willReturn( null );

        $handler = $this->build_handler(
            [
                'competition_service' => $comp_service,
                'tournament_service'  => $tournament_service,
            ]
        );

        $result = $handler->handle(
            new Get_Competition_Entry_Query(
                tournament_name: 'Summer Open',
                competition_name: 'Club Championships'
            )
        );

        $this->assertTrue( $result->is_error() );
        $this->assertSame( 'tournament_not_found', $result->error_message );
    }

    public function test_competition_is_tournament_without_tournament_returns_error(): void {
        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Summer Open Competition',
            type: Competition_Type::TOURNAMENT,
        );

        $comp_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );

        $handler = $this->build_handler(
            [
                'competition_service' => $comp_service,
            ]
        );

        $result = $handler->handle(
            new Get_Competition_Entry_Query(
                competition_name: 'Summer Open Competition'
            )
        );

        $this->assertTrue( $result->is_error() );
        $this->assertSame( 'tournament_not_found', $result->error_message );
    }

    public function test_competition_not_found_exception_returns_error(): void {
        $comp_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $comp_service->method( 'get_by_id' )->willThrowException(
            new Competition_Not_Found_Exception( 'Competition does not exist' )
        );

        $handler = $this->build_handler(
            [
                'competition_service' => $comp_service,
            ]
        );

        $result = $handler->handle(
            new Get_Competition_Entry_Query(
                competition_name: 'Nonexistent League'
            )
        );

        $this->assertTrue( $result->is_error() );
        $this->assertSame( 'Competition does not exist', $result->error_message );
    }

    public function test_tournament_without_competition_object_sets_competition_and_builds_entry(): void {
        $tournament = new Tournament();
        $tournament->set_id( 12 );
        $tournament->set_name( 'Annual Open' );
        $tournament->set_competition_id( 7 );
        $tournament->set_season( '2026' );

        $competition = Competition_Test_Factory::create(
            id: 7,
            name: 'Annual Open Competition',
            type: Competition_Type::TOURNAMENT,
        );

        $tournament_service = $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) );
        $tournament_service->method( 'get_tournament_by_name' )->willReturn( $tournament );

        $comp_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );

        $player = Player_Test_Factory::create_sparse( [ 'id' => 5, 'display_name' => 'Alice Smith', 'gender' => 'F' ] );
        $player_service = $this->createStub( Player_Reader_Interface::class );
        $player_service->method( 'get_player' )->willReturn( $player );

        $handler = $this->build_handler(
            [
                'tournament_service'  => $tournament_service,
                'competition_service' => $comp_service,
                'player_service'      => $player_service,
            ]
        );

        $this->assertNull( $tournament->get_competition_object() );

        $result = $handler->handle(
            new Get_Competition_Entry_Query(
                tournament_name: 'Annual Open',
                user_id: 5
            )
        );

        $this->assertSame( $competition, $tournament->get_competition_object() );
        $this->assertFalse( $result->is_error() );
        $this->assertSame( 'tournament', $result->type );
    }

    public function test_tournament_player_not_found_exception_returns_error(): void {
        $tournament = new Tournament();
        $tournament->set_id( 12 );
        $tournament->set_name( 'Annual Open' );
        $tournament->set_competition_id( 7 );

        $competition = Competition_Test_Factory::create(
            id: 7,
            name: 'Annual Open Competition',
            type: Competition_Type::TOURNAMENT,
        );

        $tournament_service = $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) );
        $tournament_service->method( 'get_tournament_by_name' )->willReturn( $tournament );

        $comp_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );

        $player_service = $this->createStub( Player_Reader_Interface::class );
        $player_service->method( 'get_player_by_name' )->willThrowException(
            new Player_Not_Found_Exception( 'Player not found' )
        );

        $handler = $this->build_handler(
            [
                'tournament_service'  => $tournament_service,
                'competition_service' => $comp_service,
                'player_service'      => $player_service,
            ]
        );

        $result = $handler->handle(
            new Get_Competition_Entry_Query(
                tournament_name: 'Annual Open',
                player_id: 'unknown-player'
            )
        );

        $this->assertTrue( $result->is_error() );
        $this->assertSame( 'Player not found', $result->error_message );
    }

    public function test_resolve_season_venue_name_enrichment_and_catch(): void {
        $seasons = [
            '2026' => [
                'name'         => '2026',
                'date_open'    => '2026-01-01',
                'date_closing' => '2026-02-01',
                'date_start'   => '2026-03-01',
                'date_end'     => '2026-08-01',
                'venue'        => '42',
            ],
        ];

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Summer League',
            type: Competition_Type::LEAGUE,
            seasons: $seasons,
            current_season: $seasons['2026'],
        );

        $comp_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );

        $club_service = $this->createStub( Club_Query_Service_Interface::class );
        $club_service->method( 'get_club' )->willReturn(
            Club_Test_Factory::create( id: 42, name: 'Venue Club', shortcode: 'VENUE' )
        );
        $club_service->method( 'get_club_by_shortcode' )->willReturn(
            Club_Test_Factory::create( id: 10, name: 'Entered Club', shortcode: 'ENTERED' )
        );

        $selection = $this->createStub( Club_Entry_Selection_Service::class );
        $selection->method( 'available_clubs' )->willReturn( true );

        $handler = $this->build_handler(
            [
                'competition_service'  => $comp_service,
                'club_service'         => $club_service,
                'club_entry_selection' => $selection,
            ]
        );

        $result = $handler->handle(
            new Get_Competition_Entry_Query(
                competition_name: 'Summer League',
                season: '2026',
                club_name: 'ENTERED'
            )
        );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( 'VENUE', $result->competition_season['venue_name'] );

        // Now test swallowed Club_Not_Found_Exception for venue
        $club_service_missing_venue = $this->createStub( Club_Query_Service_Interface::class );
        $club_service_missing_venue->method( 'get_club' )->willThrowException(
            new Club_Not_Found_Exception( 'Venue club not found' )
        );
        $club_service_missing_venue->method( 'get_club_by_shortcode' )->willReturn(
            Club_Test_Factory::create( id: 10, name: 'Entered Club', shortcode: 'ENTERED' )
        );

        $handler2 = $this->build_handler(
            [
                'competition_service'  => $comp_service,
                'club_service'         => $club_service_missing_venue,
                'club_entry_selection' => $selection,
            ]
        );

        $result2 = $handler2->handle(
            new Get_Competition_Entry_Query(
                competition_name: 'Summer League',
                season: '2026',
                club_name: 'ENTERED'
            )
        );

        $this->assertFalse( $result2->is_error() );
        $this->assertArrayNotHasKey( 'venue_name', $result2->competition_season );
    }

    public function test_single_club_not_found_returns_error(): void {
        $seasons = [
            '2026' => [
                'name'         => '2026',
                'date_open'    => '2026-01-01',
                'date_closing' => '2026-02-01',
                'date_start'   => '2026-03-01',
                'date_end'     => '2026-08-01',
            ],
        ];

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Summer League',
            type: Competition_Type::LEAGUE,
            seasons: $seasons,
            current_season: $seasons['2026'],
        );

        $comp_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );

        $club_service = $this->createStub( Club_Query_Service_Interface::class );
        $club_service->method( 'get_club_by_shortcode' )->willThrowException(
            new Club_Not_Found_Exception( 'Club not found' )
        );

        $handler = $this->build_handler(
            [
                'competition_service' => $comp_service,
                'club_service'        => $club_service,
            ]
        );

        $result = $handler->handle(
            new Get_Competition_Entry_Query(
                competition_name: 'Summer League',
                season: '2026',
                club_name: 'NONEXISTENT'
            )
        );

        $this->assertTrue( $result->is_error() );
        $this->assertSame( 'club_not_found', $result->error_message );
    }

    public function test_no_club_specified_and_no_available_clubs_returns_error(): void {
        $seasons = [
            '2026' => [
                'name'         => '2026',
                'date_open'    => '2026-01-01',
                'date_closing' => '2026-02-01',
                'date_start'   => '2026-03-01',
                'date_end'     => '2026-08-01',
            ],
        ];

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Summer League',
            type: Competition_Type::LEAGUE,
            seasons: $seasons,
            current_season: $seasons['2026'],
        );

        $comp_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );

        $selection = $this->createStub( Club_Entry_Selection_Service::class );
        $selection->method( 'available_clubs' )->willReturn( false );

        $handler = $this->build_handler(
            [
                'competition_service'  => $comp_service,
                'club_entry_selection' => $selection,
            ]
        );

        $result = $handler->handle(
            new Get_Competition_Entry_Query(
                competition_name: 'Summer League',
                season: '2026'
            )
        );

        $this->assertTrue( $result->is_error() );
        $this->assertSame( 'no_club_specified', $result->error_message );
    }

    public function test_invalid_competition_type_returns_error(): void {
        $seasons = [
            '2026' => [
                'name'         => '2026',
                'date_open'    => '2026-01-01',
                'date_closing' => '2026-02-01',
                'date_start'   => '2026-03-01',
                'date_end'     => '2026-08-01',
            ],
        ];

        $competition_stub = $this->createStub( Competition::class );
        $competition_stub->method( 'get_season_by_name' )->willReturn( $seasons['2026'] );
        $competition_stub->method( 'get_type' )->willReturn( 'friendly' );

        $comp_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition_stub );

        $club_service = $this->createStub( Club_Query_Service_Interface::class );
        $club_service->method( 'get_club_by_shortcode' )->willReturn(
            Club_Test_Factory::create( id: 10, name: 'Crowstone TC', shortcode: 'crowstone' )
        );

        $selection = $this->createStub( Club_Entry_Selection_Service::class );
        $selection->method( 'available_clubs' )->willReturn( true );

        $handler = $this->build_handler(
            [
                'competition_service'  => $comp_service,
                'club_service'         => $club_service,
                'club_entry_selection' => $selection,
            ]
        );

        $result = $handler->handle(
            new Get_Competition_Entry_Query(
                competition_name: 'Custom Competition',
                season: '2026',
                club_name: 'crowstone'
            )
        );

        $this->assertTrue( $result->is_error() );
        $this->assertSame( 'invalid_competition_type', $result->error_message );
    }

    public function test_all_handler_methods_have_maximum_three_return_statements(): void {
        $reflection = new \ReflectionClass( Get_Competition_Entry_Handler::class );
        $file_name  = $reflection->getFileName();
        $this->assertNotFalse( $file_name );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $source = file_get_contents( $file_name );
        $this->assertNotFalse( $source );

        $return_lines = [];
        foreach ( token_get_all( $source ) as $token ) {
            if ( is_array( $token ) && T_RETURN === $token[0] ) {
                $return_lines[] = $token[2];
            }
        }
        $this->assertNotEmpty( $return_lines );

        $methods = array_filter(
            $reflection->getMethods(),
            static fn( \ReflectionMethod $method ): bool => $method->getDeclaringClass()->getName() === $reflection->getName()
        );
        $this->assertNotEmpty( $methods );

        foreach ( $methods as $method ) {
            $return_count = count(
                array_filter(
                    $return_lines,
                    static fn( int $line ): bool => $line >= $method->getStartLine() && $line <= $method->getEndLine()
                )
            );
            $this->assertLessThanOrEqual(
                3,
                $return_count,
                sprintf( 'Method %s has %d returns, exceeding the maximum allowed of 3.', $method->getName(), $return_count )
            );
        }
    }

    public function test_handler_has_maximum_thirty_methods(): void {
        $reflection = new \ReflectionClass( Get_Competition_Entry_Handler::class );
        $methods    = array_filter(
            $reflection->getMethods(),
            static fn( \ReflectionMethod $method ): bool => $method->getDeclaringClass()->getName() === $reflection->getName()
        );

        $this->assertLessThanOrEqual(
            30,
            count( $methods ),
            sprintf( 'Class %s has %d methods, exceeding the maximum allowed of 30.', Get_Competition_Entry_Handler::class, count( $methods ) )
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'player_eligibility_scenarios' )]
    public function test_player_eligibility_via_tournament_handle(
        ?string $gender,
        ?int $birth_year,
        string $event_type,
        mixed $age_limit,
        ?int $age_offset,
        ?bool $expected_eligible
    ): void {
        $today = new \DateTimeImmutable( 'today', new \DateTimeZone( 'UTC' ) );

        $event = \Racketmanager\Tests\Helpers\Event_Test_Factory::create(
            id: 201,
            name: 'Test Event',
            type: $event_type,
            seasons: [ '2026' => [ 'name' => '2026' ] ],
            competition_id: 10
        );
        $event->set_age_limit( null !== $age_limit ? (string) $age_limit : null );
        $event->set_age_offset( null !== $age_offset ? (string) $age_offset : null );

        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Summer Open',
            type: Competition_Type::TOURNAMENT,
            seasons: [
                '2026' => [
                    'name'         => '2026',
                    'date_closing' => $today->modify( '+10 days' )->format( 'Y-m-d' ),
                    'events'       => [ 201 ],
                ],
            ],
            current_season: [
                'name'         => '2026',
                'date_closing' => $today->modify( '+10 days' )->format( 'Y-m-d' ),
            ],
        );
        $competition->set_events( [ $event ] );
        $competition->set_is_open( true );

        $tournament = Tournament::from_object(
            (object) [
                'id'             => 10,
                'competition_id' => 10,
                'name'           => 'Summer Open',
                'season'         => '2026',
                'date_open'      => $today->modify( '-20 days' )->format( 'Y-m-d' ),
                'date_start'     => $today->modify( '+30 days' )->format( 'Y-m-d' ),
                'date_end'       => '2026-08-01',
                'date_closing'   => $today->modify( '+10 days' )->format( 'Y-m-d' ),
                'fees'           => (object) [ 'competition' => 5, 'event' => 10 ],
            ]
        );
        $tournament->set_competition( $competition );

        $player = null;
        if ( null !== $gender || null !== $birth_year ) {
            $player = Player_Test_Factory::create(
                id: 1,
                display_name: 'Test Player',
                gender: $gender ?? '',
                overrides: null !== $birth_year ? [ 'year_of_birth' => $birth_year ] : []
            );
        }

        $tournament_service = $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) );
        $tournament_service->method( 'get_tournament_by_name' )->willReturn( $tournament );
        $tournament_service->method( 'get_fees' )->willReturn( (object) [ 'competition' => 5, 'event' => 10 ] );
        $tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $tournament_service->method( 'get_player_entry_for_event' )->willReturn( null );

        $comp_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );

        $player_service = $this->createStub( Player_Reader_Interface::class );
        if ( null !== $player ) {
            $player_service->method( 'get_player' )->willReturn( $player );
        } else {
            $player_service->method( 'get_player' )->willThrowException( new Player_Not_Found_Exception( 'Player not found' ) );
        }

        $handler = $this->build_handler(
            [
                'competition_service' => $comp_service,
                'tournament_service'  => $tournament_service,
                'player_service'      => $player_service,
            ]
        );

        $result = $handler->handle(
            new Get_Competition_Entry_Query(
                tournament_name: 'Summer Open',
                user_id: 1
            )
        );

        if ( null === $player ) {
            $this->assertTrue( $result->is_error() );
            $this->assertSame( 'Player not found', $result->error_message );
            return;
        }

        $this->assertFalse( $result->is_error() );
        $event_ids = array_map( static fn( object $e ): int => (int) $e->id, $result->events );

        if ( $expected_eligible ) {
            $this->assertSame( [ 201 ], $event_ids );
        } else {
            $this->assertSame( [], $event_ids );
        }
    }

    public static function player_eligibility_scenarios(): array {
        return [
            'Male in Mens event open age'                       => [ 'M', 1990, 'MS', 'open', null, true ],
            'Male in Womens event'                              => [ 'M', 1990, 'WS', 'open', null, false ],
            'Male in Girls event'                               => [ 'M', 1990, 'GS', 'open', null, false ],
            'Male in Boys event'                                => [ 'M', 2012, 'BS', 14, null, true ],
            'Female in Mens event'                              => [ 'F', 1990, 'MS', 'open', null, false ],
            'Female in Boys event'                              => [ 'F', 2012, 'BS', 'open', null, false ],
            'Female in Womens event'                            => [ 'F', 1990, 'WS', 'open', null, true ],
            'Female in Girls event'                             => [ 'F', 2012, 'GS', 14, null, true ],
            'Junior under age limit'                            => [ 'M', 2014, 'BS', 14, null, true ],
            'Junior over age limit'                             => [ 'M', 2010, 'BS', 14, null, false ],
            'Junior with age offset does not apply offset'      => [ 'F', 2010, 'GS', 14, 5, false ],
            'Veteran over 35 meets requirement'                 => [ 'M', 1985, 'MD', 35, null, true ],
            'Veteran over 35 too young'                         => [ 'M', 2000, 'MD', 35, null, false ],
            'Zero birth year is treated as missing'              => [ 'M', 0, 'BS', 14, null, true ],
            'Veteran male with age offset ignores offset pass'  => [ 'M', 1985, 'XD', 40, 5, true ],
            'Veteran male with age offset ignores offset fail'  => [ 'M', 1988, 'XD', 40, 5, false ],
            'Veteran female with age offset meets offset (35)'  => [ 'F', 1991, 'XD', 40, 5, true ],
            'Veteran female with age offset boundary fail (34)' => [ 'F', 1992, 'XD', 40, 5, false ],
            'Missing player returns error'                      => [ null, null, 'MS', 'open', null, null ],
            'Player with no year of birth treated as age 0'     => [ 'M', null, 'MD', 35, null, true ],
            'Invalid gender'                                    => [ 'X', 1990, 'XD', 'open', null, false ],
        ];
    }

    /**
     * A tournament without an end date measures age against the current UTC year taken from the
     * injected clock. The clock is 2027-01-01 05:00 in Auckland, i.e. 2026-12-31 16:00 UTC, so the
     * age year must be 2026 (not the local 2027, and never year 0 giving a negative age).
     */
    #[\PHPUnit\Framework\Attributes\DataProvider( 'empty_end_date_scenarios' )]
    public function test_tournament_without_end_date_uses_utc_year_from_clock( string $date_end, int $birth_year, string $event_type, int $age_limit, bool $expected_eligible ): void {
        $today = new \DateTimeImmutable( 'today', new \DateTimeZone( 'UTC' ) );

        $event = \Racketmanager\Tests\Helpers\Event_Test_Factory::create(
            id: 301,
            name: 'Age Event',
            type: $event_type,
            seasons: [ '2026' => [ 'name' => '2026' ] ],
            competition_id: 10
        );
        $event->set_age_limit( (string) $age_limit );

        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Summer Open',
            type: Competition_Type::TOURNAMENT,
            seasons: [
                '2026' => [
                    'name'         => '2026',
                    'date_closing' => $today->modify( '+10 days' )->format( 'Y-m-d' ),
                    'events'       => [ 301 ],
                ],
            ],
            current_season: [
                'name'         => '2026',
                'date_closing' => $today->modify( '+10 days' )->format( 'Y-m-d' ),
            ],
        );
        $competition->set_events( [ $event ] );
        $competition->set_is_open( true );

        $tournament = Tournament::from_object(
            (object) [
                'id'             => 10,
                'competition_id' => 10,
                'name'           => 'Summer Open',
                'season'         => '2026',
                'date_open'      => $today->modify( '-20 days' )->format( 'Y-m-d' ),
                'date_start'     => $today->modify( '+30 days' )->format( 'Y-m-d' ),
                'date_end'       => $date_end,
                'date_closing'   => $today->modify( '+10 days' )->format( 'Y-m-d' ),
                'fees'           => (object) [ 'competition' => 5, 'event' => 10 ],
            ]
        );
        $tournament->set_competition( $competition );
        $this->assertSame( $date_end, $tournament->date_end );

        $player = Player_Test_Factory::create(
            id: 1,
            display_name: 'Test Player',
            gender: 'M',
            overrides: [ 'year_of_birth' => $birth_year ]
        );

        $tournament_service = $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) );
        $tournament_service->method( 'get_tournament_by_name' )->willReturn( $tournament );
        $tournament_service->method( 'get_fees' )->willReturn( (object) [ 'competition' => 5, 'event' => 10 ] );
        $tournament_service->method( 'get_events_for_tournament' )->willReturn( [ $event ] );
        $tournament_service->method( 'get_player_entry_for_event' )->willReturn( null );

        $comp_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );

        $player_service = $this->createStub( Player_Reader_Interface::class );
        $player_service->method( 'get_player' )->willReturn( $player );

        $handler = $this->build_handler(
            [
                'competition_service' => $comp_service,
                'tournament_service'  => $tournament_service,
                'player_service'      => $player_service,
                'clock'               => new \Racketmanager\Tests\Support\Fixed_Clock( '2027-01-01 05:00:00', 'Pacific/Auckland' ),
            ]
        );

        $result = $handler->handle(
            new Get_Competition_Entry_Query(
                tournament_name: 'Summer Open',
                user_id: 1
            )
        );

        $this->assertFalse( $result->is_error() );
        $event_ids = array_map( static fn( object $e ): int => (int) $e->id, $result->events );
        $this->assertSame( $expected_eligible ? [ 301 ] : [], $event_ids );
    }

    public static function empty_end_date_scenarios(): array {
        return [
            'Junior aged 16 in UTC 2026 is eligible for U16'      => [ '', 2010, 'BS', 16, true ],
            'Junior aged 17 in UTC 2026 is not eligible for U16'  => [ '', 2009, 'BS', 16, false ],
            'Veteran aged 35 in UTC 2026 is eligible for 35+'     => [ '', 1991, 'MD', 35, true ],
            'Veteran aged 34 in UTC 2026 is not eligible for 35+' => [ '', 1992, 'MD', 35, false ],
            'Malformed end date also falls back to UTC year'      => [ 'tbc', 1992, 'MD', 35, false ],
        ];
    }
}
