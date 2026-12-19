<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Shortcodes;

use Racketmanager\Infrastructure\Wordpress\Messages\Email_Opt_In_Lookup;
use Racketmanager\Presentation\Presenters\Auth_Error_Presenter;
use Racketmanager\Application\Login\Queries\Get_Login_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Member_Account_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Password_Lost_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Password_Reset_Form_Handler;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Shortcode_View_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Login\Login_Request_Parser;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use function is_array;

/**
 * Adapts login-related shortcode rendering to the corresponding form handlers and view presenter.
 *
 * Normalises shortcode attributes, gathers request and query context, delegates form preparation
 * to dedicated handlers, and renders either raw HTML or template-backed view models.
 *
 * Supports login, password lost, password reset, and member account form output. Uses injected
 * security and query-variable services when available, with WordPress functions and request
 * superglobals as fallbacks where applicable.
 */
readonly class Login_Shortcode_Adapter implements Shortcode_Adapter_Interface {
    /**
     * Initialises the shortcode controller with the required form handlers, presenter, and optional services.
     *
     * @param Shortcode_View_Presenter_Interface $view_presenter Presenter used to prepare shortcode view data.
     * @param Get_Login_Form_Handler             $login_form_handler Handler responsible for generating the login form.
     * @param Get_Password_Lost_Form_Handler     $password_lost_form_handler Handler responsible for generating the password lost form.
     * @param Get_Password_Reset_Form_Handler    $password_reset_form_handler Handler responsible for generating the password reset form.
     * @param Get_Member_Account_Form_Handler    $member_account_form_handler Handler responsible for generating the member account form.
     * @param Http_Request_Interface             $request Unified HTTP request source.
     * @param Security_Service_Interface|null    $security_service Optional security service used for validation and access checks.
     * @param Query_Vars_Interface|null          $query_vars Optional query variables provider used to read request context.
     *
     * @return void
     */
    public function __construct(
        private Shortcode_View_Presenter_Interface $view_presenter,
        private Get_Login_Form_Handler $login_form_handler,
        private Get_Password_Lost_Form_Handler $password_lost_form_handler,
        private Get_Password_Reset_Form_Handler $password_reset_form_handler,
        private Get_Member_Account_Form_Handler $member_account_form_handler,
        private Http_Request_Interface $request,
        private ?Security_Service_Interface $security_service = null,
        private ?Query_Vars_Interface $query_vars = null
    ) {}

    /**
     * Renders the login form using the provided attributes and optional action override.
     *
     * Builds a login form query from shortcode attributes, request context, server data,
     * and current authentication state, then returns either raw rendered HTML or a
     * rendered template-based view.
     *
     * @param array|string $vars Attributes or serialized attribute data used to configure the login form.
     * @param string|null  $action_override Optional form action URL to use instead of the resolved default.
     *
     * @return string Rendered login form markup.
     */
    public function render_login_form( array|string $vars = [], ?string $action_override = null ): string {
        if ( function_exists( 'is_user_logged_in' ) ) {
            $is_logged_in = $this->security_service ? $this->security_service->is_user_logged_in() : ( is_user_logged_in() );
        } else {
            $is_logged_in = $this->security_service ? $this->security_service->is_user_logged_in() : ( false );
        }
        $action_override = ( null !== $action_override && '' !== trim( $action_override ) ) ? $action_override : null;

        $query = Login_Request_Parser::login_form(
            $this->normalize_atts( $vars ),
            $this->extract_query_vars(),
            $this->extract_get_params(),
            $this->extract_request_params(),
            $this->extract_server_params(),
            $action_override,
            $is_logged_in
        );

        $result = $this->login_form_handler->handle( $query );
        if ( null !== $result->notice ) {
            return $this->view_presenter->render( Shortcode_View_Model::for_html( Auth_Error_Presenter::message_for( $result->notice ) ) );
        }
        if ( null !== $result->raw_html ) {
            return $this->view_presenter->render( Shortcode_View_Model::for_html( $result->raw_html ) );
        }

        return $this->view_presenter->render( Shortcode_View_Model::for_template( $result->template ?? 'form-login', $this->with_error_messages( $result->vars ), $result->template_type ?? 'form' ) );
    }

    /**
     * Renders the login form using the provided variables.
     *
     * @param array|string $vars Variables or data used to customize the rendered login form.
     *
     * @return string The rendered login form markup.
     */
    public function login_form( array|string $vars = [] ): string {
        return $this->render_login_form( $vars );
    }

    /**
     * Renders the password lost form using the provided variables.
     *
     * @param array|string $vars Variables or data used to customize the rendered password lost form.
     *
     * @return string The rendered password lost form markup.
     */
    public function render_password_lost_form( array|string $vars = [] ): string {
        $is_logged_in = $this->security_service ? $this->security_service->is_user_logged_in() : ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() );

        $query = Login_Request_Parser::password_lost_form(
            $this->normalize_atts( $vars ),
            $this->extract_query_vars(),
            $this->extract_get_params(),
            $this->extract_request_params(),
            $is_logged_in
        );

        $result = $this->password_lost_form_handler->handle( $query );
        if ( null !== $result->notice ) {
            return $this->view_presenter->render( Shortcode_View_Model::for_html( Auth_Error_Presenter::message_for( $result->notice ) ) );
        }
        if ( null !== $result->raw_html ) {
            return $this->view_presenter->render( Shortcode_View_Model::for_html( $result->raw_html ) );
        }

        return $this->view_presenter->render( Shortcode_View_Model::for_template( $result->template ?? 'form-password-lost', $this->with_error_messages( $result->vars ), $result->template_type ?? 'form' ) );
    }

    /**
     * Renders the password reset form using the provided variables and request context.
     *
     * @param array|string $vars Variables or data used to customize the rendered password reset form.
     *
     * @return string The rendered password reset form markup.
     */
    public function render_password_reset_form( array|string $vars = [] ): string {
        $query = Login_Request_Parser::password_reset_form(
            $this->normalize_atts( $vars ),
            $this->extract_query_vars(),
            $this->extract_get_params(),
            $this->extract_request_params()
        );

        $result = $this->password_reset_form_handler->handle( $query );
        if ( null !== $result->notice ) {
            return $this->view_presenter->render( Shortcode_View_Model::for_html( Auth_Error_Presenter::message_for( $result->notice ) ) );
        }
        if ( null !== $result->raw_html ) {
            return $this->view_presenter->render( Shortcode_View_Model::for_html( $result->raw_html ) );
        }

        return $this->view_presenter->render( Shortcode_View_Model::for_template( $result->template ?? 'form-password-reset', $this->with_error_messages( $result->vars ), $result->template_type ?? 'form' ) );
    }

    /**
     * Generates the member account form based on the provided variables and current user state.
     *
     * @param array|string $vars Variables or attributes used to customize the member account form.
     *
     * @return string The rendered member account form markup.
     */
    public function generate_member_account_form( array|string $vars = [] ): string {
        $is_logged_in = $this->security_service ? $this->security_service->is_user_logged_in() : ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() );
        $user_id      = $is_logged_in ? ( $this->security_service ? $this->security_service->get_current_user_id() : ( function_exists( 'get_current_user_id' ) ? get_current_user_id() : null ) ) : null;

        $query = Login_Request_Parser::member_account_form(
            $this->normalize_atts( $vars ),
            $is_logged_in,
            $user_id
        );

        $result = $this->member_account_form_handler->handle( $query );
        if ( null !== $result->notice ) {
            return $this->view_presenter->render( Shortcode_View_Model::for_html( Auth_Error_Presenter::message_for( $result->notice ) ) );
        }
        if ( null !== $result->raw_html ) {
            return $this->view_presenter->render( Shortcode_View_Model::for_html( $result->raw_html ) );
        }

        return $this->view_presenter->render( Shortcode_View_Model::for_template( $result->template ?? 'form-member-account', $this->with_opt_in_choices( $this->with_error_messages( $result->vars ) ), $result->template_type ?? 'form' ) );
    }

    /**
     * Adds localised opt-in choices to the member account form vars.
     *
     * @param array<string, mixed> $vars Template vars.
     *
     * @return array<string, mixed>
     */
    private function with_opt_in_choices( array $vars ): array {
        $vars['opt_in_choices'] = Email_Opt_In_Lookup::all();
        return $vars;
    }

    /**
     * Resolves error codes in template vars to localised messages.
     *
     * @param array<string, mixed> $vars Template vars.
     *
     * @return array<string, mixed>
     */
    private function with_error_messages( array $vars ): array {
        if ( ! empty( $vars['error_codes'] ) ) {
            $vars['errors'] = Auth_Error_Presenter::messages( $vars['error_codes'] );
        }
        return $vars;
    }

    /**
     * Loads translations for the component.
     *
     * @return void
     */
    public function load_translations(): void {
        // Translation loading hook.
    }

    /**
     * Retrieves all available query variables.
     *
     * @return array The query variables, or an empty array when none are available.
     */
    private function extract_query_vars(): array {
        return $this->query_vars?->all() ?? [];
    }

    /**
     * Retrieves the current GET request parameters.
     *
     * @return array The GET parameters from the current request, or an empty array if none are available.
     */
    private function extract_get_params(): array {
        return $this->request->query();
    }

    /**
     * Retrieves the current request parameters.
     *
     * @return array The request parameters from the global request data, or an empty array if unavailable.
     */
    private function extract_request_params(): array {
        return $this->request->request();
    }

    /**
     * Extracts the current server parameters.
     *
     * @return array Server parameters from the global server environment.
     */
    private function extract_server_params(): array {
        return $this->request->server();
    }

    /**
     * Normalises the provided attributes into an array.
     *
     * @param array|string $atts Attributes to normalize.
     *
     * @return array The normalized attributes array, or an empty array when the input is not an array.
     */
    private function normalize_atts( array|string $atts ): array {
        return is_array( $atts ) ? $atts : [];
    }
}
