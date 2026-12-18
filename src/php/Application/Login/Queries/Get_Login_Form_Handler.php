<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Login\Queries;

use Racketmanager\Application\Login\DTOs\Login_Form_Result;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Redirect_Gateway_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Auth\Auth_Error_Lookup;
use function str_starts_with;
use function __;

/**
 * Handles requests for rendering the login and registration form.
 *
 * Builds the template variables required by the login form, resolves login and
 * registration states, converts error codes into display messages, and returns
 * the appropriate login form result. Also handles redirects for authenticated
 * users and validates redirect targets through the redirect gateway.
 */
readonly class Get_Login_Form_Handler {
    /**
     * Constructor.
     *
     * @param Option_Gateway_Interface   $option_gateway option gateway.
     * @param Settings_Service_Interface $settings_service settings service.
     * @param Redirect_Gateway_Interface $redirects redirect gateway.
     * @param Site_Info_Interface        $site_info site info.
     */
    public function __construct(
        private Option_Gateway_Interface $option_gateway,
        private Settings_Service_Interface $settings_service,
        private Redirect_Gateway_Interface $redirects,
        private Site_Info_Interface $site_info
    ) {}

    /**
     * Handle get login form query.
     *
     * @param Get_Login_Form_Query $query query.
     *
     * @return Login_Form_Result
     */
    public function handle( Get_Login_Form_Query $query ): Login_Form_Result {
        if ( $query->is_logged_in ) {
            return $this->logged_in_redirect_view( $query );
        }

        $vars = $this->base_vars( $query );

        if ( 'register' === $query->action ) {
            return $this->registration_view( $query, $vars );
        }

        return $this->login_view( $query, $vars );
    }

    /**
     * Resolve logged in redirect view.
     *
     * @param Get_Login_Form_Query $query query.
     *
     * @return Login_Form_Result
     */
    private function logged_in_redirect_view( Get_Login_Form_Query $query ): Login_Form_Result {
        return Login_Form_Result::html(
            '<script>location.href = "' . $this->redirects->escape_url( $this->resolve_logged_in_redirect( $query ) ) . '"</script>'
        );
    }

    /**
     * Resolve logged in redirect.
     *
     * @param Get_Login_Form_Query $query query.
     *
     * @return string
     */
    private function resolve_logged_in_redirect( Get_Login_Form_Query $query ): string {
        $redirect_to = null;
        if ( 'GET' === $query->request_method && $query->redirect_to ) {
            $redirect_to = $this->redirects->sanitize_url( $query->redirect_to );
        }
        return $redirect_to ?: $this->home_url_or_root();
    }

    /**
     * Resolve home url or root.
     *
     * @return string
     */
    private function home_url_or_root(): string {
        return $this->redirects->home_url();
    }

    /**
     * Resolve base vars.
     *
     * @param Get_Login_Form_Query $query query.
     *
     * @return array<string, mixed>
     */
    private function base_vars( Get_Login_Form_Query $query ): array {
        $keys = $this->settings_service->get_category( 'keys' );
        return [
            'show_title'         => $query->show_title,
            'tab'                => 'register' === $query->action ? 'registration' : 'login',
            'site_name'          => $this->site_info->get_site_name(),
            'site_url'           => (string) $this->option_gateway->get_option( 'siteurl', '' ),
            'recaptcha_site_key' => $keys['recaptchaSiteKey'] ?? '',
            'users_can_register' => (bool) $this->option_gateway->get_option( 'users_can_register', false ),
        ];
    }

    /**
     * Parse error codes.
     *
     * @param ?string $csv csv.
     *
     * @return array{0: list<string>, 1: list<string>} [ $errors, $error_codes ]
     */
    private function parse_error_codes( ?string $csv ): array {
        if ( empty( $csv ) ) {
            return [ [], [] ];
        }
        $error_codes = explode( ',', $csv );
        $errors      = array_map(
            static fn ( string $code ): string => Auth_Error_Lookup::message( trim( $code ) ),
            $error_codes
        );
        return [ $errors, $error_codes ];
    }

    /**
     * Resolve registration view.
     *
     * @param Get_Login_Form_Query $query query.
     * @param array                $vars vars.
     *
     * @return Login_Form_Result
     */
    private function registration_view( Get_Login_Form_Query $query, array $vars ): Login_Form_Result {
        [ $vars['errors'], $vars['error_codes'] ] = $this->parse_error_codes( $query->register_errors );

        if ( ! $vars['users_can_register'] ) {
            return Login_Form_Result::html(
                __( 'Registering new users is currently not allowed', 'racketmanager' )
            );
        }
        return Login_Form_Result::template( 'form-login', $vars );
    }

    /**
     * Resolve login view.
     *
     * @param Get_Login_Form_Query $query query.
     * @param array                $vars vars.
     *
     * @return Login_Form_Result
     */
    private function login_view( Get_Login_Form_Query $query, array $vars ): Login_Form_Result {
        [ $vars['errors'], $vars['error_codes'] ] = $this->parse_error_codes( $query->login_errors );

        $vars['registered']         = $query->registered;
        $vars['redirect']           = $this->resolve_login_redirect( $query, $vars['site_url'] );
        $vars['lost_password_sent'] = 'confirm' === $query->checkemail;
        $vars['password_updated']   = $query->password_updated;
        $vars['logged_out']         = $query->logged_out;

        return Login_Form_Result::template( 'form-login', $vars );
    }

    /**
     * Resolve login redirect.
     *
     * @param Get_Login_Form_Query $query query.
     * @param string               $site_url site url.
     *
     * @return string
     */
    private function resolve_login_redirect( Get_Login_Form_Query $query, string $site_url ): string {
        if ( ! empty( $query->redirect_to ) ) {
            return $this->redirects->validate_redirect(
                $this->redirects->sanitize_url( $query->redirect_to ),
                ''
            );
        }

        $referer = (string) $query->referer;
        if ( '' === $referer
             || str_contains( $referer, 'member-login' )
             || '' === $site_url
             || ! str_starts_with( $referer, $site_url ) ) {
            return '';
        }

        return $this->redirects->validate_redirect( $referer, '' );
    }
}
