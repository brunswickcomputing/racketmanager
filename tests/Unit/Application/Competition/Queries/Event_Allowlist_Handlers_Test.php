<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Competition\Queries;

use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Queries\Get_Competition_Dropdown_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Dropdown_Query;
use Racketmanager\Application\Competition\Queries\Get_Competition_Events_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Events_Query;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Infrastructure\Wordpress\Request\Competition\Competition_Request_Parser;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Creates_Competition_Season_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

/**
 * Frontend event listings and dropdowns only expose events on the season's entry allowlist.
 * An unset or empty allowlist keeps the legacy behaviour of showing every season event.
 */
class Event_Allowlist_Handlers_Test extends TestCase {
    use Creates_Competition_Season_Service;
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_GET = [];
        unset( $GLOBALS['wp'] );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_events_handler_restricts_events_to_season_allowlist(): void {
        $result = $this->events_handler_result( [ 'entry_events' => [ 11, '13' ] ] );

        $this->assertSame( [ 11, 13 ], array_map( static fn( object $event ): int => (int) $event->event_id, $result ) );
    }

    public function test_events_handler_shows_all_events_when_allowlist_is_not_configured(): void {
        $this->assertCount( 3, $this->events_handler_result( [] ) );
        $this->assertCount( 3, $this->events_handler_result( [ 'entry_events' => null ] ) );
    }

    public function test_events_handler_shows_all_events_when_allowlist_is_empty(): void {
        $this->assertCount( 3, $this->events_handler_result( [ 'entry_events' => [] ] ) );
    }

    public function test_dropdown_handler_uses_season_allowlist_events_when_season_supplied(): void {
        $competition = $this->competition( [ 'entry_events' => [ 11 ] ] );
        $allowed     = [ (object) [ 'id' => 11 ] ];
        $service     = $this->createMockForIntersectionOfInterfaces( array( Competition_Event_Query_Interface::class, Competition_Lookup_Interface::class ) );
        $service->method( 'get_events_for_competition' )->willReturn( $this->events() );
        $service->method( 'get_by_id' )->willReturn( $competition );
        $service->expects( $this->once() )->method( 'get_frontend_events' )->with( $competition, '2026' )->willReturn( $allowed );

        $result = ( new Get_Competition_Dropdown_Handler( $service, $service ) )->handle( new Get_Competition_Dropdown_Query( 7, '', '2026' ) );

        $this->assertSame( $allowed, $result->events );
    }

    public function test_dropdown_handler_without_season_keeps_all_events(): void {
        $events  = $this->events();
        $service = $this->createMockForIntersectionOfInterfaces( array( Competition_Event_Query_Interface::class, Competition_Lookup_Interface::class ) );
        $service->method( 'get_events_for_competition' )->willReturn( $events );
        $service->expects( $this->never() )->method( 'get_frontend_events' );

        $result = ( new Get_Competition_Dropdown_Handler( $service, $service ) )->handle( new Get_Competition_Dropdown_Query( 7 ) );

        $this->assertSame( $events, $result->events );
    }

    public function test_dropdown_parser_reads_and_sanitises_season_attribute(): void {
        $this->assertSame( '2026', Competition_Request_Parser::competition_dropdown( [ 'id' => '7', 'season' => ' 2026 ' ] )->season );
        $this->assertNull( Competition_Request_Parser::competition_dropdown( [ 'id' => '7' ] )->season );
        $this->assertNull( Competition_Request_Parser::competition_dropdown( [ 'id' => '7', 'season' => '' ] )->season );
        $this->assertSame( '2026', Competition_Request_Parser::competition_dropdown( [ 'id' => '7', 'season' => '<b>2026</b>' ] )->season );
    }

    private function events(): array {
        return [ (object) [ 'event_id' => 11 ], (object) [ 'event_id' => 12 ], (object) [ 'event_id' => 13 ] ];
    }

    private function events_handler_result( array $season_overrides ): array {
        $service = $this->createStubForIntersectionOfInterfaces( array( Competition_Event_Query_Interface::class, Competition_Lookup_Interface::class ) );
        $service->method( 'get_by_id' )->willReturn( $this->competition( $season_overrides ) );
        $service->method( 'get_events_with_details_for_competition' )->willReturn( $this->events() );

        $handler = new Get_Competition_Events_Handler(
            $service,
            $service,
            $this->competition_season_service( [ 130 => 'Thorpe Bay' ] )
        );

        return $handler->handle( new Get_Competition_Events_Query( competition_id: 7, season: 2026 ) )->events;
    }

    private function competition( array $season_overrides ): Competition {
        return Competition_Test_Factory::create(
            id: 7,
            name: 'Summer Cups',
            type: Competition_Type::CUP,
            seasons: [
                '2026' => array_merge(
                    [
                        'name'       => '2026',
                        'venue'      => 130,
                        'date_start' => '2026-06-01',
                        'date_end'   => '2026-08-01',
                    ],
                    $season_overrides
                ),
            ]
        );
    }
}
