<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Racketmanager\Activator;

/**
 * Audit N-16: Activator registers the option with autoload false and leaves the deprecated argument alone.
 */
final class Activator_Add_Option_Test extends TestCase {
    protected function setUp(): void {
        parent::setUp();
        unset( $GLOBALS['wp_stubs_add_option_calls'], $GLOBALS['wp_stubs_options'] );
        $GLOBALS['wp_stubs_is_page'] = true;
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_add_option_calls'], $GLOBALS['wp_stubs_options'], $GLOBALS['wp_stubs_is_page'], $GLOBALS['wp_stubs_wp_insert_post_calls'] );
        parent::tearDown();
    }

    public function test_activate_adds_option_with_autoload_false(): void {
        $this->activate_without_install();

        $calls = $GLOBALS['wp_stubs_add_option_calls'] ?? array();
        $this->assertCount( 1, $calls );
        $this->assertSame( 'racketmanager', $calls[0]['option'] );
        $this->assertSame( '', $calls[0]['deprecated'] );
        $this->assertFalse( $calls[0]['autoload'] );
        $this->assertArrayHasKey( 'version', $calls[0]['value'] );
        $this->assertArrayHasKey( 'dbversion', $calls[0]['value'] );
        $this->assertArrayHasKey( 'colors', $calls[0]['value'] );
    }

    public function test_activate_does_not_add_option_when_it_exists(): void {
        $GLOBALS['wp_stubs_options'] = array( 'racketmanager' => array( 'version' => 'x' ) );

        $this->activate_without_install();

        $this->assertArrayNotHasKey( 'wp_stubs_add_option_calls', $GLOBALS );
    }

    /**
     * Run activation with the schema install skipped, because it needs a real database and dbDelta.
     */
    private function activate_without_install(): void {
        $activator = new class() extends Activator {
            public static function install(): void {
            }
        };
        $activator::activate();
    }
}
