<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Event\Queries;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Player_Query_Interface;
use Racketmanager\Application\Event\DTOs\Event_Players_Result;
use Racketmanager\Application\Event\Queries\Get_Event_Players_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Players_Query;
use Racketmanager\Application\Player\Ports\Player_Query_Service_Interface;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Player\Ports\Player_Stats_Service_Interface;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Event_Test_Factory;
use Racketmanager\Tests\Helpers\Player_Test_Factory;
use function __;

/**
 * Unit tests for Get_Event_Players_Handler.
 */
final class Get_Event_Players_Handler_Test extends TestCase {
    /**
     * Create a handler instance with supplied or stubbed dependencies.
     *
     * @param Competition_Event_Lookup_Interface|null  $competition_service Competition service.
     * @param Player_Reader_Interface|null       $player_service Player service.
     * @param Player_Query_Service_Interface|null $player_query_service Player query service.
     * @param Player_Stats_Service_Interface|null $player_stats_service Player statistics service.
     * @param Event_Season_Player_Query_Interface|null  $event_query_service Event query service.
     * @return Get_Event_Players_Handler
     */
    private function create_handler(
        ?Competition_Event_Lookup_Interface $competition_service = null,
        ?Player_Reader_Interface $player_service = null,
        ?Player_Query_Service_Interface $player_query_service = null,
        ?Player_Stats_Service_Interface $player_stats_service = null,
        ?Event_Season_Player_Query_Interface $event_query_service = null
    ): Get_Event_Players_Handler {
        return new Get_Event_Players_Handler(
            $competition_service ?? $this->createStub( Competition_Event_Lookup_Interface::class ),
            $player_service ?? $this->createStub( Player_Reader_Interface::class ),
            $player_query_service ?? $this->createStub( Player_Query_Service_Interface::class ),
            $player_stats_service ?? $this->createStub( Player_Stats_Service_Interface::class ),
            $event_query_service ?? $this->createStub( Event_Season_Player_Query_Interface::class )
        );
    }

    /**
     * Helper to create an Event instance with optional competition allowlist restriction.
     *
     * @param int        $id Event ID.
     * @param string     $name Event name.
     * @param string     $season Season name.
     * @param array|null $entry_events Entry events allowlist (null allows all, array restricts).
     * @param bool       $with_current_season Whether to set current_season on the event.
     * @return Event
     */
    private function create_event(
        int $id = 1,
        string $name = 'Men Doubles',
        string $season = '2026',
        ?array $entry_events = null,
        bool $with_current_season = true
    ): Event {
        $season_config = [ 'name' => $season ];
        if ( null !== $entry_events ) {
            $season_config['entry_events'] = $entry_events;
        }

        $seasons = [ $season => $season_config ];

        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Summer League',
            seasons: $seasons,
            current_season: [ 'name' => $season ]
        );

        $event = Event_Test_Factory::league_event(
            id: $id,
            name: $name,
            competition: $competition,
            seasons: $seasons
        );

        if ( $with_current_season ) {
            $event->set_current_season( [ 'name' => $season ] );
        } else {
            $event->set_current_season( null );
        }

        return $event;
    }

    /**
     * Test that missing event identifier (both event_id and event_name null) returns an error result.
     */
    public function test_returns_error_when_event_id_and_name_are_null(): void {
        $handler = $this->create_handler();
        $query   = new Get_Event_Players_Query( event_id: null, event_name: null );
        $result  = $handler->handle( $query );

        $this->assertInstanceOf( Event_Players_Result::class, $result );
        $this->assertTrue( $result->is_error() );
        $this->assertSame( \Racketmanager\Application\Common\Query_Error::EVENT_NOT_FOUND->value, $result->error_message );
    }

    /**
     * Test that empty event identifier (event_id null and event_name empty string) returns an error result.
     */
    public function test_returns_error_when_event_id_is_null_and_event_name_is_empty_string(): void {
        $handler = $this->create_handler();
        $query   = new Get_Event_Players_Query( event_id: null, event_name: '' );
        $result  = $handler->handle( $query );

        $this->assertInstanceOf( Event_Players_Result::class, $result );
        $this->assertTrue( $result->is_error() );
        $this->assertSame( \Racketmanager\Application\Common\Query_Error::EVENT_NOT_FOUND->value, $result->error_message );
    }

    /**
     * Test that event lookup failure via Competition_Not_Found_Exception returns an error result.
     */
    public function test_returns_error_when_competition_service_throws_competition_not_found(): void {
        $competition_service = $this->createMock( Competition_Event_Lookup_Interface::class );
        $competition_service->expects( $this->once() )
            ->method( 'get_event_by_id' )
            ->with( 99 )
            ->willThrowException( new Competition_Not_Found_Exception( 'Underlying not found' ) );

        $handler = $this->create_handler( competition_service: $competition_service );
        $query   = new Get_Event_Players_Query( event_id: 99 );
        $result  = $handler->handle( $query );

        $this->assertInstanceOf( Event_Players_Result::class, $result );
        $this->assertTrue( $result->is_error() );
        $this->assertSame( \Racketmanager\Application\Common\Query_Error::EVENT_NOT_FOUND->value, $result->error_message );
    }

    /**
     * Test that event name is used when event_id is null.
     */
    public function test_resolves_event_by_event_name_when_event_id_is_null(): void {
        $event = $this->create_event( id: 5, name: 'Mixed Doubles', season: '2026' );

        $competition_service = $this->createMock( Competition_Event_Lookup_Interface::class );
        $competition_service->expects( $this->once() )
            ->method( 'get_event_by_id' )
            ->with( 'Mixed Doubles' )
            ->willReturn( $event );

        $event_query_service = $this->createMock( Event_Season_Player_Query_Interface::class );
        $event_query_service->expects( $this->once() )
            ->method( 'set_season' )
            ->with( $event, '2026' );

        $event_query_service->expects( $this->once() )
            ->method( 'get_players' )
            ->with( $event, [ 'season' => '2026' ] )
            ->willReturn( [] );

        $handler = $this->create_handler(
            competition_service: $competition_service,
            event_query_service: $event_query_service
        );

        $query  = new Get_Event_Players_Query( event_id: null, event_name: 'Mixed Doubles', season: '2026' );
        $result = $handler->handle( $query );

        $this->assertInstanceOf( Event_Players_Result::class, $result );
        $this->assertFalse( $result->is_error() );
        $this->assertSame( $event, $result->event );
    }

    /**
     * Test that event disallowed by allowlist guard returns an error result.
     */
    public function test_returns_error_when_event_is_disallowed_by_guard(): void {
        // Event ID 1, but entry_events restricts to event ID 999.
        $event = $this->create_event( id: 1, name: 'Disallowed Event', season: '2026', entry_events: [ 999 ] );

        $competition_service = $this->createMock( Competition_Event_Lookup_Interface::class );
        $competition_service->expects( $this->once() )
            ->method( 'get_event_by_id' )
            ->with( 1 )
            ->willReturn( $event );

        $event_query_service = $this->createMock( Event_Season_Player_Query_Interface::class );
        $event_query_service->expects( $this->once() )
            ->method( 'set_season' )
            ->with( $event, '2026' );

        $handler = $this->create_handler(
            competition_service: $competition_service,
            event_query_service: $event_query_service
        );

        $query  = new Get_Event_Players_Query( event_id: 1, season: '2026' );
        $result = $handler->handle( $query );

        $this->assertInstanceOf( Event_Players_Result::class, $result );
        $this->assertTrue( $result->is_error() );
        $this->assertSame( \Racketmanager\Application\Common\Query_Error::EVENT_NOT_FOUND_FOR_COMPETITION->value, $result->error_message );
    }

    /**
     * Test resolving player by numeric integer ID calls get_player.
     */
    public function test_resolve_player_by_numeric_integer_id_calls_get_player(): void {
        $event  = $this->create_event( id: 1, season: '2026' );
        $player = Player_Test_Factory::create( id: 42, firstname: 'Roger', surname: 'Federer' );

        $competition_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player_service = $this->createMock( Player_Reader_Interface::class );
        $player_service->expects( $this->once() )
            ->method( 'get_player' )
            ->with( 42 )
            ->willReturn( $player );

        $handler = $this->create_handler(
            competition_service: $competition_service,
            player_service: $player_service
        );

        $query  = new Get_Event_Players_Query( event_id: 1, season: '2026', player_id: 42 );
        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( $player, $result->player );
        $this->assertSame( $player, $event->player );
    }

    /**
     * Test resolving player by numeric string ID casts to integer and calls get_player.
     */
    public function test_resolve_player_by_numeric_string_id_calls_get_player_with_int_cast(): void {
        $event  = $this->create_event( id: 1, season: '2026' );
        $player = Player_Test_Factory::create( id: 42, firstname: 'Roger', surname: 'Federer' );

        $competition_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player_service = $this->createMock( Player_Reader_Interface::class );
        $player_service->expects( $this->once() )
            ->method( 'get_player' )
            ->with( 42 )
            ->willReturn( $player );

        $handler = $this->create_handler(
            competition_service: $competition_service,
            player_service: $player_service
        );

        $query  = new Get_Event_Players_Query( event_id: 1, season: '2026', player_id: '42' );
        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( $player, $result->player );
    }

    /**
     * Test resolving player by non-numeric string calls get_player_by_name.
     */
    public function test_resolve_player_by_string_name_calls_get_player_by_name(): void {
        $event  = $this->create_event( id: 1, season: '2026' );
        $player = Player_Test_Factory::create( id: 7, firstname: 'Rafael', surname: 'Nadal' );

        $competition_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player_service = $this->createMock( Player_Reader_Interface::class );
        $player_service->expects( $this->once() )
            ->method( 'get_player_by_name' )
            ->with( 'Nadal, Rafael' )
            ->willReturn( $player );

        $handler = $this->create_handler(
            competition_service: $competition_service,
            player_service: $player_service
        );

        $query  = new Get_Event_Players_Query( event_id: 1, season: '2026', player_id: 'Nadal, Rafael' );
        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( $player, $result->player );
    }

    /**
     * Test that player lookup failure via Player_Not_Found_Exception by numeric ID returns an error result.
     */
    public function test_returns_error_when_player_service_throws_player_not_found(): void {
        $event = $this->create_event( id: 1, season: '2026' );

        $competition_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player_service = $this->createMock( Player_Reader_Interface::class );
        $player_service->expects( $this->once() )
            ->method( 'get_player' )
            ->with( 99 )
            ->willThrowException( new Player_Not_Found_Exception( 'Player does not exist' ) );

        $handler = $this->create_handler(
            competition_service: $competition_service,
            player_service: $player_service
        );

        $query  = new Get_Event_Players_Query( event_id: 1, season: '2026', player_id: 99 );
        $result = $handler->handle( $query );

        $this->assertTrue( $result->is_error() );
        $this->assertSame( \Racketmanager\Application\Common\Query_Error::PLAYER_NOT_FOUND->value, $result->error_message );
    }

    /**
     * Test that player lookup failure via Player_Not_Found_Exception by name returns an error result.
     */
    public function test_returns_error_when_player_service_throws_player_not_found_by_name(): void {
        $event = $this->create_event( id: 1, season: '2026' );

        $competition_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player_service = $this->createMock( Player_Reader_Interface::class );
        $player_service->expects( $this->once() )
            ->method( 'get_player_by_name' )
            ->with( 'Missing Player' )
            ->willThrowException( new Player_Not_Found_Exception( 'Player does not exist' ) );

        $handler = $this->create_handler(
            competition_service: $competition_service,
            player_service: $player_service
        );

        $query  = new Get_Event_Players_Query( event_id: 1, season: '2026', player_id: 'Missing Player' );
        $result = $handler->handle( $query );

        $this->assertTrue( $result->is_error() );
        $this->assertSame( \Racketmanager\Application\Common\Query_Error::PLAYER_NOT_FOUND->value, $result->error_message );
    }

    /**
     * Test that player lookup returning a non-object returns an error result.
     */
    public function test_returns_error_when_player_service_returns_non_object(): void {
        $event = $this->create_event( id: 1, season: '2026' );

        $competition_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player_service = $this->createMock( Player_Reader_Interface::class );
        $player_service->expects( $this->once() )
            ->method( 'get_player_by_name' )
            ->with( 'Ghost Player' )
            ->willReturn( null );

        $handler = $this->create_handler(
            competition_service: $competition_service,
            player_service: $player_service
        );

        $query  = new Get_Event_Players_Query( event_id: 1, season: '2026', player_id: 'Ghost Player' );
        $result = $handler->handle( $query );

        $this->assertTrue( $result->is_error() );
        $this->assertSame( \Racketmanager\Application\Common\Query_Error::PLAYER_NOT_FOUND->value, $result->error_message );
    }

    /**
     * Test successful single player retrieval with sorted matches and populated statistics.
     */
    public function test_successful_single_player_populates_sorted_matches_and_stats(): void {
        $event  = $this->create_event( id: 1, season: '2026' );
        $player = Player_Test_Factory::create( id: 10, firstname: 'Novak', surname: 'Djokovic' );

        $unsorted_matches = [
            'match_c' => 30,
            'match_a' => 10,
            'match_b' => 20,
        ];
        $sorted_matches   = [
            'match_a' => 10,
            'match_b' => 20,
            'match_c' => 30,
        ];
        $stats            = [
            'played' => 15,
            'won'    => 14,
            'lost'   => 1,
        ];

        $competition_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player_service = $this->createMock( Player_Reader_Interface::class );
        $player_service->expects( $this->once() )
            ->method( 'get_player' )
            ->with( 10 )
            ->willReturn( $player );

        $player_query_service = $this->createMock( Player_Query_Service_Interface::class );
        $player_query_service->expects( $this->once() )
            ->method( 'get_matches' )
            ->with( $player, $event, '2026', 'event' )
            ->willReturn( $unsorted_matches );

        $player_stats_service = $this->createMock( Player_Stats_Service_Interface::class );
        $player_stats_service->expects( $this->once() )
            ->method( 'get_stats' )
            ->with( $player )
            ->willReturn( $stats );

        $handler = $this->create_handler(
            competition_service: $competition_service,
            player_service: $player_service,
            player_query_service: $player_query_service,
            player_stats_service: $player_stats_service
        );

        $query  = new Get_Event_Players_Query( event_id: 1, season: '2026', player_id: 10 );
        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( $event, $result->event );
        $this->assertSame( $player, $result->player );
        $this->assertSame( $player, $event->player );
        $this->assertSame( $sorted_matches, $player->matches );
        $this->assertSame( $stats, $player->stats );
        $this->assertSame( 'players', $result->template );
    }

    /**
     * Test successful grouped player list resolution when player_id is empty.
     */
    public function test_successful_grouped_players_when_player_id_is_empty(): void {
        $event = $this->create_event( id: 1, season: '2026' );

        $player1 = Player_Test_Factory::create( id: 1, firstname: 'Roger', surname: 'Federer' );
        $player2 = Player_Test_Factory::create( id: 2, firstname: 'Rafael', surname: 'Nadal' );

        $competition_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $event_query_service = $this->createMock( Event_Season_Player_Query_Interface::class );
        $event_query_service->expects( $this->once() )
            ->method( 'get_players' )
            ->with( $event, [ 'season' => '2026' ] )
            ->willReturn( [ $player1, $player2 ] );

        $handler = $this->create_handler(
            competition_service: $competition_service,
            event_query_service: $event_query_service
        );

        $query  = new Get_Event_Players_Query( event_id: 1, season: '2026', player_id: null );
        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertNull( $result->player );
        $this->assertSame( $event, $result->event );
        $this->assertArrayHasKey( 'F', $result->players );
        $this->assertArrayHasKey( 'N', $result->players );
        $this->assertSame( [ $player1 ], $result->players['F'] );
        $this->assertSame( [ $player2 ], $result->players['N'] );
        $this->assertSame( $result->players, $event->players );
        $this->assertSame( 'players', $result->template );
    }

    /**
     * Test season fallback when event current_season is null:
     * - resolve_event falls back to query season for allowlist check.
     * - resolve_player uses null season for matches lookup.
     */
    public function test_season_fallback_to_query_season_and_null_for_single_player(): void {
        // Event without current_season set.
        $event  = $this->create_event( id: 1, season: '2026', with_current_season: false );
        $player = Player_Test_Factory::create( id: 5, firstname: 'Andy', surname: 'Murray' );

        $competition_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $player_service = $this->createMock( Player_Reader_Interface::class );
        $player_service->expects( $this->once() )
            ->method( 'get_player' )
            ->with( 5 )
            ->willReturn( $player );

        $player_query_service = $this->createMock( Player_Query_Service_Interface::class );
        $player_query_service->expects( $this->once() )
            ->method( 'get_matches' )
            ->with( $player, $event, null, 'event' )
            ->willReturn( [] );

        $handler = $this->create_handler(
            competition_service: $competition_service,
            player_service: $player_service,
            player_query_service: $player_query_service
        );

        $query  = new Get_Event_Players_Query( event_id: 1, season: '2026', player_id: 5 );
        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( $player, $result->player );
    }

    /**
     * Test season fallback when event current_season is null for player list:
     * - get_players is called with [ 'season' => null ].
     */
    public function test_season_fallback_passes_null_season_to_get_players(): void {
        $event = $this->create_event( id: 1, season: '2026', with_current_season: false );

        $competition_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $event_query_service = $this->createMock( Event_Season_Player_Query_Interface::class );
        $event_query_service->expects( $this->once() )
            ->method( 'get_players' )
            ->with( $event, [ 'season' => null ] )
            ->willReturn( [] );

        $handler = $this->create_handler(
            competition_service: $competition_service,
            event_query_service: $event_query_service
        );

        $query  = new Get_Event_Players_Query( event_id: 1, season: '2026', player_id: null );
        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( [], $result->players );
    }
}
