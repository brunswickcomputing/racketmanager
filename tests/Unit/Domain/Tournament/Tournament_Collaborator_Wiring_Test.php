<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Tournament;

use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\DTO\Tournament\Tournament_Hydration_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Information_DTO;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Tournament\Tournament_Factory;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Repositories\Tournament_Repository;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Services\Container\Container_Bootstrap;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use wpdb;

final class Tournament_Collaborator_Wiring_Test extends TestCase {
	use Manages_Wordpress_Globals;

	protected function setUp(): void {
		parent::setUp();
		$this->backup_globals();
		unset( $GLOBALS['racketmanager'], $GLOBALS['wp'], $GLOBALS['wp_stubs_cache'], $GLOBALS['wp_stubs_cache_enabled'], $GLOBALS['wp_stubs_cache_mode'] );
	}

	protected function tearDown(): void {
		$this->restore_globals();
		parent::tearDown();
	}

	public function test_tournament_hydration_dto_and_factory(): void {
		$data = [
			'id'               => 42,
			'name'             => 'Summer Championship',
			'competition_id'   => 10,
			'season'           => '2026',
			'num_courts'       => 6,
			'start_time'       => '09:00',
			'date_end'         => '2026-08-15',
			'date_closing'     => '2026-08-01',
			'date_withdrawal'  => '2026-08-05',
			'date_open'        => '2026-07-01',
			'date_start'       => '2026-08-10',
			'venue'            => 3,
			'venue_name'       => 'Central Courts',
			'competition_code' => 'SUM26',
			'grade'            => 'Grade 3',
			'num_entries'      => 64,
			'type'             => 'Open',
			'information'      => [ 'entry_events' => [ 1, 2, 3 ] ],
		];

		$dto = Tournament_Hydration_DTO::from_array( $data );
		$this->assertSame( 42, $dto->id );
		$this->assertSame( 'Summer Championship', $dto->name );
		$this->assertSame( 10, $dto->competition_id );
		$this->assertSame( '2026', $dto->season );
		$this->assertSame( 6, $dto->num_courts );
		$this->assertInstanceOf( Tournament_Information_DTO::class, $dto->information );
		$this->assertSame( [ 1, 2, 3 ], $dto->information->entry_events );
		$this->assertFalse( method_exists( $dto, 'to_std_class' ) );

		$tournament = Tournament_Factory::create_from_dto( $dto );
		$this->assertSame( 42, $tournament->id );
		$this->assertSame( 'Summer Championship', $tournament->name );
		$presenter = new Tournament_Presenter( 'Y-m-d' );
		$this->assertSame( '/tournament/summer-championship/', $presenter->get_link( $tournament ) );
		$this->assertSame( 'https://tennis.example.com/entry-form/summer-championship-tournament/', $presenter->get_entry_link( $tournament, 'https://tennis.example.com' ) );
		$dates = $presenter->present_dates( $tournament );
		$this->assertSame( '2026-08-15', $dates->date_display );
		$this->assertSame( '2026-08-01', $dates->date_closing_display );
	}

	public function test_tournament_hydration_dto_hydrates_payments_as_float(): void {
		$dto = Tournament_Hydration_DTO::from_object( (object) [ 'id' => 1, 'payments' => '12.50' ] );
		$this->assertIsFloat( $dto->payments );
		$this->assertSame( 12.5, $dto->payments );

		$dto_without = Tournament_Hydration_DTO::from_object( (object) [ 'id' => 1 ] );
		$this->assertNull( $dto_without->payments );

		$tournament           = new Tournament();
		$tournament->set_payments( 12.5 );
		$this->assertSame( 12.5, $tournament->payments );
	}

	public function test_tournament_in_pure_isolation_without_wordpress_globals_or_container(): void {
		// Verify globals are completely absent
		$this->assertArrayNotHasKey( 'racketmanager', $GLOBALS );
		$this->assertArrayNotHasKey( 'wp', $GLOBALS );

		$competition = Competition_Test_Factory::create( 15, 'Autumn Open', Competition_Type::TOURNAMENT );

		$raw = (object) [
			'id'             => 7,
			'name'           => 'Autumn Open',
			'competition_id' => 15,
			'season'         => '2026',
			'date_end'       => '2026-10-31',
			'date_closing'   => '2026-10-15',
			'date_start'     => '2026-10-25',
			'date_open'      => '2026-10-01',
		];

		$tournament = Tournament_Factory::from_object( $raw );
		$tournament->set_competition( $competition );

		$presenter = new Tournament_Presenter( 'd/m/Y' );
		$this->assertSame( '/tournament/autumn-open/', $presenter->get_link( $tournament ) );
		$this->assertSame( 'https://tennis.example.com/entry-form/autumn-open-tournament/', $presenter->get_entry_link( $tournament, 'https://tennis.example.com' ) );
		$dates = $presenter->present_dates( $tournament );
		$this->assertSame( '31/10/2026', $dates->date_display );
		$this->assertSame( '15/10/2026', $dates->date_closing_display );

		$resolved_comp = $tournament->get_competition_object();
		$this->assertSame( $competition, $resolved_comp );
	}

	public function test_tournament_dto_hydration_safely_ignores_stale_properties(): void {
		$dto = new Tournament_Hydration_DTO(
			id: 101,
			name: 'Winter Classic',
			competition_id: 22,
			season: '2026',
			date_end: '2026-12-20'
		);

		$tournament = Tournament_Factory::create_from_dto( $dto );

		$this->assertInstanceOf( Tournament::class, $tournament );
		$this->assertSame( 101, $tournament->id );
		$this->assertSame( 'Winter Classic', $tournament->name );
		$this->assertSame( 22, $tournament->competition_id );

		// Stale cached payload simulation with legacy properties via DTO
		$dto_stale = Tournament_Hydration_DTO::from_object(
            (object) [
                'id'             => 101,
                'name'           => 'Winter Classic',
                'date_display'   => '2026-12-20',
                'option_gateway' => 'dummy',
                'site_url'       => 'http://example.com',
            ]
        );
		$tournament_stale = Tournament_Factory::create_from_dto( $dto_stale );
		$this->assertSame( 101, $tournament_stale->id );
		$this->assertSame( 'Winter Classic', $tournament_stale->name );
		$this->assertFalse( property_exists( $tournament_stale, 'option_gateway' ) );
	}

	public function test_tournament_repository_wires_competition_on_hydrated_tournaments(): void {
		$competition = Competition_Test_Factory::create( 12, 'Tournament', Competition_Type::TOURNAMENT );

        $competition_repository = $this->createMock( Competition_Repository_Interface::class );
        $competition_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 12 )
            ->willReturn( $competition );

        $repo = new Tournament_Repository(
            db: \Racketmanager\Tests\Support\Wpdb_Stub_Factory::create(),
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ),
            competition_repository: $competition_repository
		);

		$dummy = new Tournament();
		$dummy->set_id( 55 );
		$dummy->set_competition_id( 12 );
		$dummy->set_name( 'Spring Open' );

		$repo->wire_tournament_collaborators( $dummy );

		$this->assertSame( $competition, $dummy->get_competition() );
	}

	public function test_production_container_bootstrap_registers_tournament_repository_with_lazy_collaborators(): void {
		$wpdb = $this->createStub( wpdb::class );
		$wpdb->prefix = 'wp_';
		$GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$container = Container_Bootstrap::boot();
		$this->assertTrue( $container->has( Tournament_Repository_Interface::class ) );
		$this->assertTrue( $container->has( Competition_Service::class ) );
		$this->assertTrue( $container->has( Option_Gateway_Interface::class ) );

		$repo = $container->get( Tournament_Repository_Interface::class );
		$this->assertInstanceOf( Tournament_Repository::class, $repo );
	}

	public function test_hydration_via_repository_reads_no_globals_and_wires_collaborators(): void {
		$spy = new class() {
			public array $accesses = [];
			public function __get( $name ) {
				$this->accesses[] = "get:$name";
				return null;
			}
			public function __isset( $name ) {
				$this->accesses[] = "isset:$name";
				return false;
			}
		};

		$GLOBALS['racketmanager'] = $spy;

		$wp_spy = new class() {
			public array $calls = [];
			public function set_query_var( $key, $val ): void {
				$this->calls[] = "set_query_var:$key:$val";
			}
		};
		$GLOBALS['wp'] = $wp_spy; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$competition = Competition_Test_Factory::create( 12, 'Tournament', Competition_Type::TOURNAMENT );

        $competition_repository = $this->createMock( Competition_Repository_Interface::class );
        $competition_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 12 )
            ->willReturn( $competition );

		$wpdb = $this->createStub( wpdb::class );
		$wpdb->prefix = 'wp_';
		$wpdb->method( 'prepare' )->willReturn( '1=1' );
		$wpdb->method( 'get_row' )->willReturn(
            (object) [
                'id'             => 55,
                'name'           => 'Summer Cup',
                'competition_id' => 12,
                'season'         => '2026',
                'date_end'       => '2026-08-20',
                'date_closing'   => '2026-08-01',
            ]
        );

        $repo = new Tournament_Repository(
            db: $wpdb,
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ),
            competition_repository: $competition_repository
        );

		$tournament = $repo->find_by_id( 55 );
		$this->assertInstanceOf( Tournament::class, $tournament );
		$this->assertSame( 55, $tournament->id );
		$this->assertSame( '2026-08-20', $tournament->get_end_date() );
		$this->assertSame( '2026-08-01', $tournament->get_closing_date() );
		$this->assertInstanceOf( Competition::class, $tournament->get_competition() );

		// Prove zero global reads/calls occurred during hydration
		$this->assertSame( [], $spy->accesses, 'Global $racketmanager was accessed during hydration: ' . implode( ', ', $spy->accesses ) );
		$this->assertSame( [], $wp_spy->calls, 'Global $wp was accessed during hydration: ' . implode( ', ', $wp_spy->calls ) );
	}

	public function test_cache_hit_in_serialize_mode_rewires_collaborators(): void {
		$GLOBALS['wp_stubs_cache_enabled'] = true;
		$GLOBALS['wp_stubs_cache_mode']    = 'serialize';

		$competition = Competition_Test_Factory::create( 12, 'Tournament', Competition_Type::TOURNAMENT );

		$competition_repository = $this->createMock( Competition_Repository_Interface::class );
		$competition_repository->expects( $this->exactly( 2 ) )
			->method( 'find_by_id' )
			->with( 12 )
			->willReturn( $competition );

		$wpdb = $this->createStub( wpdb::class );
		$wpdb->prefix = 'wp_';
		$wpdb->method( 'prepare' )->willReturn( '1=1' );
		$wpdb->method( 'get_row' )->willReturn(
            (object) [
                'id'             => 77,
                'name'           => 'Winter Trophy',
                'competition_id' => 12,
                'season'         => '2026',
                'date_end'       => '2026-12-15',
            ]
        );

		$repo = new Tournament_Repository(
			db: $wpdb,
			clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ),
			competition_repository: $competition_repository
		);

		// First call: populates cache
		$first = $repo->find_by_id( 77 );
		$this->assertInstanceOf( Tournament::class, $first );

		// Second call: cache hit in serialize mode always refreshes competition collaborator
		$second = $repo->find_by_id( 77 );
		$this->assertInstanceOf( Tournament::class, $second );
		$this->assertNotNull( $second->get_competition(), 'Competition was not attached on cache hit.' );

		$resolved = $second->get_competition_object();
		$this->assertSame( $competition, $resolved, 'Cache hit did not rewire live competition instance.' );
	}
}
