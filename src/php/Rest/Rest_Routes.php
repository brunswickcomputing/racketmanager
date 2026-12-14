<?php
declare( strict_types=1 );
/**
 * Handles registering Racketmanager custom REST endpoints.
 *
 * Class Rest_Routes
 *
 * @package Racketmanager
 */

namespace Racketmanager\Rest;

use Racketmanager\Application\Finance\Commands\Update_Payment_Handler;
use Racketmanager\Infrastructure\Wordpress\Rest\Rest_Controller_Adapter;
use Racketmanager\Services\Container\Simple_Container;

/**
 * Class to implement the Rest_Routes object
 */
class Rest_Routes {

    /**
     * Constructor
     *
     * @param Simple_Container $container Service container.
     */
    public function __construct( private Simple_Container $container ) {
        if ( class_exists( 'WP_REST_Controller' ) ) {
            add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
        }
    }

    /**
     * Singleton
     *
     * @param Simple_Container $container Service container.
     *
     * @return Rest_Routes
     */
    public static function single( Simple_Container $container ): Rest_Routes {
        static $single;
        if ( empty( $single ) ) {
            $single = new self( $container );
        }

        return $single;
    }

    /**
     * Register all our REST resources.
     */
    public function register_rest_routes(): void {
        $update_payment_handler = null;
        if ( $this->container->has_definition( Update_Payment_Handler::class ) ) {
            $handler = $this->container->get( Update_Payment_Handler::class );
            if ( $handler instanceof Update_Payment_Handler ) {
                $update_payment_handler = $handler;
            }
        }

        $resources = array(
            new Rest_Resources(
                $this->container,
                $this->container->get( Rest_Controller_Adapter::class ),
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                $update_payment_handler
            ),
            new Export_Controller( $this->container ),
        );
        foreach ( $resources as $resource ) {
            $resource->register_routes();
        }
    }
}
