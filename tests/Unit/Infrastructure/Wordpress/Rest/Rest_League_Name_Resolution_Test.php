<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Rest;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Rest\Rest_Controller_Adapter;

require_once __DIR__ . '/../../../../wp-stubs.php';

final class Rest_Controller_Adapter_Exposed extends Rest_Controller_Adapter {
	public function expose_league_name( object $match ): string {
		return $this->resolve_league_name( $match );
	}
}

final class Rest_League_Name_Resolution_Test extends TestCase {

	private Rest_Controller_Adapter_Exposed $adapter;

	protected function setUp(): void {
		parent::setUp();
		$this->adapter = new Rest_Controller_Adapter_Exposed( new Wp_Http_Request() );
	}

	public function test_resolve_league_name_prefers_name_over_legacy_title(): void {
		$league        = new \stdClass();
		$league->name  = 'Division 1';
		$league->title = 'Legacy Division';
		$match         = (object) array( 'league' => $league );

		$this->assertSame( 'Division 1', $this->adapter->expose_league_name( $match ) );
	}

	public function test_resolve_league_name_falls_back_to_legacy_title_when_name_is_empty(): void {
		$league        = new \stdClass();
		$league->name  = '';
		$league->title = 'Division 2';
		$match         = (object) array( 'league' => $league );

		$this->assertSame( 'Division 2', $this->adapter->expose_league_name( $match ) );
	}

	public function test_resolve_league_name_strips_double_quotes(): void {
		$league       = new \stdClass();
		$league->name = 'Division "3"';
		$match        = (object) array( 'league' => $league );

		$this->assertSame( 'Division 3', $this->adapter->expose_league_name( $match ) );
	}

	public function test_resolve_league_name_returns_empty_string_for_missing_league(): void {
		$match = (object) array( 'league' => null );

		$this->assertSame( '', $this->adapter->expose_league_name( $match ) );
	}

	public function test_resolve_league_title_method_is_removed(): void {
		$this->assertFalse(
			method_exists( Rest_Controller_Adapter::class, 'resolve_league_title' ),
			'Method resolve_league_title should have been removed from Rest_Controller_Adapter'
		);
	}
}
