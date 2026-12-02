<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Scheduling\Round_Robin_Scheduler;
use Racketmanager\Domain\Result\Result_Factory;
use Racketmanager\Domain\Scoring\Services\Result_Calculator;
use ReflectionClass;

/**
 * Verifies transitional legacy aliases resolve to the canonical domain classes and that
 * no runtime source file imports the legacy names.
 */
final class Legacy_Scoring_Scheduling_Aliases_Test extends TestCase {

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function legacy_aliases_provider(): array {
        return [
            'Schedule_Round_Robin' => [ 'Racketmanager\Services\Schedule_Round_Robin', Round_Robin_Scheduler::class ],
            'Result_Calculator'    => [ 'Racketmanager\Services\Result_Calculator', Result_Calculator::class ],
            'Result_Factory'       => [ 'Racketmanager\Services\Result_Factory', Result_Factory::class ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'legacy_aliases_provider' )]
    public function test_legacy_name_is_alias_of_canonical_domain_class( string $legacy, string $canonical ): void {
        $this->assertTrue( class_exists( $legacy ) );
        $this->assertSame( $canonical, ( new ReflectionClass( $legacy ) )->getName() );
    }

    public function test_no_runtime_source_file_imports_legacy_names(): void {
        $plugin_root = dirname( __DIR__, 3 );
        $shims       = [
            'Services/Result_Calculator.php',
            'Services/Result_Factory.php',
            'Services/Schedule_Round_Robin.php',
        ];
        $pattern = '#Racketmanager\\\\Services\\\\(Result_Calculator|Result_Factory|Schedule_Round_Robin)\b#';

        $offenders = [];
        $iterator  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $plugin_root . '/src/php' ) );
        foreach ( $iterator as $file ) {
            if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
                continue;
            }
            $relative = str_replace( $plugin_root . '/src/php/', '', $file->getPathname() );
            if ( in_array( $relative, $shims, true ) ) {
                continue;
            }
            $contents = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            if ( preg_match( $pattern, $contents ) ) {
                $offenders[] = $relative;
            }
        }

        $this->assertSame( [], $offenders, 'Legacy Services aliases must not be imported by runtime code.' );
    }

    public function test_no_unqualified_legacy_references_in_services_namespace(): void {
        $plugin_root = dirname( __DIR__, 3 );
        $pattern = '/namespace Racketmanager\\\Services;/';
        $classes = ['Result_Calculator', 'Result_Factory', 'Schedule_Round_Robin'];
        $shims   = [
            'Services/Result_Calculator.php',
            'Services/Result_Factory.php',
            'Services/Schedule_Round_Robin.php',
        ];

        $offenders = [];
        $iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $plugin_root . '/src/php/Services' ) );
        foreach ( $iterator as $file ) {
            if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
                continue;
            }
            $relative = str_replace( $plugin_root . '/src/php/', '', $file->getPathname() );
            if ( in_array( $relative, $shims, true ) ) {
                continue;
            }
            $contents = (string) file_get_contents( $file->getPathname() );
            if ( preg_match( $pattern, $contents ) ) {
                foreach ( $classes as $class ) {
                    // Look for unqualified usage, ensuring it's not the shim itself or the canonical usage
                    if ( preg_match( '/\b' . $class . '\b/', $contents ) && ! preg_match( '/use Racketmanager\\\\Domain\\\\.*\\\\'.$class.'\b/', $contents ) && ! preg_match( '/class ' . $class . '\b/', $contents ) ) {
                        $offenders[] = $file->getFilename();
                    }
                }
            }
        }
        $this->assertSame( [], array_unique($offenders), 'Legacy classes must not be referenced unqualified in Services namespace.' );
    }
}
