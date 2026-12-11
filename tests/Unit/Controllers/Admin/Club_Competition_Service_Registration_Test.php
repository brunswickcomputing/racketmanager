<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use Racketmanager\Application\Club\Ports\Club_Service_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\League\Ports\League_Query_Service_Interface;
use Racketmanager\Application\Ports\Finance_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Service_Interface;
use Racketmanager\Application\Player\Ports\Player_Service_Interface;
use Racketmanager\Admin\Admin_Player;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Admin_Club;
use Racketmanager\Admin\Admin_Competition;
use Racketmanager\Admin\Admin_Screens_Service_Provider;
use Racketmanager\Admin\Controllers\Clubs_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Players_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Roles_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Team_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Teams_Admin_Controller;
use Racketmanager\Admin\Controllers\Competition_Config_Admin_Controller;
use Racketmanager\Admin\Controllers\Competition_Season_Modify_Admin_Controller;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Service_Interface;
use Racketmanager\RacketManager;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Competition\Competition_Season_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Container\Providers\Admin_Service_Provider;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Application\Competition\Ports\Season_Service_Interface;
use Racketmanager\Services\Season_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;

final class Club_Competition_Service_Registration_Test extends TestCase {
    public function test_runtime_provider_registers_and_resolves_migrated_screens(): void {
        $container = new Simple_Container();
        $app       = $this->createStub( RacketManager::class );
        $app->container = $container;

        $container->set( Http_Request_Interface::class, fn() => new Wp_Http_Request() );
        $container->set( View_Renderer_Interface::class, fn() => $this->createStub( View_Renderer_Interface::class ) );
        $container->set( Club_Service_Interface::class, fn() => $this->createStub( Club_Service::class ) );
        $container->set( Competition_Service_Interface::class, fn() => $this->createStub( Competition_Service::class ) );
        $container->set( \Racketmanager\Application\Ports\Competition_Config_Validator_Factory_Interface::class, fn() => $this->createStub( \Racketmanager\Application\Ports\Competition_Config_Validator_Factory_Interface::class ) );
        $container->set( \Racketmanager\Application\Club\Ports\Club_Validator_Factory_Interface::class, fn() => $this->createStub( \Racketmanager\Application\Club\Ports\Club_Validator_Factory_Interface::class ) );
        $container->set( Competition_Season_Service_Interface::class, fn() => $this->createStub( Competition_Season_Service::class ) );
        $container->set( League_Service_Interface::class, fn() => $this->createStub( League_Service::class ) );
        $container->set( League_Query_Service_Interface::class, fn() => $this->createStub( League_Query_Service::class ) );
        $container->set( Finance_Service_Interface::class, fn() => $this->createStub( Finance_Service::class ) );
        $container->set( Season_Service::class, fn() => $this->createStub( Season_Service::class ) );
        $container->alias( Season_Service_Interface::class, Season_Service::class );
        $container->set( Registration_Service_Interface::class, fn() => $this->createStub( Registration_Service::class ) );
        $container->set( Event_Repository_Interface::class, fn() => $this->createStub( Event_Repository_Interface::class ) );
        $container->set( Player_Repository_Interface::class, fn() => $this->createStub( Player_Repository_Interface::class ) );
        $container->set( Player_Service_Interface::class, fn() => $this->createStub( Player_Service::class ) );
        $container->set( Team_Service_Interface::class, fn() => $this->createStub( Team_Service::class ) );
        $container->set( Tournament_Service_Interface::class, fn() => $this->createStub( Tournament_Service::class ) );
        $container->alias( Club_Service::class, Club_Service_Interface::class );
        $container->alias( Competition_Service::class, Competition_Service_Interface::class );
        $container->alias( League_Service::class, League_Service_Interface::class );
        $container->alias( League_Query_Service::class, League_Query_Service_Interface::class );
        $container->alias( Finance_Service::class, Finance_Service_Interface::class );
        $container->alias( Registration_Service::class, Registration_Service_Interface::class );
        $container->alias( Team_Service::class, Team_Service_Interface::class );
        $container->alias( Tournament_Service::class, Tournament_Service_Interface::class );

        ( new Admin_Service_Provider( $app ) )->register( $container );
        ( new Admin_Screens_Service_Provider( $app ) )->register( $container );

        self::assertInstanceOf( Admin_Club::class, $container->get( Admin_Club::class ) );
        self::assertInstanceOf( Admin_Competition::class, $container->get( Admin_Competition::class ) );
        self::assertTrue( $container->has( Admin_Player::class ) );
        self::assertInstanceOf( Club_Admin_Controller::class, $container->get( Club_Admin_Controller::class ) );
        self::assertInstanceOf( Club_Team_Admin_Controller::class, $container->get( Club_Team_Admin_Controller::class ) );
        self::assertInstanceOf( Clubs_Admin_Controller::class, $container->get( Clubs_Admin_Controller::class ) );
        self::assertInstanceOf( Club_Players_Admin_Controller::class, $container->get( Club_Players_Admin_Controller::class ) );
        self::assertInstanceOf( Club_Teams_Admin_Controller::class, $container->get( Club_Teams_Admin_Controller::class ) );
        self::assertInstanceOf( Club_Roles_Admin_Controller::class, $container->get( Club_Roles_Admin_Controller::class ) );
        self::assertInstanceOf( Competition_Config_Admin_Controller::class, $container->get( Competition_Config_Admin_Controller::class ) );
        self::assertInstanceOf( Competition_Season_Modify_Admin_Controller::class, $container->get( Competition_Season_Modify_Admin_Controller::class ) );
    }
}
