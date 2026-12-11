<?php
/**
 * Container-backed lazy controller locator.
 *
 * @package RacketManager
 */

declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Admin;

use Racketmanager\Application\Admin\Ports\Controller_Locator_Interface;
use Racketmanager\Services\Container\Simple_Container;

/**
 * Adapter resolving admin controllers from the container on demand.
 */
final readonly class Container_Controller_Locator implements Controller_Locator_Interface {

    /**
     * Constructor.
     *
     * @param Simple_Container $container Container.
     */
    public function __construct( private Simple_Container $container ) {
    }

    /**
     * Resolve a class lazily.
     *
     * @param string $class_name Fully qualified class name.
     *
     * @return mixed
     */
    public function get( string $class_name ): mixed {
        return $this->container->get( $class_name );
    }
}
