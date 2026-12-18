<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Auth;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Auth\Wp_Redirect_Gateway;

final class Wp_Redirect_Gateway_Test extends TestCase {
    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_user_can_callback'], $GLOBALS['wp_stubs_esc_url_callback'] );
    }

    public function test_login_url_sanitize_escape_and_decode(): void {
        $g = new Wp_Redirect_Gateway();
        $this->assertSame( 'https://example.com/wp-login.php', $g->login_url() );
        $this->assertSame( 'https://a.test/x%20y', $g->sanitize_url( 'https://a.test/x y' ) );
        $GLOBALS['wp_stubs_esc_url_callback'] = static fn( $u ) => str_replace( '&', '&#038;', $u );
        $this->assertSame( 'https://a.test/?a=1&#038;b=2', $g->escape_url( 'https://a.test/?a=1&b=2' ) );
    }

    public function test_urls_and_validation(): void {
        $g = new Wp_Redirect_Gateway();
        $this->assertSame( 'https://example.test/x', $g->home_url( 'x' ) );
        $this->assertSame( 'https://example.test/wp-admin/y', $g->admin_url( 'y' ) );
        $this->assertSame( '/y', $g->validate_redirect( '/y', '/z' ) );
        $this->assertSame( '/z', $g->validate_redirect( '', '/z' ) );
    }
}
