<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Container;

use Racketmanager\Application\Player\Ports\Player_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Player_Presenter_Interface;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin;
use Racketmanager\Admin\Admin_Club;
use Racketmanager\Admin\Admin_Cup;
use Racketmanager\Admin\Admin_Finances;
use Racketmanager\Admin\Admin_Import;
use Racketmanager\Admin\Admin_Index;
use Racketmanager\Admin\Admin_League;
use Racketmanager\Admin\Admin_Options;
use Racketmanager\Admin\Admin_Page_Router;
use Racketmanager\Admin\Admin_Player;
use Racketmanager\Admin\Admin_Result;
use Racketmanager\Admin\Admin_Season;
use Racketmanager\Admin\Admin_Tournament;
use Racketmanager\Admin\Admin_Upgrade;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\RacketManager;
use Racketmanager\Repositories\Competition_Repository;
use Racketmanager\Services\Container\Container_Bootstrap;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Validator\Player_Details_Validator;
use Racketmanager\Services\Validator\Player_Validation_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use ReflectionProperty;
use wpdb;

final class Container_Resolution_Regression_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private RacketManager $app;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $wpdb_mock = $this->createStub( wpdb::class );
        $wpdb_mock->prefix = 'wp_';
        $GLOBALS['wpdb'] = $wpdb_mock;

        $this->app = $this->createStub( RacketManager::class );
        $this->app->method( 'get_options' )->willReturn( [] );
        $this->app->site_url = 'https://example.com';
        $this->app->site_name = 'Test Site';
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_player_and_registration_service_chain_resolves_without_circular_dependency(): void {
        $container = Container_Bootstrap::boot( $this->app );

        $player_details_validator = $container->get( Player_Details_Validator::class );
        $this->assertInstanceOf( Player_Details_Validator::class, $player_details_validator );

        $player_service = $container->get( Player_Service_Interface::class );
        $this->assertInstanceOf( Player_Service::class, $player_service );

        $registration_service = $container->get( Registration_Service_Interface::class );
        $this->assertInstanceOf( Registration_Service::class, $registration_service );

        $player_validation_service = $container->get( Player_Validation_Service::class );
        $this->assertInstanceOf( Player_Validation_Service::class, $player_validation_service );

        $team_service = $container->get( Team_Service_Interface::class );
        $this->assertInstanceOf( Team_Service::class, $team_service );

        $competition_repo = $container->get( Competition_Repository_Interface::class );
        $this->assertInstanceOf( Competition_Repository::class, $competition_repo );

        $option_service = $container->get( Option_Service::class );
        $this->assertInstanceOf( Option_Service::class, $option_service );

        $admin_router = $container->get( Admin_Page_Router::class );
        $this->assertInstanceOf( Admin_Page_Router::class, $admin_router );

        $admin = $container->get( Admin::class );
        $this->assertInstanceOf( Admin::class, $admin );
    }

    public function test_scheduling_and_scoring_services_resolve(): void {
        $container = Container_Bootstrap::boot( $this->app );

        $scheduler = $container->get( \Racketmanager\Domain\Competition\Scheduling\Round_Robin_Scheduler::class );
        $this->assertInstanceOf( \Racketmanager\Domain\Competition\Scheduling\Round_Robin_Scheduler::class, $scheduler );

        $calculator = $container->get( \Racketmanager\Domain\Scoring\Services\Result_Calculator::class );
        $this->assertInstanceOf( \Racketmanager\Domain\Scoring\Services\Result_Calculator::class, $calculator );
    }

    /**
     * @return array<string, array{0: class-string}>
     */
    public static function router_dispatch_targets(): array {
        return array(
            'router'     => array( Admin_Page_Router::class ),
            'upgrade'    => array( Admin_Upgrade::class ),
            'league'     => array( Admin_League::class ),
            'cup'        => array( Admin_Cup::class ),
            'tournament' => array( Admin_Tournament::class ),
            'club'       => array( Admin_Club::class ),
            'result'     => array( Admin_Result::class ),
            'season'     => array( Admin_Season::class ),
            'player'     => array( Admin_Player::class ),
            'finances'   => array( Admin_Finances::class ),
            'options'    => array( Admin_Options::class ),
            'import'     => array( Admin_Import::class ),
            'index'      => array( Admin_Index::class ),
        );
    }

    #[DataProvider( 'router_dispatch_targets' )]
    public function test_production_container_resolves_router_dispatch_targets( string $service_class ): void {
        $container = Container_Bootstrap::boot( $this->app );

        $this->assertInstanceOf( $service_class, $container->get( $service_class ) );
    }

    /**
     * @return array<string, array{0: bool}>
     */
    public static function presenter_resolution_orders(): array {
        return [
            'player presenter first'      => [ true ],
            'competition presenter first' => [ false ],
        ];
    }

    #[DataProvider( 'presenter_resolution_orders' )]
    public function test_player_and_competition_presenters_resolve_together_and_share_the_competition_instance( bool $player_first ): void {
        $container = Container_Bootstrap::boot( $this->app );

        if ( $player_first ) {
            $player_presenter      = $container->get( Player_Presenter::class );
            $competition_presenter = $container->get( Competition_Shortcode_Presenter::class );
        } else {
            $competition_presenter = $container->get( Competition_Shortcode_Presenter::class );
            $player_presenter      = $container->get( Player_Presenter::class );
        }

        $this->assertInstanceOf( Player_Presenter::class, $player_presenter );
        $this->assertInstanceOf( Competition_Shortcode_Presenter::class, $competition_presenter );
        $this->assertSame( $player_presenter, $container->get( Player_Presenter_Interface::class ) );
        $this->assertSame( $competition_presenter, $container->get( Competition_Shortcode_Presenter::class ) );

        $lazy = ( new ReflectionProperty( Player_Presenter::class, 'competition_presenter' ) )->getValue( $player_presenter );
        $this->assertInstanceOf( Closure::class, $lazy );
        $this->assertSame( $competition_presenter, $lazy() );

        $shared_player = ( new ReflectionProperty( Competition_Shortcode_Presenter::class, 'player_presenter' ) )->getValue( $competition_presenter );
        $this->assertSame( $player_presenter, $shared_player );
    }
}
