<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Login\Queries;

/**
 * Immutable value object describing the normalised state needed to render or process a login form.
 *
 * Stores shortcode-derived display options, sanitised request values, request metadata,
 * login and registration status indicators, and the current authentication state.
 */
readonly class Get_Login_Form_Query {
    /**
     * Initialises the authentication form state.
     *
     * @param bool        $show_title Whether to show the title.
     * @param string      $action The current authentication action.
     * @param string|null $register_errors Registration error message or code.
     * @param bool        $registered Whether registration has completed successfully.
     * @param string|null $redirect_to URL to redirect to after authentication.
     * @param string|null $referer Referring URL.
     * @param string|null $login_errors Login error message or code.
     * @param string|null $checkemail Email verification or notification status.
     * @param bool        $password_updated Whether the password was updated.
     * @param bool        $logged_out Whether the user has logged out.
     * @param bool        $is_logged_in Whether the user is currently logged in.
     * @param string      $request_method HTTP request method.
     *
     * @return void
     */
    public function __construct(
        public bool $show_title = false,
        public string $action = '',
        public ?string $register_errors = null,
        public bool $registered = false,
        public ?string $redirect_to = null,
        public ?string $referer = null,
        public ?string $login_errors = null,
        public ?string $checkemail = null,
        public bool $password_updated = false,
        public bool $logged_out = false,
        public bool $is_logged_in = false,
        public string $request_method = 'GET'
    ) {}
}
