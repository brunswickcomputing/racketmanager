<?php
declare( strict_types=1 );
/**
 * Auth Service for RacketManager
 *
 * @package    RacketManager
 * @subpackage Application/Login/Services
 */

namespace Racketmanager\Application\Login\Services;

use Racketmanager\Application\Login\DTOs\New_User_Data;
use Racketmanager\Application\Login\Ports\User_Account_Gateway_Interface;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Shared\Not_Permitted_Exception;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Application\Ports\Redirect_Gateway_Interface;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Application\Ports\User_Capability_Interface;

/**
 * Service handling pure authentication, registration, notification formatting,
 * and redirect target resolution.
 */
readonly class Auth_Service {
    /**
     * Auth_Service constructor.
     *
     * @param Site_Info_Interface            $site_info         Site information.
     * @param Current_User_Interface         $current_user      Current user port.
     * @param Template_Renderer_Interface    $template_renderer Template renderer.
     * @param User_Account_Gateway_Interface $accounts          User account gateway.
     * @param Redirect_Gateway_Interface     $redirects         Redirect gateway.
     * @param User_Capability_Interface      $capabilities      User capability port.
     */
    public function __construct(
        private Site_Info_Interface $site_info,
        private Current_User_Interface $current_user,
        private Template_Renderer_Interface $template_renderer,
        private User_Account_Gateway_Interface $accounts,
        private Redirect_Gateway_Interface $redirects,
        private User_Capability_Interface $capabilities
    ) {
    }

    /**
     * Validates and completes the new user signup process.
     *
     * @param string $email      The new user's email address.
     * @param string $firstname  The new user's first name.
     * @param string $last_name  The new user's last name.
     *
     * @return int The id of the user that was created.
     * @throws Validation_Failed_Exception When the email is invalid, already registered, or rejected by WordPress.
     * @throws Database_Operation_Exception When the user record cannot be stored.
     */
    public function register_user( string $email, string $firstname, string $last_name ): int {
        $this->validate_registration_email( $email );

        // Generate the password so that the subscriber will have to check email...
        $password = $this->accounts->generate_password();

        $user_id = $this->accounts->create_user( new New_User_Data( $email, $email, $password, $firstname, $last_name, $firstname ) );
        $this->accounts->notify_new_user( $user_id );

        return $user_id;
    }

    /**
     * Validates email address format and uniqueness for user registration.
     *
     * @param string $email Email address to validate.
     *
     * @return void
     * @throws Validation_Failed_Exception When the email is invalid or already registered.
     */
    private function validate_registration_email( string $email ): void {
        // Email address is used as both username and email. It is also the only
        // parameter we need to validate.
        if ( ! $this->accounts->is_valid_email( $email ) ) {
            throw new Validation_Failed_Exception( array( 'email' => __( 'The email address you entered is not valid.', 'racketmanager' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        if ( $this->accounts->account_exists( $email ) ) {
            throw new Validation_Failed_Exception( array( 'email_exists' => __( 'An account exists with this email address.', 'racketmanager' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    /**
     * Returns password hint message.
     *
     * @return string Password hint text.
     */
    public function get_password_hint(): string {
        return 'Please use a strong password. Passwords that consist of special characters (&#%!@), upper case/lower case characters and numbers are considered strong.';
    }

    /**
     * Returns new user notification email details for administrator.
     *
     * @param array  $wp_new_user_notification_email Array of email details.
     * @param string $user_login                     New user's login.
     * @param string $blogname                       Site name.
     *
     * @return array New user notification email details.
     */
    public function format_new_user_notification_email_admin( array $wp_new_user_notification_email, string $user_login, string $blogname ): array {
        $user_count = $this->accounts->total_user_count();

        $wp_new_user_notification_email['subject'] = sprintf( '[%s] New user %s registered.', $blogname, $user_login );
        $wp_new_user_notification_email['message'] = sprintf( '%s has registered to %s.', $user_login, $blogname ) . "\n\n\r" . sprintf( 'You now have %d users', $user_count );

        return $wp_new_user_notification_email;
    }

    /**
     * Returns new user notification email details for subscriber.
     *
     * @param array  $wp_new_user_notification_email Array of email details.
     * @param int    $user_id                        User id.
     * @param string $user_login                     User login.
     * @param string $display_name                   User display name.
     *
     * @return array
     * @throws Invalid_Argument_Exception When the user does not exist.
     * @throws Not_Permitted_Exception When password reset is not allowed for the user.
     * @throws Database_Operation_Exception When the reset key cannot be stored.
     */
    public function format_new_user_notification_email( array $wp_new_user_notification_email, int $user_id, string $user_login, string $display_name ): array {
        $key                                       = $this->accounts->create_password_reset_key( $user_id );
        $vars['site_name']                         = $this->site_info->get_site_name();
        $vars['site_url']                          = $this->site_info->get_site_url();
        $vars['user_login']                        = $user_login;
        $vars['display_name']                      = $display_name;
        $vars['action_url']                        = $this->site_info->get_site_url() . '/member-password-reset/?key=' . $key . '&login=' . rawurlencode( $user_login );
        $vars['email_link']                        = $this->site_info->get_admin_email();
        $wp_new_user_notification_email['message'] = $this->render_template( 'email-welcome', $vars, 'email' );
        $wp_new_user_notification_email['headers'] = 'Content-Type: text/html; charset=UTF-8';

        return $wp_new_user_notification_email;
    }

    /**
     * Returns email content type.
     *
     * @return string
     */
    public function get_email_content_type(): string {
        return 'text/html';
    }

    /**
     * Formats retrieve password email details.
     *
     * @param string $key        Security key.
     * @param string $user_login User login.
     * @param string $display_name User display name.
     *
     * @return string Formatted email HTML message.
     */
    public function format_retrieve_password_email( string $key, string $user_login, string $display_name ): string {
        $vars['site_name']    = $this->site_info->get_site_name();
        $vars['site_url']     = $this->site_info->get_site_url();
        $vars['user_login']   = $user_login;
        $vars['display_name'] = $display_name;
        $vars['action_url']   = $this->site_info->get_site_url() . '/member-password-reset/?key=' . $key . '&login=' . rawurlencode( $user_login );
        return $this->render_template( 'email-password-reset', $vars, 'email' );
    }

    /**
     * Formats password change notification email.
     *
     * @param array $password_change_mail Email data array.
     * @param array $user_data            Old user data array.
     *
     * @return array
     */
    public function format_password_change_email( array $password_change_mail, array $user_data ): array {
        $vars['site_name']               = $this->site_info->get_site_name();
        $vars['site_url']                = $this->site_info->get_site_url();
        $vars['user_login']              = $user_data['user_login'];
        $vars['display_name']            = $user_data['display_name'];
        $vars['email_link']              = $this->site_info->get_admin_email();
        $password_change_mail['message'] = $this->render_template( 'email-password-change', $vars, 'email' );
        return $password_change_mail;
    }

    /**
     * Formats privacy personal data email.
     *
     * @return string Formatted email message.
     */
    public function format_privacy_personal_data_email(): string {
        $vars['site_name'] = $this->site_info->get_site_name();
        $vars['site_url']  = $this->site_info->get_site_url();
        return $this->render_template( 'email-privacy-personal-data', $vars, 'email' );
    }

    /**
     * Formats user action request email.
     *
     * @return string Formatted email message.
     */
    public function format_user_request_action_email(): string {
        $vars['site_name'] = $this->site_info->get_site_name();
        $vars['site_url']  = $this->site_info->get_site_url();
        return $this->render_template( 'email-user-request-action', $vars, 'email' );
    }

    /**
     * Evaluates the redirect destination URL after login.
     *
     * @param string   $redirect_to Requested redirect URL.
     * @param int|null $user_id     Logged in user id, or null when login failed.
     *
     * @return string Target redirect URL.
     */
    public function evaluate_redirect_after_login( string $redirect_to, ?int $user_id ): string {
        if ( str_contains( $redirect_to, 'password-reset' ) ) {
            $redirect_to = '';
        }
        $home_url = $this->redirects->home_url();
        if ( null === $user_id ) {
            return $home_url;
        }

        if ( '' !== $redirect_to ) {
            $redirect_url = $redirect_to;
        } elseif ( $this->capabilities->user_can( $user_id, 'manage_options' ) ) {
            $redirect_url = $this->redirects->admin_url();
        } else {
            $redirect_url = $home_url;
        }

        return $this->redirects->validate_redirect( $redirect_url, $home_url );
    }

    /**
     * Evaluates redirect URL for a logged-in user.
     *
     * @param string|null $redirect_to Desired redirect target.
     * @param int|null    $user_id     User id (or null to use the current user).
     *
     * @return string
     */
    public function get_logged_in_redirect_url( ?string $redirect_to = null, ?int $user_id = null ): string {
        $can_manage = null === $user_id ? $this->current_user->can( 'manage_options' ) : $this->capabilities->user_can( $user_id, 'manage_options' );
        if ( $can_manage ) {
            if ( ! empty( $redirect_to ) ) {
                return $redirect_to;
            }
            return $this->redirects->admin_url();
        }
        return $this->redirects->home_url();
    }

    /**
     * Render template using the injected template renderer.
     *
     * @param string               $template      Template name.
     * @param array<string, mixed> $vars       Template variables.
     * @param false|string         $template_type Template type.
     *
     * @return string
     */
    private function render_template( string $template, array $vars, false|string $template_type = false ): string {

        return $this->template_renderer->render( $template, $vars, $template_type );
    }
}
