<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Public;

use Racketmanager\Application\Fixture\Ports\Fixture_Service_Interface;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Public\Shortcodes;
use Racketmanager\RacketManager;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Fixture_Service;
use Racketmanager\Tests\Helpers\Creates_Team_Match_Row_Presenter;
use Racketmanager\Tests\Helpers\Creates_Test_Container;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use wpdb;

class Shortcodes_Test extends TestCase {
    use Creates_Test_Container;
    use Creates_Team_Match_Row_Presenter;
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $wpdb_mock         = $this->createStub( wpdb::class );
        $wpdb_mock->prefix = 'wp_';
        $GLOBALS['wpdb']   = $wpdb_mock;
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_show_daily_matches_and_latest_results_methods_are_removed_from_shortcodes(): void {
        $this->assertFalse( method_exists( Shortcodes::class, 'show_daily_matches' ), 'show_daily_matches should be removed from Shortcodes as it is served by Matches_Shortcode_Adapter' );
        $this->assertFalse( method_exists( Shortcodes::class, 'show_latest_results' ), 'show_latest_results should be removed from Shortcodes as it is served by Matches_Shortcode_Adapter' );
    }

    public function test_get_league_uses_league_repository_resolved_from_container(): void {
        $league            = League_Test_Factory::from_object( (object) [ 'id' => 42, 'title' => 'Container League' ] );
        $league_repository = $this->createMock( League_Repository_Interface::class );
        $league_repository->expects( self::once() )->method( 'find_by_id' )->with( 42 )->willReturn( $league );

        $container = $this->create_test_container();
        $container->set( League_Repository_Interface::class, fn() => $league_repository );

        $shortcodes = $this->create_shortcodes_instance( [], $container );

        $this->assertSame( $league, $shortcodes->get_league( 42 ) );
    }

    public function test_get_league_without_id_falls_back_to_global_league(): void {
        $global_league     = League_Test_Factory::from_object( (object) [ 'id' => 5, 'title' => 'Global League' ] );
        $league_repository = $this->createMock( League_Repository_Interface::class );
        $league_repository->expects( self::never() )->method( 'find_by_id' );
        $league_repository->expects( self::never() )->method( 'find_by_name' );

        $container = $this->create_test_container();
        $container->set( League_Repository_Interface::class, fn() => $league_repository );

        $shortcodes        = $this->create_shortcodes_instance( [], $container );
        $GLOBALS['league'] = $global_league;

        $this->assertSame( $global_league, $shortcodes->get_league( 0 ) );

        unset( $GLOBALS['league'] );
        $this->assertNull( $shortcodes->get_league( 0 ) );
    }

    private function create_shortcodes_instance( array $matches = [], ?Simple_Container $container = null ): Shortcodes {
        global $racketmanager;

        $container ??= $this->create_test_container();
        if ( ! $container->has( Tournament_Presenter::class ) ) {
            $presenter = new Tournament_Presenter( team_match_row_presenter: $this->create_team_match_row_presenter() );
            $container->set( Tournament_Presenter::class, fn() => $presenter );
        }
        $fixture_repo = $this->createStub( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_all' )->willReturn( $matches );
        $container->set( Fixture_Repository_Interface::class, fn() => $fixture_repo );

        $fixture_service = $this->createStub( Fixture_Service::class );
        $fixture_service->method( 'get_matches' )->willReturn( $matches );
        $container->set( Fixture_Service_Interface::class, fn() => $fixture_service );

        $app_mock              = $this->createStub( RacketManager::class );
        $app_mock->container   = $container;
        $app_mock->date_format = 'Y-m-d';
        $racketmanager         = $app_mock;

        $league_repository = $container->has( League_Repository_Interface::class )
            ? $container->get( League_Repository_Interface::class )
            : null;

        return new Shortcodes( $app_mock, league_repository: $league_repository );
    }
}
