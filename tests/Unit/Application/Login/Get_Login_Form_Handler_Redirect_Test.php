<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Login;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Login\Queries\Get_Login_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Login_Form_Query;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Redirect_Gateway_Interface;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Services\Settings_Service;

final class Get_Login_Form_Handler_Redirect_Test extends TestCase {
    private function handler( Redirect_Gateway_Interface $redirects ): Get_Login_Form_Handler {
        $options = $this->createStub( Option_Gateway_Interface::class );
        $options->method( 'get_option' )->willReturnCallback(
            static fn( string $key, mixed $fallback = '' ) => match ( $key ) {
                'blogname' => 'Tom &amp; Co',
                'siteurl'  => 'https://site.test',
                default    => $fallback,
            }
        );
        $site_info = $this->createStub( Site_Info_Interface::class );
        $site_info->method( 'get_site_name' )->willReturn( 'Tom & Co' );
        return new Get_Login_Form_Handler( $options, new Settings_Service( [] ), $redirects, $site_info );
    }

    public function test_logged_in_redirect_sanitises_then_escapes(): void {
        $redirects = $this->createMock( Redirect_Gateway_Interface::class );
        $redirects->expects( $this->once() )->method( 'sanitize_url' )->with( 'https://x.test/a b' )->willReturn( 'https://x.test/a%20b' );
        $redirects->expects( $this->once() )->method( 'escape_url' )->with( 'https://x.test/a%20b' )->willReturn( 'ESCAPED' );

        $result = $this->handler( $redirects )->handle( new Get_Login_Form_Query( redirect_to: 'https://x.test/a b', is_logged_in: true ) );

        $this->assertSame( '<script>location.href = "ESCAPED"</script>', $result->raw_html );
    }

    public function test_logged_in_without_redirect_uses_home_url(): void {
        $redirects = $this->createStub( Redirect_Gateway_Interface::class );
        $redirects->method( 'home_url' )->willReturn( 'https://home.test' );
        $redirects->method( 'escape_url' )->willReturnArgument( 0 );

        $result = $this->handler( $redirects )->handle( new Get_Login_Form_Query( is_logged_in: true, request_method: 'POST', redirect_to: 'https://x.test' ) );

        $this->assertSame( '<script>location.href = "https://home.test"</script>', $result->raw_html );
    }

    public function test_malicious_redirect_rejected_by_gateway_yields_empty_redirect(): void {
        $redirects = $this->createMock( Redirect_Gateway_Interface::class );
        $redirects->method( 'sanitize_url' )->willReturnArgument( 0 );
        $redirects->expects( $this->once() )->method( 'validate_redirect' )->with( 'https://evil.test/', '' )->willReturn( '' );

        $result = $this->handler( $redirects )->handle( new Get_Login_Form_Query( redirect_to: 'https://evil.test/' ) );

        $this->assertSame( '', $result->vars['redirect'] );
        $this->assertSame( 'Tom & Co', $result->vars['site_name'] );
    }

    public function test_referer_is_validated_with_empty_fallback(): void {
        $redirects = $this->createMock( Redirect_Gateway_Interface::class );
        $redirects->expects( $this->once() )->method( 'validate_redirect' )->with( 'https://site.test/page', '' )->willReturn( 'https://site.test/page' );

        $result = $this->handler( $redirects )->handle( new Get_Login_Form_Query( referer: 'https://site.test/page' ) );

        $this->assertSame( 'https://site.test/page', $result->vars['redirect'] );
    }
}
