<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Competition;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Tournament\Championship;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Stage;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Services\Competition\Knockout_Progression_Service;
use Racketmanager\Services\Competition\League_Query_Service;

final class Knockout_Progression_Service_Test extends TestCase {
	public function test_progress_winner_resolves_league_via_injected_league_repository_when_not_passed(): void {
		$fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
		$league_repo  = $this->createMock( League_Repository_Interface::class );
		$event_repo   = $this->createStub( Event_Repository_Interface::class );

		$ref_champ = new \ReflectionClass( Championship::class );
		$championship = $ref_champ->newInstanceWithoutConstructor();
		$prop_id = $ref_champ->getProperty( 'league_id' );
		$prop_id->setValue( $championship, 99 );
		$prop_rounds = $ref_champ->getProperty( 'num_rounds' );
		$prop_rounds->setValue( $championship, 3 );
		$prop_finals = $ref_champ->getProperty( 'finals_by_key' );
		$prop_finals->setValue(
            $championship,
            array(
                'quarter' => array( 'round' => 1 ),
                'semi'    => array( 'round' => 2 ),
            )
        );
		$prop_keys = $ref_champ->getProperty( 'keys_by_round' );
		$prop_keys->setValue(
            $championship,
            array(
                1 => 'quarter',
                2 => 'semi',
                3 => 'final',
            )
        );

		$stage = new Stage( 1, 'Stage 1', 'draw', 10 );
		$stage->set_championship( $championship );

		$fixture = ( new \ReflectionClass( Fixture::class ) )->newInstanceWithoutConstructor();
		$fixture->set_id( 101 );
		$fixture->set_final( 'quarter' );
		$fixture->set_season( '2026' );
		$fixture->set_winner_id( 50 );

		$event = ( new \ReflectionClass( Event::class ) )->newInstanceWithoutConstructor();
		$event->set_seasons( array( '2026' => array( 'name' => '2026' ) ) );

		$league = new League();
		$league->set_id( 99 );
		$league->set_season_name( '2026' );
		$league->set_current_season( array( 'name' => '2026', 'home_away' => false ) );
		$league->set_championship( $championship );
		$league->set_event( $event );

		$league_repo->expects( $this->once() )
			->method( 'find_by_id' )
			->with( 99 )
			->willReturn( $league );

		$fixture_repo->expects( $this->exactly( 2 ) )
			->method( 'find_by_league_and_final' )
			->willReturnCallback(
                function ( int $league_id, string $season, string $final_key ) use ( $fixture ) {
                    if ( 'quarter' === $final_key ) {
                          return array( $fixture );
                    }
                    if ( 'semi' === $final_key ) {
                        $next_fixture = ( new \ReflectionClass( Fixture::class ) )->newInstanceWithoutConstructor();
                        $next_fixture->set_id( 202 );
                        $next_fixture->set_home_team( 'quarter_1_winner' );
                        $next_fixture->set_away_team( 'quarter_2_winner' );
                        return array( $next_fixture );
                    }
                    return array();
                }
            );

		$fixture_repo->expects( $this->once() )
			->method( 'save' )
			->with(
                $this->callback(
                    function ( Fixture $f ) {
                        return '50' === $f->get_home_team();
                    }
                )
            );

		$service = new Knockout_Progression_Service(
			$fixture_repo,
			$league_repo,
			$event_repo
		);

		$service->progress_winner( $stage, $fixture );
	}

	public function test_consolation_progression_and_reset_use_a_real_event_and_injected_repositories(): void {
		$fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
		$league_repo  = $this->createMock( League_Repository_Interface::class );
		$event_repo   = $this->createMock( Event_Repository_Interface::class );

		$ref_champ = new \ReflectionClass( Championship::class );
		$championship = $ref_champ->newInstanceWithoutConstructor();
		$prop_consolation = $ref_champ->getProperty( 'is_consolation' );
		$prop_consolation->setValue( $championship, false );
		$prop_finals = $ref_champ->getProperty( 'finals_by_key' );
		$prop_finals->setValue(
            $championship,
            array(
                'round_1' => array( 'round' => 1 ),
            )
        );
		$ref_champ->getProperty( 'keys_by_round' )->setValue( $championship, [ 2 => 'round_2' ] );
		$stage = new Stage( 1, 'Stage 1', 'draw', 10 );
		$stage->set_championship( $championship );

		$fixture = ( new \ReflectionClass( Fixture::class ) )->newInstanceWithoutConstructor();
		$fixture->set_id( 501 );
		$fixture->set_league_id( 77 );
		$fixture->set_final( 'round_1' );
		$fixture->set_season( '2026' );
		$fixture->set_loser_id( 33 );
		$fixture->set_home_team( '33' );

		$event = Event::from_object( (object) [ 'id' => 88, 'name' => 'Cup', 'type' => 'singles', 'competition_id' => 1, 'seasons' => '{"2026":{"name":"2026"}}' ] );
		$event_repo->expects( $this->exactly( 2 ) )
			->method( 'query_leagues' )
			->with( 88, $this->callback( static fn( array $args ): bool => true === $args['consolation'] ) )
			->willReturn( [ (object) [ 'id' => 999 ] ] );

		$main_league = new League();
		$main_league->set_id( 77 );
		$main_league->set_event_id( 88 );
		$main_league->set_season_name( '2026' );
		$main_league->set_current_season( array( 'name' => '2026', 'home_away' => false ) );
		$main_league->set_championship( $championship );
		$main_league->set_event( $event );

		$consolation_league = new League();
		$consolation_league->set_id( 999 );
		$consolation_league->set_season_name( '2026' );
		$consolation_league->set_current_season( array( 'name' => '2026', 'home_away' => false ) );
		$consolation_league->set_event( $event );
		$consolation_league->set_championship( clone $championship );
		$prop_consolation->setValue( $consolation_league->championship, true );

		// Source league lookup in handle_consolation, plus one load/filter per
		// consolation query in handle_consolation and reset_consolation.
		$league_repo->expects( $this->exactly( 3 ) )
			->method( 'find_by_id' )
			->willReturnCallback(
                function ( int $id ) use ( $main_league, $consolation_league ) {
                    if ( 77 === $id ) {
                          return $main_league;
                    }
                    if ( 999 === $id ) {
                        return $consolation_league;
                    }
                    return null;
                }
            );

		$event_repo->expects( $this->exactly( 2 ) )
			->method( 'find_by_id' )
			->with( 88 )
			->willReturn( $event );

		$consolation_fixture = ( new \ReflectionClass( Fixture::class ) )->newInstanceWithoutConstructor();
		$consolation_fixture->set_id( 801 );
		$consolation_fixture->set_home_team( '2_round_1_501' );

		$fixture_repo->expects( $this->exactly( 2 ) )
			->method( 'find_by_league_and_team' )
			->with( 999, '2026', $this->logicalOr( '2_round_1_501', '33' ) )
			->willReturn( array( $consolation_fixture ) );

		$next_fixture = \Racketmanager\Domain\Fixture\Fixture_Factory::from_array( [ 'id' => 802 ] );
		$fixture_repo->expects( $this->exactly( 2 ) )->method( 'find_by_league_and_final' )
			->with( 77, '2026', $this->logicalOr( 'round_1', 'round_2' ) )
			->willReturnCallback( static fn( $league_id, $season, $round ) => 'round_1' === $round ? [ $fixture ] : [ $next_fixture ] );
		$saved = [];
		$fixture_repo->expects( $this->exactly( 3 ) )
			->method( 'save' )
			->willReturnCallback(
                static function ( Fixture $f ) use ( &$saved ): bool {
                    $saved[] = [ $f->get_id(), $f->get_home_team() ];
                    return true;
                }
            );

		$service = new Knockout_Progression_Service(
			$fixture_repo,
			$league_repo,
			$event_repo
		);

		$service->handle_consolation( $stage, $fixture );
		$this->assertSame( '33', $consolation_fixture->get_home_team() );
		$service->reset_progression( $stage, $fixture, $main_league );
		$this->assertSame( '2_round_1_501', $consolation_fixture->get_home_team() );
		$this->assertSame( [ [ 801, '33' ], [ 802, '1_round_1_1' ], [ 801, '2_round_1_501' ] ], $saved );
	}

	/**
	 * Collaborators are required constructor dependencies: the injected league repository is used as-is
	 * (no fallback construction) and the league query service closure stays lazy.
	 */
	public function test_construct_uses_injected_league_repository_and_keeps_league_query_service_lazy(): void {
		$league_repo = $this->createStub( League_Repository_Interface::class );
		$resolutions = 0;

		$service = new Knockout_Progression_Service(
			$this->createStub( Fixture_Repository_Interface::class ),
			$league_repo,
			$this->createStub( Event_Repository_Interface::class ),
			function () use ( &$resolutions ): League_Query_Service {
				++$resolutions;
				return $this->createStub( League_Query_Service::class );
			}
		);

		$this->assertSame( $league_repo, ( new \ReflectionProperty( $service, 'league_repository' ) )->getValue( $service ) );
		$this->assertSame( 0, $resolutions, 'service closure must stay lazy' );
	}

	/**
	 * Knockout progression never sent next-fixture emails in production (it was built without a notifier),
	 * so it must not dispatch notification events, including for bye or placeholder teams.
	 */
	public function test_progression_has_no_notification_or_dispatcher_dependency(): void {
		$service = new Knockout_Progression_Service(
			$this->createStub( Fixture_Repository_Interface::class ),
			$this->createStub( League_Repository_Interface::class ),
			$this->createStub( Event_Repository_Interface::class )
		);

		$reflection = new \ReflectionClass( $service );
		$this->assertFalse( $reflection->hasProperty( 'event_dispatcher' ) );
		$this->assertFalse( $reflection->hasProperty( 'notification_service' ) );
		$this->assertFalse( $reflection->hasMethod( 'set_notification_service' ) );
	}
}
