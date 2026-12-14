<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Container;

use Racketmanager\Admin\Admin_Screens_Service_Provider;
use Racketmanager\Presentation\Presentation_Service_Provider;
use Racketmanager\Services\Container\Providers\Admin_Service_Provider;
use Racketmanager\Services\Container\Providers\Club_Service_Provider;
use Racketmanager\Services\Container\Providers\Competition_Service_Provider;
use Racketmanager\Services\Container\Providers\Core_Service_Provider;
use Racketmanager\Services\Container\Providers\Fixture_Service_Provider;
use Racketmanager\Services\Container\Providers\Player_Service_Provider;
use Racketmanager\Services\Container\Providers\Service_Provider_Interface;

/**
 * Boots and registers all modular domain service providers in the Simple_Container.
 */
final class Container_Bootstrap {
    /**
     * Boot the dependency injection container by registering all domain service providers.
     *
     * @return Simple_Container
     */
    public static function boot(): Simple_Container {
        $container = new Simple_Container();

        /** @var Service_Provider_Interface[] $providers */
        $providers = [
            new Core_Service_Provider(),
            new Club_Service_Provider(),
            new Player_Service_Provider(),
            new Fixture_Service_Provider(),
            new Competition_Service_Provider(),
            new Presentation_Service_Provider(),
            new Admin_Service_Provider(),
            new Admin_Screens_Service_Provider(),
        ];

        foreach ( $providers as $provider ) {
            $provider->register( $container );
        }

        return $container;
    }
}
