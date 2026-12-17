<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Auth;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Auth\Wp_Redirect_Gateway;

final class Wp_Redirect_Gateway_Test extends TestCase {
    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_user_can_callback'] );
    }

    public function test_urls_and_validation(): void {
        $g = new Wp_Redirect_Gateway();
        $this->assertSame( 'https://example.test/x', $g->home_url( 'x' ) );
        $this->assertSame( 'https://example.test/wp-admin/y', $g->admin_url( 'y' ) );
        $this->assertSame( '/y', $g->validate_redirect( '/y', '/z' ) );
        $this->assertSame( '/z', $g->validate_redirect( '', '/z' ) );
    }
}
