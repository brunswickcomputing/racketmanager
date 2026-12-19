<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Login\Services;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Login\Services\Auth_Service;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Application\Ports\Redirect_Gateway_Interface;
use Racketmanager\Application\Ports\User_Capability_Interface;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Application\Login\DTOs\New_User_Data;
use Racketmanager\Application\Login\Ports\User_Account_Gateway_Interface;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use WP_Error;
use WP_User;

#[AllowMockObjectsWithoutExpectations]
final class Auth_Service_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Site_Info_Interface $site_info;
    private Template_Renderer_Interface $renderer;
    private User_Account_Gateway_Interface $accounts;
    private Current_User_Interface $current_user;
    private User_Capability_Interface $capabilities;
    private Redirect_Gateway_Interface $redirects;
    private Auth_Service $service;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $this->site_info = $this->createMock( Site_Info_Interface::class );
        $this->renderer       = $this->createMock( Template_Renderer_Interface::class );
        $this->accounts       = $this->createMock( User_Account_Gateway_Interface::class );
        $this->current_user   = $this->createMock( Current_User_Interface::class );
        $this->capabilities   = $this->createMock( User_Capability_Interface::class );
        $this->redirects      = $this->createMock( Redirect_Gateway_Interface::class );
        $this->redirects->method( 'home_url' )->willReturn( 'https://example.test' );
        $this->redirects->method( 'admin_url' )->willReturn( 'https://example.test/wp-admin/' );
        $this->redirects->method( 'validate_redirect' )->willReturnCallback( static fn( string $url, string $fallback ): string => str_contains( $url, 'evil' ) ? $fallback : $url );
        $this->service        = new Auth_Service( $this->site_info, $this->current_user, $this->renderer, $this->accounts, $this->redirects, $this->capabilities );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function call_service( object $target, string $method, mixed ...$args ): mixed {
        try {
            return $target->$method( ...$args );
        } catch ( \Racketmanager\Domain\Shared\Validation_Failed_Exception $e ) {
            return $e;
        }
    }

    public function test_register_user_returns_error_when_email_invalid(): void {
        $this->accounts->method( 'is_valid_email' )->willReturn( false );
        $this->accounts->expects( $this->never() )->method( 'create_user' );

        $result = $this->call_service( $this->service, 'register_user', 'invalid-email', 'John', 'Doe' );

        $this->assertInstanceOf( \Racketmanager\Domain\Shared\Validation_Failed_Exception::class, $result );
        $this->assertSame( 'email', array_key_first( $result->errors ) );
        $this->assertSame( array( 'email' => \Racketmanager\Application\Auth\Auth_Error::EMAIL->value ), $result->codes );
    }

    public function test_register_user_returns_email_exists_error_when_account_already_exists(): void {
        $email = 'taken@example.com';

        $this->accounts->method( 'is_valid_email' )->willReturn( true );
        $this->accounts->expects( $this->once() )->method( 'account_exists' )->with( $email )->willReturn( true );
        $this->accounts->expects( $this->never() )->method( 'create_user' );

        $this->expectException( Validation_Failed_Exception::class );

        try {
            $this->service->register_user( $email, 'John', 'Doe' );
        } catch ( Validation_Failed_Exception $e ) {
            $this->assertSame( 'email_exists', array_key_first( $e->errors ) );
            $this->assertSame( array( 'email_exists' => \Racketmanager\Application\Auth\Auth_Error::EMAIL_EXISTS->value ), $e->codes );
            throw $e;
        }
    }

    public function test_register_user_creates_user_and_sends_notification(): void {
        $this->accounts->method( 'is_valid_email' )->willReturn( true );
        $this->accounts->method( 'account_exists' )->willReturn( false );
        $this->accounts->method( 'generate_password' )->willReturn( 'custom_secret_pass' );
        $this->accounts->expects( $this->once() )
            ->method( 'create_user' )
            ->with( new New_User_Data( 'newuser@example.com', 'newuser@example.com', 'custom_secret_pass', 'Jane', 'Smith', 'Jane' ) )
            ->willReturn( 99 );
        $this->accounts->expects( $this->once() )->method( 'notify_new_user' )->with( 99 );

        $result = $this->service->register_user( 'newuser@example.com', 'Jane', 'Smith' );

        $this->assertSame( 99, $result );
    }

    public function test_register_user_throws_database_exception_on_insert_failure(): void {
        $this->accounts->method( 'is_valid_email' )->willReturn( true );
        $this->accounts->method( 'account_exists' )->willReturn( false );
        $this->accounts->method( 'create_user' )->willThrowException( new \Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception( 'Failed to insert' ) );
        $this->accounts->expects( $this->never() )->method( 'notify_new_user' );

        $this->expectException( \Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception::class );
        $this->expectExceptionMessage( 'Failed to insert' );
        $this->service->register_user( 'error@example.com', 'Fail', 'User' );
    }

    public function test_register_user_maps_other_insert_errors_to_validation(): void {
        $this->accounts->method( 'is_valid_email' )->willReturn( true );
        $this->accounts->method( 'account_exists' )->willReturn( false );
        $this->accounts->method( 'create_user' )->willThrowException( new \Racketmanager\Domain\Shared\Validation_Failed_Exception( array( 'existing_user_login' => 'Taken' ) ) );

        $result = $this->call_service( $this->service, 'register_user', 'error@example.com', 'Fail', 'User' );

        $this->assertInstanceOf( \Racketmanager\Domain\Shared\Validation_Failed_Exception::class, $result );
        $this->assertSame( array( 'existing_user_login' => 'Taken' ), $result->errors );
    }

    public function test_get_password_hint_returns_formatted_string(): void {
        $hint = $this->service->get_password_hint();

        $this->assertStringContainsString( 'Please use a strong password', $hint );
    }

    public function test_get_email_content_type_returns_html(): void {
        $this->assertSame( 'text/html', $this->service->get_email_content_type() );
    }

    public function test_format_new_user_notification_email_admin(): void {
        $this->accounts->method( 'total_user_count' )->willReturn( 45 );

        $email = $this->service->format_new_user_notification_email_admin( [], 'tester', 'Test Club' );

        $this->assertSame( '[Test Club] New user tester registered.', $email['subject'] );
        $this->assertStringContainsString( 'You now have 45 users', $email['message'] );
    }

    public function test_format_new_user_notification_email_subscriber(): void {
        $this->site_info->method( 'get_site_name' )->willReturn( 'Tennis Org' );
        $this->site_info->method( 'get_site_url' )->willReturn( 'https://tennis.local' );
        $this->site_info->method( 'get_admin_email' )->willReturn( 'admin@tennis.local' );

        $this->accounts->expects( $this->once() )->method( 'create_password_reset_key' )->with( 10 )->willReturn( 'reset-key-xyz' );

        $this->renderer->expects( $this->once() )
            ->method( 'render' )
            ->with(
                'email-welcome',
                $this->callback(
                    function ( array $vars ): bool {
                        return 'Tennis Org' === $vars['site_name']
                        && 'member1' === $vars['user_login']
                        && 'Member One' === $vars['display_name']
                        && str_contains( $vars['action_url'], 'key=reset-key-xyz' )
                        && 'admin@tennis.local' === $vars['email_link'];
                    }
                ),
                'email'
            )
            ->willReturn( '<p>Welcome!</p>' );

        $email = $this->service->format_new_user_notification_email( [], 10, 'member1', 'Member One' );

        $this->assertSame( '<p>Welcome!</p>', $email['message'] );
        $this->assertSame( 'Content-Type: text/html; charset=UTF-8', $email['headers'] );
    }


    public function test_format_retrieve_password_email(): void {

        $this->site_info->method( 'get_site_name' )->willReturn( 'Club' );
        $this->site_info->method( 'get_site_url' )->willReturn( 'https://club.local' );

        $this->renderer->expects( $this->once() )
            ->method( 'render' )
            ->with(
                'email-password-reset',
                $this->callback(
                    function ( array $vars ): bool {
                        return 'player1' === $vars['user_login']
                        && 'Test Player' === $vars['display_name']
                        && str_contains( $vars['action_url'], 'key=key123' );
                    }
                ),
                'email'
            )
            ->willReturn( '<p>Reset link</p>' );

        $html = $this->service->format_retrieve_password_email( 'key123', 'player1', 'Test Player' );

        $this->assertSame( '<p>Reset link</p>', $html );
    }

    public function test_format_password_change_email(): void {
        $user_data = [
            'user_login'   => 'user9',
            'display_name' => 'User Nine',
        ];

        $this->site_info->method( 'get_site_name' )->willReturn( 'Club' );
        $this->site_info->method( 'get_site_url' )->willReturn( 'https://club.local' );
        $this->site_info->method( 'get_admin_email' )->willReturn( 'admin@club.local' );

        $this->renderer->expects( $this->once() )
            ->method( 'render' )
            ->with( 'email-password-change', $this->anything(), 'email' )
            ->willReturn( '<p>Password changed</p>' );

        $result = $this->service->format_password_change_email( [], $user_data );

        $this->assertSame( '<p>Password changed</p>', $result['message'] );
    }

    public function test_format_privacy_personal_data_email(): void {
        $this->site_info->method( 'get_site_name' )->willReturn( 'Club' );
        $this->site_info->method( 'get_site_url' )->willReturn( 'https://club.local' );

        $this->renderer->expects( $this->once() )
            ->method( 'render' )
            ->with( 'email-privacy-personal-data', $this->anything(), 'email' )
            ->willReturn( '<p>Privacy data</p>' );

        $html = $this->service->format_privacy_personal_data_email();

        $this->assertSame( '<p>Privacy data</p>', $html );
    }

    public function test_format_user_request_action_email(): void {
        $this->site_info->method( 'get_site_name' )->willReturn( 'Club' );
        $this->site_info->method( 'get_site_url' )->willReturn( 'https://club.local' );

        $this->renderer->expects( $this->once() )
            ->method( 'render' )
            ->with( 'email-user-request-action', $this->anything(), 'email' )
            ->willReturn( '<p>User action</p>' );

        $html = $this->service->format_user_request_action_email();

        $this->assertSame( '<p>User action</p>', $html );
    }

    public function test_evaluate_redirect_after_login_without_user_id(): void {
        $this->capabilities->expects( $this->never() )->method( 'user_can' );

        $this->assertSame( 'https://example.test', $this->service->evaluate_redirect_after_login( 'https://club.local/target', null ) );
    }

    public function test_evaluate_redirect_after_login_for_administrator(): void {
        $this->capabilities->expects( $this->atLeastOnce() )->method( 'user_can' )->with( 1, 'manage_options' )->willReturn( true );

        $this->assertSame( 'https://club.local/dash', $this->service->evaluate_redirect_after_login( 'https://club.local/dash', 1 ) );
        $this->assertSame( 'https://example.test/wp-admin/', $this->service->evaluate_redirect_after_login( '', 1 ) );
    }

    public function test_evaluate_redirect_after_login_for_subscriber(): void {
        $this->capabilities->method( 'user_can' )->willReturn( false );

        $this->assertSame( 'https://club.local/page', $this->service->evaluate_redirect_after_login( 'https://club.local/page', 2 ) );
        $this->assertSame( 'https://example.test', $this->service->evaluate_redirect_after_login( '', 2 ) );
    }

    public function test_evaluate_redirect_after_login_clears_password_reset_url(): void {
        $this->capabilities->method( 'user_can' )->willReturn( false );

        $this->assertSame( 'https://example.test', $this->service->evaluate_redirect_after_login( 'https://club.local/member-password-reset', 2 ) );
    }

    public function test_evaluate_redirect_after_login_uses_validated_fallback_for_invalid_url(): void {
        $this->capabilities->method( 'user_can' )->willReturn( false );

        $this->assertSame( 'https://example.test', $this->service->evaluate_redirect_after_login( 'https://evil.test/x', 2 ) );
    }

    public function test_get_logged_in_redirect_url_for_given_user(): void {
        $this->capabilities->method( 'user_can' )->willReturnMap( array( array( 1, 'manage_options', true ), array( 2, 'manage_options', false ) ) );

        $this->assertSame( 'https://club.local/custom', $this->service->get_logged_in_redirect_url( 'https://club.local/custom', 1 ) );
        $this->assertSame( 'https://example.test/wp-admin/', $this->service->get_logged_in_redirect_url( null, 1 ) );
        $this->assertSame( 'https://example.test', $this->service->get_logged_in_redirect_url( 'https://club.local/custom', 2 ) );
    }

    public function test_get_logged_in_redirect_url_for_current_user(): void {
        $this->current_user->expects( $this->atLeastOnce() )->method( 'can' )->with( 'manage_options' )->willReturn( true );

        $this->assertSame( 'https://example.test/wp-admin/', $this->service->get_logged_in_redirect_url() );
    }
}
