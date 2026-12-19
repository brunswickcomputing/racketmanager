<?php
declare( strict_types=1 );

// phpcs:disable Universal.NamingConventions.NoReservedKeywordParameterNames -- legacy test debt.

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Shortcodes;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Login\DTOs\Login_Form_Result;
use Racketmanager\Application\Login\DTOs\Member_Account_Form_Result;
use Racketmanager\Application\Login\DTOs\Password_Lost_Form_Result;
use Racketmanager\Application\Login\DTOs\Password_Reset_Form_Result;
use Racketmanager\Application\Login\Queries\Get_Login_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Login_Form_Query;
use Racketmanager\Application\Login\Queries\Get_Member_Account_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Member_Account_Form_Query;
use Racketmanager\Application\Login\Queries\Get_Password_Lost_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Password_Lost_Form_Query;
use Racketmanager\Application\Login\Queries\Get_Password_Reset_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Password_Reset_Form_Query;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Login_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

class Login_Shortcode_Adapter_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Login_Shortcode_Adapter $adapter;
    private Get_Login_Form_Handler $login_form_handler;
    private Get_Password_Lost_Form_Handler $password_lost_form_handler;
    private Get_Password_Reset_Form_Handler $password_reset_form_handler;
    private Get_Member_Account_Form_Handler $member_account_form_handler;
    private \stdClass $renderer_capture;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $this->renderer_capture = new \stdClass();
        $renderer               = new class( $this->renderer_capture ) implements View_Renderer_Interface {
            public function __construct( private \stdClass $capture ) {}

            public function render( string $template, object|array $data, array $additional_vars = [] ): void {}
            public function render_to_string( string $template, object|array $data, array $additional_vars = [] ): string {
                $this->capture->template = $template;
                $this->capture->vars     = $additional_vars;
                return '<div class="rendered">' . $template . '</div>';
            }
            public function template_exists( string $template ): bool {
                return true;
            }
        };

        $view_presenter = new Shortcode_View_Presenter( new \Racketmanager\Presentation\View\Shortcode_Template_Renderer( $renderer, new Club_Presenter(), new Player_Presenter() ) );
        $this->login_form_handler         = $this->createStub( Get_Login_Form_Handler::class );
        $this->password_lost_form_handler  = $this->createStub( Get_Password_Lost_Form_Handler::class );
        $this->password_reset_form_handler = $this->createStub( Get_Password_Reset_Form_Handler::class );
        $this->member_account_form_handler = $this->createStub( Get_Member_Account_Form_Handler::class );

        $this->adapter = new Login_Shortcode_Adapter(
            $view_presenter,
            $this->login_form_handler,
            $this->password_lost_form_handler,
            $this->password_reset_form_handler,
            $this->member_account_form_handler,
            new Wp_Http_Request()
        );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_login_form_returns_string(): void {
        $this->login_form_handler->method( 'handle' )
            ->willReturn( Login_Form_Result::html( '<form class="login-form" action="/login">Sign in</form>' ) );

        $output = $this->adapter->login_form( [] );
        $this->assertStringContainsString( 'login-form', $output );
        $this->assertStringContainsString( 'Sign in', $output );
    }

    public function test_render_login_form_returns_logged_out_markup(): void {
        $this->login_form_handler->method( 'handle' )
            ->willReturn( Login_Form_Result::html( '<form class="custom-login-form">Email</form>' ) );

        $output = $this->adapter->render_login_form( [] );
        $this->assertStringContainsString( 'custom-login-form', $output );
    }

    public function test_render_password_lost_form_returns_string(): void {
        $this->password_lost_form_handler->method( 'handle' )
            ->willReturn( Password_Lost_Form_Result::html( '<form class="lost-password-form">Reset</form>' ) );

        $output = $this->adapter->render_password_lost_form( [] );
        $this->assertStringContainsString( 'lost-password-form', $output );
    }

    public function test_render_password_reset_form_returns_string(): void {
        $this->password_reset_form_handler->method( 'handle' )
            ->willReturn( Password_Reset_Form_Result::html( '<form class="reset-form">Update</form>' ) );

        $output = $this->adapter->render_password_reset_form( [] );
        $this->assertStringContainsString( 'reset-form', $output );
    }

    public function test_password_lost_error_codes_are_mapped_into_template_vars(): void {
        $this->password_lost_form_handler->method( 'handle' )
            ->willReturn( Password_Lost_Form_Result::template( 'form-password-lost', array( 'error_codes' => array( 'expiredkey', ' invalidkey' ) ) ) );

        $this->adapter->render_password_lost_form( [] );

        $this->assertSame( 'forms/form-password-lost', $this->renderer_capture->template );
        $this->assertSame(
            array( 'Password reset link has expired.', 'Password reset link has expired.' ),
            $this->renderer_capture->vars['errors']
        );
    }

    public function test_password_reset_error_codes_are_mapped_into_template_vars(): void {
        $this->password_reset_form_handler->method( 'handle' )
            ->willReturn( Password_Reset_Form_Result::template( 'form-password-reset', array( 'error_codes' => array( 'expiredkey', ' invalidkey' ) ) ) );

        $this->adapter->render_password_reset_form( [] );

        $this->assertSame( 'forms/form-password-reset', $this->renderer_capture->template );
        $this->assertSame(
            array( 'Password reset link has expired.', 'Password reset link has expired.' ),
            $this->renderer_capture->vars['errors']
        );
    }

    public function test_generate_member_account_form_returns_string(): void {
        $this->member_account_form_handler->method( 'handle' )
            ->willReturn( Member_Account_Form_Result::html( '<form class="member-account-form">Account</form>' ) );

        $output = $this->adapter->generate_member_account_form( [] );
        $this->assertStringContainsString( 'member-account-form', $output );
    }

    public function test_member_account_form_template_receives_opt_in_choices(): void {
        $this->member_account_form_handler->method( 'handle' )
            ->willReturn( Member_Account_Form_Result::template( 'form-member-account', [ 'user' => 'u' ] ) );

        $this->adapter->generate_member_account_form( [] );

        $this->assertSame( 'forms/form-member-account', $this->renderer_capture->template );
        $this->assertSame( \Racketmanager\Infrastructure\Wordpress\Messages\Email_Opt_In_Lookup::all(), $this->renderer_capture->vars['opt_in_choices'] );
    }

    public function test_render_login_form_with_empty_action_override_passes_get_action_to_handler(): void {
        $_GET['action'] = 'register';

        try {
            $login_form_handler = $this->createMock( Get_Login_Form_Handler::class );
            $login_form_handler->expects( $this->once() )
                ->method( 'handle' )
                ->with(
                    $this->callback(
                        static function ( Get_Login_Form_Query $query ): bool {
                            return 'register' === $query->action;
                        }
                    )
                )
                ->willReturn( Login_Form_Result::html( '<div data-tabid="registration"></div>' ) );

            $view_presenter = $this->createStub( Shortcode_View_Presenter::class );
            $view_presenter->method( 'render' )->willReturnCallback( static fn( Shortcode_View_Model $vm ) => $vm->raw_html );

            $adapter = new Login_Shortcode_Adapter(
                $view_presenter,
                $login_form_handler,
                $this->password_lost_form_handler,
                $this->password_reset_form_handler,
                $this->member_account_form_handler,
                new Wp_Http_Request()
            );

            $output = $adapter->render_login_form( [], '' );
            $this->assertStringContainsString( 'data-tabid="registration"', $output );
        } finally {
            unset( $_GET['action'] );
        }
    }

    public function test_render_login_form_renders_real_registration_tab_when_action_override_is_empty_string(): void {
        $_GET['action'] = 'register';

        try {
            $option_gateway = $this->createStub( \Racketmanager\Application\Ports\Option_Gateway_Interface::class );
            $option_gateway->method( 'get_option' )->willReturnCallback(
                static fn( string $name, mixed $default = false ) => match ( $name ) {
                    'users_can_register' => true,
                    'blogname'           => 'Leigh Tennis',
                    'siteurl'            => 'https://example.test',
                    default              => $default,
                }
            );

            $real_handler     = new Get_Login_Form_Handler( $option_gateway, new \Racketmanager\Services\Settings_Service( [] ), new \Racketmanager\Infrastructure\Wordpress\Auth\Wp_Redirect_Gateway(), new \Racketmanager\Infrastructure\Wordpress\Options\Option_Service( $option_gateway ) );
            $php_renderer     = new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
            $view_presenter   = new Shortcode_View_Presenter( new Shortcode_Template_Renderer( $php_renderer, new Club_Presenter(), new Player_Presenter() ) );
            $security_service = $this->createStub( \Racketmanager\Application\Ports\Security_Service_Interface::class );
            $security_service->method( 'is_user_logged_in' )->willReturn( false );

            $adapter = new Login_Shortcode_Adapter(
                $view_presenter,
                $real_handler,
                $this->password_lost_form_handler,
                $this->password_reset_form_handler,
                $this->member_account_form_handler,
                new Wp_Http_Request(),
                security_service: $security_service
            );

            $output = $adapter->render_login_form( [], '' );
            $this->assertStringContainsString( 'data-tabid="registration"', $output );
            $this->assertStringContainsString( 'id="registration-tab"', $output );
            $this->assertStringContainsString( 'id="registration"', $output );
        } finally {
            unset( $_GET['action'] );
        }
    }

    public function test_render_login_form_renders_real_login_errors_and_redirect_field_from_producer(): void {
        $_REQUEST['login']       = 'empty_username,incorrect_password';
        $_REQUEST['redirect_to'] = 'https://example.test/matches';

        try {
            $option_gateway = $this->createStub( \Racketmanager\Application\Ports\Option_Gateway_Interface::class );
            $option_gateway->method( 'get_option' )->willReturnCallback(
                static fn( string $name, mixed $default = false ) => match ( $name ) {
                    'users_can_register' => true,
                    'blogname'           => 'Leigh Tennis',
                    'siteurl'            => 'https://example.test',
                    default              => $default,
                }
            );

            $real_handler     = new Get_Login_Form_Handler( $option_gateway, new \Racketmanager\Services\Settings_Service( [] ), new \Racketmanager\Infrastructure\Wordpress\Auth\Wp_Redirect_Gateway(), new \Racketmanager\Infrastructure\Wordpress\Options\Option_Service( $option_gateway ) );
            $php_renderer     = new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
            $view_presenter   = new Shortcode_View_Presenter( new Shortcode_Template_Renderer( $php_renderer, new Club_Presenter(), new Player_Presenter() ) );
            $security_service = $this->createStub( \Racketmanager\Application\Ports\Security_Service_Interface::class );
            $security_service->method( 'is_user_logged_in' )->willReturn( false );

            $adapter = new Login_Shortcode_Adapter(
                $view_presenter,
                $real_handler,
                $this->password_lost_form_handler,
                $this->password_reset_form_handler,
                $this->member_account_form_handler,
                new Wp_Http_Request(),
                security_service: $security_service
            );

            $output = $adapter->render_login_form( [], '' );

            $this->assertStringContainsString( 'data-tabid="login"', $output );
            $this->assertStringContainsString( 'Email address must be entered.', $output );
            $this->assertStringContainsString( 'Incorrect password.', $output );
            $this->assertStringContainsString( 'name="redirect_to" value="https://example.test/matches"', $output );
        } finally {
            unset( $_REQUEST['login'], $_REQUEST['redirect_to'] );
        }
    }

    public function test_render_login_form_renders_real_registration_errors_and_recaptcha_key_from_producer(): void {
        $_GET['action']               = 'register';
        $_REQUEST['register-errors']  = 'first_name,last_name';

        try {
            $option_gateway = $this->createStub( \Racketmanager\Application\Ports\Option_Gateway_Interface::class );
            $option_gateway->method( 'get_option' )->willReturnCallback(
                static fn( string $name, mixed $default = false ) => match ( $name ) {
                    'users_can_register' => true,
                    'blogname'           => 'Leigh Tennis',
                    'siteurl'            => 'https://example.test',
                    default              => $default,
                }
            );

            $settings_service = new \Racketmanager\Services\Settings_Service(
                [
                    'keys' => [ 'recaptchaSiteKey' => 'test-recaptcha-key-xyz' ],
                ]
            );

            $real_handler     = new Get_Login_Form_Handler( $option_gateway, $settings_service, new \Racketmanager\Infrastructure\Wordpress\Auth\Wp_Redirect_Gateway(), new \Racketmanager\Infrastructure\Wordpress\Options\Option_Service( $option_gateway ) );
            $php_renderer     = new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
            $view_presenter   = new Shortcode_View_Presenter( new Shortcode_Template_Renderer( $php_renderer, new Club_Presenter(), new Player_Presenter() ) );
            $security_service = $this->createStub( \Racketmanager\Application\Ports\Security_Service_Interface::class );
            $security_service->method( 'is_user_logged_in' )->willReturn( false );

            $adapter = new Login_Shortcode_Adapter(
                $view_presenter,
                $real_handler,
                $this->password_lost_form_handler,
                $this->password_reset_form_handler,
                $this->member_account_form_handler,
                new Wp_Http_Request(),
                security_service: $security_service
            );

            $output = $adapter->render_login_form( [], '' );

            $this->assertStringContainsString( 'data-tabid="registration"', $output );
            $this->assertStringContainsString( 'First name must be entered', $output );
            $this->assertStringContainsString( 'Last name must be entered', $output );
            $this->assertStringContainsString( 'data-sitekey="test-recaptcha-key-xyz"', $output );
        } finally {
            unset( $_GET['action'], $_REQUEST['register-errors'] );
        }
    }

    public function test_login_notice_is_mapped_to_text(): void {
        $this->login_form_handler->method( 'handle' )->willReturn( Login_Form_Result::notice( \Racketmanager\Application\Auth\Auth_Error::REGISTRATION_NOT_ALLOWED ) );
        $this->assertStringContainsString( 'Registering new users is currently not allowed', $this->adapter->render_login_form( [] ) );
    }

    public function test_password_lost_notice_is_mapped_to_text(): void {
        $this->password_lost_form_handler->method( 'handle' )->willReturn( Password_Lost_Form_Result::notice( \Racketmanager\Application\Auth\Auth_Error::ALREADY_SIGNED_IN ) );
        $this->assertStringContainsString( 'You are already signed in', $this->adapter->render_password_lost_form( [] ) );
    }

    public function test_password_reset_notice_is_mapped_to_text(): void {
        $this->password_reset_form_handler->method( 'handle' )->willReturn( Password_Reset_Form_Result::notice( \Racketmanager\Application\Auth\Auth_Error::INVALID_RESET_LINK ) );
        $this->assertStringContainsString( 'Invalid password reset link.', $this->adapter->render_password_reset_form( [] ) );
    }

    public function test_member_account_notice_is_mapped_to_text(): void {
        $this->member_account_form_handler->method( 'handle' )->willReturn( Member_Account_Form_Result::notice( \Racketmanager\Application\Auth\Auth_Error::SIGN_IN_REQUIRED ) );
        $this->assertStringContainsString( 'You must be signed in to access this page', $this->adapter->generate_member_account_form( [] ) );
    }
}
