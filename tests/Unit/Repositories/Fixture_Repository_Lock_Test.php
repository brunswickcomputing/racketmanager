<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Repositories\Fixture_Repository;
use Racketmanager\Tests\Helpers\Recording_Wpdb;

final class Fixture_Repository_Lock_Test extends TestCase {
	private Recording_Wpdb $db;
	private Fixture_Repository $repository;

	protected function setUp(): void {
		parent::setUp();
		$this->db         = new Recording_Wpdb();
		$this->repository = new Fixture_Repository( $this->db );
	}

	public function test_lock_team_fixtures_issues_select_for_update_scoped_to_team(): void {
		$this->db->get_results_return = array();

		$result = $this->repository->lock_team_fixtures( 4, '2026', 9 );

		$this->assertSame( array(), $result );
		$prepared = $this->db->prepared[0];
		$this->assertStringContainsString( 'FOR UPDATE', $prepared['sql'] );
		$this->assertStringContainsString( '`home_team` = %s OR `away_team` = %s', $prepared['sql'] );
		$this->assertSame( array( 'wp_racketmanager_matches', 4, '2026', '9', '9' ), $prepared['args'] );
	}

	public function test_lock_team_fixtures_returns_hydrated_fixtures(): void {
		$this->db->get_results_return = array(
			(object) array(
				'id'        => 11,
				'league_id' => 4,
				'season'    => '2026',
				'home_team' => '9',
				'away_team' => '10',
			),
		);

		$result = $this->repository->lock_team_fixtures( 4, '2026', 9 );

		$this->assertCount( 1, $result );
		$this->assertInstanceOf( Fixture::class, $result[0] );
	}

	public function test_lock_team_fixtures_fails_closed_when_query_fails(): void {
		$this->db->get_results_return = null;

		$this->expectException( \RuntimeException::class );
		$this->repository->lock_team_fixtures( 4, '2026', 9 );
	}

	public function test_lock_team_fixtures_fails_closed_when_db_reports_error(): void {
		$this->db->get_results_return = array();
		$this->db->last_error         = 'Deadlock found';

		$this->expectException( \RuntimeException::class );
		$this->repository->lock_team_fixtures( 4, '2026', 9 );
	}
}
