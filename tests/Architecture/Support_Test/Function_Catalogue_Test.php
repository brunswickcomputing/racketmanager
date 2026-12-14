<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture\Support_Test;

use PHPUnit\Framework\TestCase;
use Racketmanager\Tests\Architecture\Support\Function_Catalogue;

final class Function_Catalogue_Test extends TestCase {
    public function test_is_resolved_recognizes_php_internal_functions(): void {
        $catalogue = new Function_Catalogue(
            php_functions: [ 'strlen', 'array_map' ],
            wordpress_functions: [],
            plugin_functions: []
        );

        self::assertTrue( $catalogue->is_resolved( 'Racketmanager\strlen', 'strlen' ) );
        self::assertTrue( $catalogue->is_resolved( 'strlen', null ) );
        self::assertTrue( $catalogue->is_resolved( 'Racketmanager\ARRAY_MAP', 'ARRAY_MAP' ) );
        self::assertFalse( $catalogue->is_resolved( 'Racketmanager\non_existent_func', 'non_existent_func' ) );
    }

    public function test_is_resolved_recognizes_wordpress_functions(): void {
        $catalogue = new Function_Catalogue(
            php_functions: [],
            wordpress_functions: [ 'esc_html', 'get_header' ],
            plugin_functions: []
        );

        self::assertTrue( $catalogue->is_resolved( 'Racketmanager\esc_html', 'esc_html' ) );
        self::assertTrue( $catalogue->is_resolved( 'esc_html', null ) );
        self::assertTrue( $catalogue->is_resolved( 'Racketmanager\GET_HEADER', 'GET_HEADER' ) );
        self::assertFalse( $catalogue->is_resolved( 'Racketmanager\missing', 'missing' ) );
    }

    public function test_is_resolved_recognizes_plugin_functions(): void {
        $catalogue = new Function_Catalogue(
            php_functions: [],
            wordpress_functions: [],
            plugin_functions: [ 'Racketmanager\maybe_buffer_export', 'custom_global' ]
        );

        self::assertTrue( $catalogue->is_resolved( 'Racketmanager\maybe_buffer_export', 'maybe_buffer_export' ) );
        self::assertTrue( $catalogue->is_resolved( 'Racketmanager\MAYBE_BUFFER_EXPORT', null ) );
        self::assertTrue( $catalogue->is_resolved( 'Racketmanager\custom_global', 'custom_global' ) );
        self::assertFalse( $catalogue->is_resolved( 'Racketmanager\other', 'other' ) );
    }

    public function test_is_resolved_honors_allowlist(): void {
        $catalogue = new Function_Catalogue();

        self::assertTrue( $catalogue->is_resolved( 'Racketmanager\sydney_masonry_data', 'sydney_masonry_data', [ 'sydney_masonry_data' ] ) );
        self::assertTrue( $catalogue->is_resolved( 'Racketmanager\SYDNEY_MASONRY_DATA', 'SYDNEY_MASONRY_DATA', [ 'sydney_masonry_data' ] ) );
        self::assertFalse( $catalogue->is_resolved( 'Racketmanager\other', 'other', [ 'sydney_masonry_data' ] ) );
    }

    public function test_fully_qualified_missing_function_fails(): void {
        $catalogue = new Function_Catalogue(
            php_functions: [ 'strlen' ],
            wordpress_functions: [ 'esc_html' ],
            plugin_functions: [ 'Racketmanager\maybe_buffer_export' ]
        );

        self::assertFalse( $catalogue->is_resolved( 'Racketmanager\missing_func', null ) );
    }

    public function test_tokenize_wordpress_stubs_extracts_functions_and_skips_methods(): void {
        $stubs_code = <<<'PHP'
<?php
namespace {
    function esc_html($text) {}
    function &ref_func() {}
    class My_Class {
        public function class_method() {}
    }
    class Style_Engine {
        public function helper(): string {
            return self::class;
        }
        public function get_store(): void {}
    }
}
namespace WpOrg\Requests {
    function request_helper() {}
    interface Request_Interface {
        public function interface_method();
    }
}
PHP;
        $temp_file = sys_get_temp_dir() . '/rm_wp_stubs_test_' . uniqid() . '.php';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture creation.
        file_put_contents( $temp_file, $stubs_code );

        try {
            $extracted = Function_Catalogue::parse_wordpress_stubs( $temp_file );

            self::assertArrayHasKey( 'esc_html', $extracted );
            self::assertArrayHasKey( 'ref_func', $extracted );
            self::assertArrayHasKey( strtolower( 'WpOrg\Requests\request_helper' ), $extracted );
            self::assertArrayNotHasKey( 'class_method', $extracted );
            self::assertArrayNotHasKey( 'helper', $extracted );
            self::assertArrayNotHasKey( 'get_store', $extracted );
            self::assertArrayNotHasKey( 'interface_method', $extracted );
        } finally {
            if ( file_exists( $temp_file ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
                unlink( $temp_file );
            }
        }
    }

    public function test_parse_wordpress_stubs_throws_clear_exception_when_missing(): void {
        $this->expectException( \RuntimeException::class );
        $this->expectExceptionMessage( 'Run `composer install` (with dev dependencies) to install php-stubs/wordpress-stubs.' );

        Function_Catalogue::parse_wordpress_stubs( '/non/existent/path/wordpress-stubs.php' );
    }

    public function test_real_wordpress_stubs_does_not_contain_class_methods(): void {
        $stubs = Function_Catalogue::wordpress_stubs_functions();

        self::assertArrayHasKey( 'esc_html', $stubs );
        self::assertArrayHasKey( 'get_header', $stubs );
        self::assertArrayNotHasKey( 'get_store', $stubs );
        self::assertArrayNotHasKey( 'parse_block_styles', $stubs );
        self::assertArrayNotHasKey( 'compile_css', $stubs );
        self::assertArrayNotHasKey( 'compile_stylesheet_from_css_rules', $stubs );
    }
}
