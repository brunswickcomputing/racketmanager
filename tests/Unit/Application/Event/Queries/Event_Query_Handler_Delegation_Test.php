<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Event\Queries;

use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Ports\Event_Season_Fixture_Query_Interface;
use Racketmanager\Application\Event\Queries\Get_Event_Draw_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Matches_Handler;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Tournament\Championship;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Tests\Helpers\League_Test_Factory;

final class Event_Query_Handler_Delegation_Test extends TestCase {
	private function league_with_finals(): League {
		$championship = $this->createStub( Championship::class );
		$championship->method( 'get_finals' )->willReturn(
			[
				'final' => [
					'key'         => 'final',
					'name'        => 'Final',
					'num_matches' => 1,
				],
			]
		);

		$league = new League();
		$league->set_id( 9 );
		$league->set_championship( $championship );

		return $league;
	}

	public function test_event_matches_draw_delegates_get_matches_to_league_query_service(): void {
		$league = $this->league_with_finals();
		$event  = $this->createStub( Event::class );

		$event_query = $this->createStub( Event_Season_Fixture_Query_Interface::class );
		$event_query->method( 'get_leagues' )->willReturn( [ $league ] );

		$league_service = $this->createStub( League_Service::class );
		$league_service->method( 'get_league' )->willReturn( $league );

		$league_query = $this->createMock( League_Query_Service::class );
		$league_query->expects( $this->once() )
			->method( 'get_matches' )
			->with(
				$league,
				$this->callback(
					static function ( array $args ): bool {
						return 'final' === ( $args['final'] ?? null )
							&& isset( $args['orderby']['id'] )
							&& 'ASC' === $args['orderby']['id'];
					}
				)
			)
			->willReturn( [ (object) [ 'id' => 88 ] ] );

		$handler = new Get_Event_Matches_Handler(
			$this->createStub( Competition_Event_Lookup_Interface::class ),
			$league_service,
			$event_query,
			$league_query
		);

		$leagues = $handler->get_draw( $event, '2026' );

		$this->assertCount( 1, $leagues );
		$this->assertSame( $league, $leagues[0] );
		$this->assertArrayHasKey( 'final', $leagues[0]->finals );
	}

	public function test_event_draw_handler_delegates_get_matches_to_league_query_service(): void {
		$league = $this->league_with_finals();
		$event  = $this->createStub( Event::class );

		$event_query = $this->createStub( Event_Season_Fixture_Query_Interface::class );
		$event_query->method( 'get_leagues' )->willReturn( [ $league ] );

		$league_service = $this->createStub( League_Service::class );
		$league_service->method( 'get_league' )->willReturn( $league );

		$league_query = $this->createMock( League_Query_Service::class );
		$league_query->expects( $this->once() )
			->method( 'get_matches' )
			->with(
				$league,
				$this->callback(
					static function ( array $args ): bool {
						return 'final' === ( $args['final'] ?? null )
							&& isset( $args['orderby']['id'] )
							&& 'ASC' === $args['orderby']['id'];
					}
				)
			)
			->willReturn( [] );

		$handler = new Get_Event_Draw_Handler(
			$this->createStub( Competition_Event_Lookup_Interface::class ),
			$league_service,
			$this->createStub( Fixture_Detail_Service_Interface::class ),
			$event_query,
			$league_query
		);

		$leagues = $handler->get_draw( $event, '2026' );

		$this->assertCount( 1, $leagues );
		$this->assertSame( $league, $leagues[0] );
		$this->assertSame( [], $leagues[0]->finals );
	}
}
