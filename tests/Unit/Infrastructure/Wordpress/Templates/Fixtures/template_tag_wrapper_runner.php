<?php
/**
 * Child-process runner for template tag wrapper parity tests.
 *
 * Loads the real template-tags.php WITHOUT tests/wp-stubs.php (which defines guarded stubs with the same
 * names) and replays every fixture case against a recording container.
 *
 * Usage: php template_tag_wrapper_runner.php <fixture.json>
 * Output: JSON list of {class, method, args} (or {error}) per fixture case, in fixture order.
 */

declare( strict_types=1 );

require dirname( __DIR__, 6 ) . '/vendor/autoload.php';
require dirname( __DIR__, 6 ) . '/template-tags.php';

use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;
use Racketmanager\Services\Container\Simple_Container;

final class Recording_Adapter {
    public static array $calls = array();

    public function __construct( private readonly string $class ) {}

    public function __call( string $method, array $arguments ): string {
        self::$calls[] = array(
            'class'  => $this->class,
            'method' => $method,
            'args'   => $arguments[0] ?? null,
        );
        return '';
    }
}

$container = new Simple_Container();
$adapters  = array();
foreach ( Template_Tag_Dispatcher::get_map() as $tag => [ $class, $method ] ) {
    if ( ! isset( $adapters[ $class ] ) ) {
        $adapters[ $class ] = new Recording_Adapter( $class );
        $container->set( $class, $adapters[ $class ] );
    }
    $GLOBALS['shortcode_tags'][ $tag ] = array( $adapters[ $class ], $method );
}
Template_Tag_Dispatcher::set_container( $container );

$cases   = json_decode( (string) file_get_contents( $argv[1] ), true, 512, JSON_THROW_ON_ERROR );
$results = array();
foreach ( $cases as $case ) {
    Recording_Adapter::$calls = array();
    $function                 = 'Racketmanager\\' . $case['fn'];
    ob_start();
    try {
        $function( ...$case['call_args'] );
        $results[] = Recording_Adapter::$calls[0] ?? array( 'error' => 'adapter not called' );
    } catch ( Throwable $e ) {
        $results[] = array( 'error' => get_class( $e ) . ': ' . $e->getMessage() );
    } finally {
        ob_end_clean();
    }
}
echo json_encode( $results, JSON_THROW_ON_ERROR );
