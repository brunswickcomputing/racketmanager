<?php
/**
 * Plugin Bootstrap Smoke Test
 *
 * Verifies that the autoloader, WordPress stubs, and container wiring boot cleanly
 * without warnings or errors in non-dev environments (e.g. composer --no-dev).
 *
 * @package RacketManager
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}

// phpcs:disable WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting
// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

error_reporting( E_ALL );

set_error_handler(
    static function ( int $errno, string $errstr, string $errfile, int $errline ): bool {
        if ( ! ( error_reporting() & $errno ) ) {
            return false;
        }
        throw new ErrorException( $errstr, 0, $errno, $errfile, $errline );
    }
);

try {
    require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
    require_once dirname( __DIR__ ) . '/wp-stubs.php';

    \Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap::launch( false );
    $container = \Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap::container();

    if ( null === $container ) {
        throw new RuntimeException( 'Plugin_Bootstrap::container() returned null' );
    }

    foreach ( \Racketmanager\Infrastructure\Wordpress\Shortcodes\Shortcode_Registrar::SHORTCODE_DEFINITIONS as [ $shortcode_tag, $adapter_class, $method ] ) {
        $adapter = $container->get( $adapter_class );
        if ( ! ( $adapter instanceof $adapter_class ) ) {
            throw new RuntimeException( sprintf( 'Failed to resolve shortcode adapter: %s', $adapter_class ) );
        }
        if ( ! method_exists( $adapter, $method ) ) {
            throw new RuntimeException( sprintf( 'Shortcode adapter %s is missing method %s for tag [%s]', $adapter_class, $method, $shortcode_tag ) );
        }
    }

    $core_ports = [
        \Racketmanager\Domain\Ports\Clock_Interface::class,
        \Racketmanager\Application\Ports\Option_Gateway_Interface::class,
        \Racketmanager\Application\Ports\Security_Service_Interface::class,
        \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class,
        \Racketmanager\Domain\Player\Ports\Player_Repository_Interface::class,
        \Racketmanager\Domain\Club\Ports\Club_Repository_Interface::class,
        \Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface::class,
        \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class,
        \Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface::class,
        \Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface::class,
    ];

    foreach ( $core_ports as $port ) {
        $service = $container->get( $port );
        if ( ! ( $service instanceof $port ) ) {
            throw new RuntimeException( sprintf( 'Failed to resolve core port: %s', $port ) );
        }
    }

    echo "OK\n";
    exit( 0 );
} catch ( Throwable $e ) {
    fwrite( STDERR, sprintf( "Smoke test failure: %s\nin %s:%d\n", $e->getMessage(), $e->getFile(), $e->getLine() ) );
    exit( 1 );
}
