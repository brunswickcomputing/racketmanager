<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request;

/**
 * Interface for reading HTTP request data.
 */
interface Http_Request_Interface {

    /**
     * Retrieves query parameters ($_GET).
     *
     * @return array<string, mixed>
     */
    public function query(): array;

    /**
     * Retrieves POST body parameters ($_POST).
     *
     * @return array<string, mixed>
     */
    public function post(): array;

    /**
     * Retrieves merged input parameters with POST taking precedence over GET.
     *
     * @return array<string, mixed>
     */
    public function input(): array;

    /**
     * Retrieves request parameters ($_REQUEST).
     *
     * @return array<string, mixed>
     */
    public function request(): array;

    /**
     * Retrieves uploaded files data ($_FILES).
     *
     * @return array<string, mixed>
     */
    public function files(): array;

    /**
     * Retrieves server parameters ($_SERVER).
     *
     * @return array<string, mixed>
     */
    public function server(): array;

    /**
     * Retrieves a single query parameter value, or null when absent.
     *
     * @param string $key Query parameter key.
     *
     * @return mixed
     */
    public function query_value( string $key ): mixed;

    /**
     * Retrieves a single server parameter value as a string, or null when absent.
     *
     * @param string $key Server parameter key.
     *
     * @return string|null
     */
    public function server_value( string $key ): ?string;

    /**
     * Retrieves the HTTP request method in uppercase, or empty string when absent.
     *
     * @return string
     */
    public function method(): string;

    /**
     * Determines whether the current request is a POST request.
     *
     * @return bool
     */
    public function is_post(): bool;
}
