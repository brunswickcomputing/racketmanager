<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Competition\Queries;

use Racketmanager\Application\Tournament\Ports\Tournament_Player_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Event_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Overview_Query_Interface;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Ports\Event_Club_Team_Query_Interface;
use Racketmanager\Application\Competition\Queries\Club_Entry_Selection_Service;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Query;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Event_Test_Factory;
use Racketmanager\Tests\Helpers\Player_Test_Factory;

class Tournament_Entry_Event_Allowlist_Test extends TestCase {
    private const int PLAYER_ID = 42;

    public function test_entry_handler_filters_events_by_tournament_allowlist(): void {
        $handler = $this->create_handler_with_events(
            tournament_allowlist: [ 101 ],
            competition_season_allowlist: null
        );

        $result = $handler->handle( new Get_Competition_Entry_Query( tournament_name: 'Summer Open', user_id: self::PLAYER_ID ) );

        $this->assertFalse( $result->is_error() );
        $event_ids = array_map( static fn( object $e ): int => (int) $e->id, $result->events );
        $this->assertSame( [ 101 ], $event_ids );
    }

    public function test_entry_handler_denies_all_events_when_tournament_allowlist_is_empty_array(): void {
        $handler = $this->create_handler_with_events(
            tournament_allowlist: [],
            competition_season_allowlist: null
        );

        $result = $handler->handle( new Get_Competition_Entry_Query( tournament_name: 'Summer Open', user_id: self::PLAYER_ID ) );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( [], $result->events );
    }

    public function test_entry_handler_exposes_all_season_events_when_tournament_allowlist_is_not_configured(): void {
        $handler = $this->create_handler_with_events(
            tournament_allowlist: null,
            competition_season_allowlist: null
        );

        $result = $handler->handle( new Get_Competition_Entry_Query( tournament_name: 'Summer Open', user_id: self::PLAYER_ID ) );

        $this->assertFalse( $result->is_error() );
        $event_ids = array_map( static fn( object $e ): int => (int) $e->id, $result->events );
        // Event 103 belongs to season 2025 so it should not appear in season 2026 events.
        $this->assertSame( [ 101, 102 ], $event_ids );
    }

    public function test_entry_handler_excludes_events_belonging_to_different_season(): void {
        $handler = $this->create_handler_with_events(
            tournament_allowlist: [ 101, 103 ], // 103 belongs to 2025, not 2026
            competition_season_allowlist: null
        );

        $result = $handler->handle( new Get_Competition_Entry_Query( tournament_name: 'Summer Open', user_id: self::PLAYER_ID ) );

        $this->assertFalse( $result->is_error() );
        $event_ids = array_map( static fn( object $e ): int => (int) $e->id, $result->events );
        $this->assertSame( [ 101 ], $event_ids );
    }

    private function create_handler_with_events( ?array $tournament_allowlist, ?array $competition_season_allowlist ): Get_Competition_Entry_Handler {
        $today = new DateTimeImmutable( 'today', new DateTimeZone( 'UTC' ) );

        $event101 = Event_Test_Factory::create( id: 101, name: "Men's Singles", type: 'MS', seasons: [ '2026' => [ 'name' => '2026' ] ], competition_id: 8 );
        $event102 = Event_Test_Factory::create( id: 102, name: "Men's Doubles", type: 'MD', seasons: [ '2026' => [ 'name' => '2026' ] ], competition_id: 8 );
        $event103 = Event_Test_Factory::create( id: 103, name: '2025 Open Singles', type: 'MS', seasons: [ '2025' => [ 'name' => '2025' ] ], competition_id: 8 );

        $all_events = [ $event101, $event102, $event103 ];

        $season_config = [
            'name'         => '2026',
            'date_closing' => $today->modify( '+10 days' )->format( 'Y-m-d' ),
            'events'       => [ 101, 102 ],
        ];
        if ( null !== $competition_season_allowlist ) {
            $season_config['entry_events'] = $competition_season_allowlist;
        }

        $competition = Competition_Test_Factory::create(
            id: 8,
            name: 'Summer Open',
            type: Competition_Type::TOURNAMENT,
            seasons: [
                '2026' => $season_config,
                '2025' => [
                    'name'   => '2025',
                    'events' => [ 103 ],
                ],
            ],
            current_season: [ 'name' => '2026', 'date_closing' => $today->modify( '+10 days' )->format( 'Y-m-d' ) ],
        );
        $competition->set_events( $all_events );
        $competition->set_is_open( true );

        $tournament_data = [
            'id'             => 1,
            'competition_id' => 8,
            'name'           => 'Summer Open',
            'season'         => '2026',
            'date_open'      => $today->modify( '-20 days' )->format( 'Y-m-d' ),
            'date_start'     => $today->modify( '+30 days' )->format( 'Y-m-d' ),
            'date_end'       => $today->modify( '+37 days' )->format( 'Y-m-d' ),
            'date_closing'   => $today->modify( '+10 days' )->format( 'Y-m-d' ),
            'fees'           => (object) [ 'competition' => 5, 'event' => 10 ],
        ];

        if ( null !== $tournament_allowlist ) {
            $tournament_data['information'] = (object) [
                'entry_events' => $tournament_allowlist,
            ];
        }

        $tournament = Tournament::from_object( (object) $tournament_data );
        $tournament->set_competition( $competition );

        $player = Player_Test_Factory::create_sparse(
            [
                'id'            => self::PLAYER_ID,
                'firstname'     => 'Roger',
                'surname'       => 'Federer',
                'gender'        => 'M',
                'year_of_birth' => 1986,
            ]
        );

        $tournament_service = $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) );
        $tournament_service->method( 'get_tournament_by_name' )->willReturn( $tournament );
        $tournament_service->method( 'get_fees' )->willReturn( (object) [ 'competition' => 5, 'event' => 10 ] );
        $tournament_service->method( 'get_events_for_tournament' )->willReturn( $all_events );
        $tournament_service->method( 'get_player_entry_for_event' )->willReturn( null );

        $comp_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );

        $player_service = $this->createStub( Player_Reader_Interface::class );
        $player_service->method( 'get_player' )->willReturn( $player );

        return new Get_Competition_Entry_Handler(
            club_entry_selection: $this->createStub( Club_Entry_Selection_Service::class ),
            competition_service: $comp_service,
            tournament_event: $tournament_service,
            tournament_lookup: $tournament_service,
            tournament_overview: $tournament_service,
            tournament_player: $tournament_service,
            player_service: $player_service,
            club_service: $this->createStub( Club_Service::class ),
            team_service: $this->createStub( Team_Service::class ),
            registration_service: $this->createStub( Registration_Service::class ),
            competition_entry_service: $this->createStub( Competition_Entry_Service::class ),
            finance_service: $this->createStub( Finance_Service::class ),
            event_query_service: $this->createStub( Event_Club_Team_Query_Interface::class ),
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );
    }
}
