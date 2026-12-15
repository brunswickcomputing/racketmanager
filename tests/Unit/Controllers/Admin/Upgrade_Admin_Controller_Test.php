<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Controllers\Upgrade_Admin_Controller;
use Racketmanager\Admin\View_Models\Upgrade_Page_View_Model;
use Racketmanager\Application\Admin\DTO\Database_Upgrade_Result;
use Racketmanager\Application\Admin\Exceptions\Database_Upgrade_Failed_Exception;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Admin\Ports\Database_Upgrade_Runner_Interface;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;

require_once __DIR__ . '/../../../wp-stubs.php';

if ( ! defined( 'RACKETMANAGER_DBVERSION' ) ) {
    define( 'RACKETMANAGER_DBVERSION', '10.0.23' );
}

#[AllowMockObjectsWithoutExpectations]
final class Upgrade_Admin_Controller_Test extends TestCase {

    private Action_Guard_Interface $guard;
    private Database_Upgrade_Runner_Interface $runner;
    private Upgrade_Admin_Controller $controller;

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wp_stubs_esc_html_callback'] = fn( $t ) => htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' );

        $this->guard  = $this->createMock( Action_Guard_Interface::class );
        $this->runner = $this->createMock( Database_Upgrade_Runner_Interface::class );
        $options      = $this->createStub( Option_Service::class );
        $options->method( 'get_options' )->willReturn( array( 'dbversion' => '10.0.17' ) );

        $this->controller = new Upgrade_Admin_Controller( $options, $this->guard, $this->runner );
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_esc_html_callback'] );
        parent::tearDown();
    }

    public function test_capability_check_fails_on_get(): void {
        $this->guard->expects( self::once() )
            ->method( 'assert_capability' )
            ->with( 'manage_racketmanager' )
            ->willThrowException( new Invalid_Status_Exception( 'Permission denied' ) );

        $this->expectException( Invalid_Status_Exception::class );

        $this->controller->upgrade_page( array(), array() );
    }

    public function test_get_upgrade_page_returns_view_model(): void {
        $result = $this->controller->upgrade_page( array(), array() );

        self::assertInstanceOf( Upgrade_Page_View_Model::class, $result['view_model'] );
        self::assertSame( '10.0.17', $result['view_model']->installed );
        self::assertSame( RACKETMANAGER_DBVERSION, $result['view_model']->latest_version );
    }

    public function test_post_upgrade_executes_and_reports_log_lines(): void {
        $this->guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_upgrade', 'manage_racketmanager' );
        $this->runner->expects( self::once() )->method( 'run' )
            ->willReturn( new Database_Upgrade_Result( array( 'Step one', 'Step two' ), array( '10.0.18' ) ) );

        $result = $this->controller->upgrade_page( array( 'page' => 'racketmanager' ), array( 'doUpgrade' => '1' ) );

        self::assertStringContainsString( 'page=racketmanager', $result['redirect'] );
        self::assertFalse( $result['message_type'] );
        self::assertSame( 'Upgrade successful<p>Step one</p><p>Step two</p>', $result['message'] );
        self::assertSame( array( 'Step one', 'Step two' ), $result['flash_data']['upgrade_log'] );
        self::assertSame( array( '10.0.18' ), $result['flash_data']['applied_versions'] );
    }

    public function test_post_upgrade_reports_typed_failure_with_version_and_log(): void {
        $log_line = '<script>x</script> [code] C:\path';
        $this->runner->method( 'run' )->willThrowException(
            new Database_Upgrade_Failed_Exception( '10.0.18', 'Table missing', array( 'Step one', $log_line ), array( '10.0.17' ) )
        );

        $result = $this->controller->upgrade_page( array(), array( 'doUpgrade' => '1' ) );

        self::assertTrue( $result['message_type'] );
        self::assertStringContainsString( '<p>Upgrade failed</p>', $result['message'] );
        self::assertStringContainsString( '&lt;script&gt;x&lt;/script&gt; &#91;code&#93; C:&#92;path', $result['message'] );
        self::assertStringNotContainsString( '<script>', $result['message'] );
        self::assertStringNotContainsString( '[code]', $result['message'] );
        self::assertStringNotContainsString( 'C:\path', $result['message'] );
        self::assertStringContainsString( '10.0.18', $result['message'] );
        self::assertStringContainsString( 'Table missing', $result['message'] );
        self::assertSame( array( 'Step one', $log_line ), $result['flash_data']['upgrade_log'] );
        self::assertSame( array( '10.0.17' ), $result['flash_data']['applied_versions'] );
    }

    public function test_failure_message_is_escaped_for_shortcodes(): void {
        $this->runner->method( 'run' )->willThrowException(
            new Database_Upgrade_Failed_Exception( '10.0.18', 'Bad <b>[tag]</b> C:\path', array(), array() )
        );

        $result = $this->controller->upgrade_page( array(), array( 'doUpgrade' => '1' ) );

        self::assertStringNotContainsString( '[tag]', $result['message'] );
        self::assertStringNotContainsString( '<b>', $result['message'] );
        self::assertStringContainsString( '&#91;tag&#93;', $result['message'] );
        self::assertStringContainsString( '&lt;b&gt;', $result['message'] );
        self::assertStringContainsString( 'C:&#92;path', $result['message'] );
        self::assertStringNotContainsString( 'C:\path', $result['message'] );
    }

    public function test_guard_failure_redirects_without_running_upgrade(): void {
        $this->guard->method( 'assert_allowed' )->willThrowException( new Invalid_Status_Exception( 'Nonce failed' ) );
        $this->runner->expects( self::never() )->method( 'run' );

        $result = $this->controller->upgrade_page( array(), array( 'doUpgrade' => '1' ) );

        self::assertTrue( $result['message_type'] );
        self::assertSame( 'Nonce failed', $result['message'] );
    }
}
