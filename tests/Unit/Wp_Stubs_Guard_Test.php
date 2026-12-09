<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Racketmanager\Tests\Architecture\Support\Source_Scanner;

final class Wp_Stubs_Guard_Test extends TestCase {
    private const ALLOWED_RACKETMANAGER_STUBS = [
        'Racketmanager\do_action',
        'Racketmanager\Util\get_users',
    ];

    public function test_wp_stubs_contains_no_plugin_function_stubs(): void {
        $stubs_path = dirname( __DIR__, 2 ) . '/tests/wp-stubs.php';
        $file       = Source_Scanner::scan_file( $stubs_path, 'tests/wp-stubs.php' );

        $racketmanager_functions = array_values(
            array_filter(
                $file->declared_functions,
                static fn( string $function_name ): bool => 0 === stripos( $function_name, 'Racketmanager\\' )
            )
        );

        $normalize = static fn( array $functions ): array => array_values(
            array_map( 'strtolower', $functions )
        );

        $actual = $normalize( $racketmanager_functions );
        sort( $actual );
        $expected = $normalize( self::ALLOWED_RACKETMANAGER_STUBS );
        sort( $expected );

        $this->assertSame(
            $expected,
            $actual,
            'tests/wp-stubs.php must not declare any plugin functions; only the allow-listed WordPress shadow stubs are permitted.'
        );
    }
}
