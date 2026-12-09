<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Smoke;

use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

final class Plugin_Bootstrap_Smoke_Script_Test extends TestCase {

    private string $smoke_script;

    protected function setUp(): void {
        parent::setUp();
        $this->smoke_script = dirname( __DIR__, 3 ) . '/tests/smoke/plugin-bootstrap-smoke.php';
        self::assertFileExists( $this->smoke_script );
    }

    /**
     * Executes a command via proc_open and returns [ exit_code, stdout, stderr ].
     *
     * @return array{int, string, string}
     */
    private function run_command( string $cmd ): array {
        $descriptors = [
            0 => [ 'pipe', 'r' ],
            1 => [ 'pipe', 'w' ],
            2 => [ 'pipe', 'w' ],
        ];

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open
        $process = proc_open( $cmd, $descriptors, $pipes );
        if ( ! is_resource( $process ) ) {
            self::fail( 'Failed to spawn process: ' . $cmd );
        }

        fclose( $pipes[0] );
        $stdout = stream_get_contents( $pipes[1] );
        fclose( $pipes[1] );
        $stderr = stream_get_contents( $pipes[2] );
        fclose( $pipes[2] );

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_close
        $exit_code = proc_close( $process );

        return [ $exit_code, (string) $stdout, (string) $stderr ];
    }

    public function test_smoke_script_boots_container_and_prints_ok(): void {
        $cmd = sprintf( '%s %s', escapeshellarg( PHP_BINARY ), escapeshellarg( $this->smoke_script ) );

        [ $exit_code, $stdout, $stderr ] = $this->run_command( $cmd );

        self::assertSame( 0, $exit_code, 'Smoke script failed with stderr: ' . $stderr );
        self::assertSame( 'OK', trim( $stdout ) );
        self::assertSame( '', trim( $stderr ) );
    }

    public function test_smoke_script_fails_when_stubs_emit_warning(): void {
        $scratch_dir = sys_get_temp_dir() . '/rm_smoke_scratch_' . bin2hex( random_bytes( 6 ) );
        $plugin_root = dirname( __DIR__, 3 );

        try {
            mkdir( $scratch_dir . '/tests/smoke', 0777, true );
            symlink( $plugin_root . '/vendor', $scratch_dir . '/vendor' );
            symlink( $plugin_root . '/src', $scratch_dir . '/src' );
            copy( $this->smoke_script, $scratch_dir . '/tests/smoke/plugin-bootstrap-smoke.php' );
            copy( $plugin_root . '/tests/wp-stubs.php', $scratch_dir . '/tests/wp-stubs.php' );

            file_put_contents(
                $scratch_dir . '/tests/wp-stubs.php',
                "\nnamespace { \$rm_undefined_test_array = []; \$rm_test_val = \$rm_undefined_test_array['trigger_warning']; }\n",
                FILE_APPEND
            );

            $scratch_script = $scratch_dir . '/tests/smoke/plugin-bootstrap-smoke.php';
            $cmd            = sprintf( '%s %s', escapeshellarg( PHP_BINARY ), escapeshellarg( $scratch_script ) );

            [ $exit_code, $stdout, $stderr ] = $this->run_command( $cmd );

            self::assertSame( 1, $exit_code );
            self::assertStringContainsString( 'Smoke test failure:', $stderr );
            self::assertStringContainsString( 'Undefined array key "trigger_warning"', $stderr );
            self::assertStringNotContainsString( 'OK', $stdout );
        } finally {
            $this->remove_directory( $scratch_dir );
        }
    }

    public function test_smoke_script_fails_when_boot_emits_warning(): void {
        $fixture = tempnam( sys_get_temp_dir(), 'rm_smoke_fix_' );
        if ( false === $fixture ) {
            self::fail( 'Failed to create temporary fixture' );
        }

        try {
            file_put_contents(
                $fixture,
                <<<'PHP'
<?php
namespace Racketmanager\Infrastructure\Wordpress\Bootstrap {
    class Plugin_Bootstrap {
        public static function launch( bool $network = false ): void {
            trigger_error( 'Simulated boot warning in Plugin_Bootstrap::launch', E_USER_WARNING );
        }
        public static function container(): ?object {
            return null;
        }
    }
}
PHP
            );

            $cmd = sprintf(
                '%s -d auto_prepend_file=%s %s',
                escapeshellarg( PHP_BINARY ),
                escapeshellarg( $fixture ),
                escapeshellarg( $this->smoke_script )
            );

            [ $exit_code, $stdout, $stderr ] = $this->run_command( $cmd );

            self::assertSame( 1, $exit_code );
            self::assertStringContainsString( 'Smoke test failure: Simulated boot warning in Plugin_Bootstrap::launch', $stderr );
            self::assertStringNotContainsString( 'OK', $stdout );
        } finally {
            if ( file_exists( $fixture ) ) {
                unlink( $fixture );
            }
        }
    }

    public function test_smoke_script_fails_when_container_is_null(): void {
        $fixture = tempnam( sys_get_temp_dir(), 'rm_smoke_fix_' );
        if ( false === $fixture ) {
            self::fail( 'Failed to create temporary fixture' );
        }

        try {
            file_put_contents(
                $fixture,
                <<<'PHP'
<?php
namespace Racketmanager\Infrastructure\Wordpress\Bootstrap {
    class Plugin_Bootstrap {
        public static function launch( bool $network = false ): void {}
        public static function container(): ?object {
            return null;
        }
    }
}
PHP
            );

            $cmd = sprintf(
                '%s -d auto_prepend_file=%s %s',
                escapeshellarg( PHP_BINARY ),
                escapeshellarg( $fixture ),
                escapeshellarg( $this->smoke_script )
            );

            [ $exit_code, $stdout, $stderr ] = $this->run_command( $cmd );

            self::assertSame( 1, $exit_code );
            self::assertStringContainsString( 'Smoke test failure: Plugin_Bootstrap::container() returned null', $stderr );
            self::assertStringNotContainsString( 'OK', $stdout );
        } finally {
            if ( file_exists( $fixture ) ) {
                unlink( $fixture );
            }
        }
    }

    public function test_smoke_script_fails_when_container_wiring_is_broken(): void {
        $fixture = tempnam( sys_get_temp_dir(), 'rm_smoke_fix_' );
        if ( false === $fixture ) {
            self::fail( 'Failed to create temporary fixture' );
        }

        try {
            file_put_contents(
                $fixture,
                <<<'PHP'
<?php
namespace Racketmanager\Infrastructure\Wordpress\Bootstrap {
    class Plugin_Bootstrap {
        public static function launch( bool $network = false ): void {}
        public static function container(): object {
            return new class {
                public function get( string $id ): object {
                    throw new \RuntimeException( 'Simulated broken container wiring for: ' . $id );
                }
            };
        }
    }
}
PHP
            );

            $cmd = sprintf(
                '%s -d auto_prepend_file=%s %s',
                escapeshellarg( PHP_BINARY ),
                escapeshellarg( $fixture ),
                escapeshellarg( $this->smoke_script )
            );

            [ $exit_code, $stdout, $stderr ] = $this->run_command( $cmd );

            self::assertSame( 1, $exit_code );
            self::assertStringContainsString( 'Smoke test failure: Simulated broken container wiring for:', $stderr );
            self::assertStringNotContainsString( 'OK', $stdout );
        } finally {
            if ( file_exists( $fixture ) ) {
                unlink( $fixture );
            }
        }
    }

    public function test_smoke_script_fails_when_shortcode_adapter_method_is_missing(): void {
        $fixture = tempnam( sys_get_temp_dir(), 'rm_smoke_fix_' );
        if ( false === $fixture ) {
            self::fail( 'Failed to create temporary fixture' );
        }

        try {
            file_put_contents(
                $fixture,
                <<<'PHP'
<?php
namespace Racketmanager\Infrastructure\Wordpress\Shortcodes {
    class Shortcode_Registrar {
        public const array SHORTCODE_DEFINITIONS = [
            [ 'test_missing_method_tag', \Racketmanager\Infrastructure\Wordpress\Shortcodes\Matches_Shortcode_Adapter::class, 'missing_handler_method' ],
        ];
    }
}
PHP
            );

            $cmd = sprintf(
                '%s -d auto_prepend_file=%s %s',
                escapeshellarg( PHP_BINARY ),
                escapeshellarg( $fixture ),
                escapeshellarg( $this->smoke_script )
            );

            [ $exit_code, $stdout, $stderr ] = $this->run_command( $cmd );

            self::assertSame( 1, $exit_code );
            self::assertStringContainsString( 'Smoke test failure: Shortcode adapter', $stderr );
            self::assertStringContainsString( 'is missing method missing_handler_method', $stderr );
            self::assertStringNotContainsString( 'OK', $stdout );
        } finally {
            if ( file_exists( $fixture ) ) {
                unlink( $fixture );
            }
        }
    }

    private function remove_directory( string $dir ): void {
        if ( ! is_dir( $dir ) ) {
            return;
        }

        $items = scandir( $dir );
        if ( false === $items ) {
            return;
        }

        foreach ( $items as $item ) {
            if ( '.' === $item || '..' === $item ) {
                continue;
            }
            $path = $dir . '/' . $item;
            if ( is_link( $path ) || is_file( $path ) ) {
                unlink( $path );
            } elseif ( is_dir( $path ) ) {
                $this->remove_directory( $path );
            }
        }

        rmdir( $dir );
    }
}
