<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request;

// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

/**
 * Reads live HTTP request superglobals.
 */
final readonly class Wp_Http_Request implements Http_Request_Interface {

    /**
     * Retrieves query parameters ($_GET).
     *
     * @return array<string, mixed>
     */
    public function query(): array {
        return $_GET ?? [];
    }

    /**
     * Retrieves POST body parameters ($_POST).
     *
     * @return array<string, mixed>
     */
    public function post(): array {
        return $_POST ?? [];
    }

    /**
     * Retrieves merged input parameters with POST taking precedence over GET.
     *
     * @return array<string, mixed>
     */
    public function input(): array {
        return array_merge( $this->query(), $this->post() );
    }

    /**
     * Retrieves request parameters ($_REQUEST).
     *
     * @return array<string, mixed>
     */
    public function request(): array {
        return $_REQUEST ?? [];
    }

    /**
     * Retrieves uploaded files data ($_FILES).
     *
     * @return array<string, mixed>
     */
    public function files(): array {
        return $_FILES ?? [];
    }

    /**
     * Retrieves server parameters ($_SERVER).
     *
     * @return array<string, mixed>
     */
    public function server(): array {
        return $_SERVER ?? [];
    }

    /**
     * Retrieves a single query parameter value, or null when absent.
     *
     * @param string $key Query parameter key.
     *
     * @return mixed
     */
    public function query_value( string $key ): mixed {
        return $_GET[ $key ] ?? null;
    }

    /**
     * Retrieves a single server parameter value as a string, or null when absent.
     *
     * @param string $key Server parameter key.
     *
     * @return string|null
     */
    public function server_value( string $key ): ?string {
        if ( ! isset( $_SERVER[ $key ] ) ) {
            return null;
        }

        return (string) $_SERVER[ $key ];
    }

    /**
     * Retrieves the HTTP request method in uppercase, or empty string when absent.
     *
     * @return string
     */
    public function method(): string {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';

        return is_string( $method ) ? strtoupper( $method ) : '';
    }

    /**
     * Determines whether the current request is a POST request.
     *
     * @return bool
     */
    public function is_post(): bool {
        return 'POST' === $this->method();
    }
}

// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
