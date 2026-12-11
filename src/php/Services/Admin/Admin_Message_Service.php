<?php
declare( strict_types=1 );
/**
 * Admin Message Service
 *
 * @package RacketManager
 * @subpackage Services/Admin
 */

namespace Racketmanager\Services\Admin;

use Racketmanager\Application\Admin\Ports\Flash_Message_Store_Interface;
use Racketmanager\Public_Api;

/**
 * Service to handle admin UI notifications (both flash and current request).
 */
final class Admin_Message_Service implements \Racketmanager\Application\Admin\Ports\Admin_Message_Service_Interface {

    /**
     * @var array{message:string, type:string}|null
     */
    private ?array $current_message = null;

    /**
     * @param Flash_Message_Store_Interface $flash_store Flash message store instance.
     */
    public function __construct(
        private readonly Flash_Message_Store_Interface $flash_store
    ) {
    }

    /**
     * Check if a message is currently set for the current request.
     *
     * @return bool
     */
    public function has_message(): bool {
        return null !== $this->current_message;
    }

    /**
     * Get the current request message if set.
     *
     * @return array{message:string, type:string}|null
     */
    public function get_message(): ?array {
        return $this->current_message;
    }

    /**
     * Set a message for the current request.
     *
     * @param string $message
     * @param bool|string|null $error Legacy bridge type: true|'warning'|'info'|'error'|'danger'|false
     */
    public function set_message( string $message, bool|string|null $error = false ): void {
        $this->current_message = [
            'message' => $message,
            'type'    => $this->resolve_type( $error ),
        ];
    }

    /**
     * Set a flash message for the next request.
     *
     * @param string $message
     * @param bool|string|null   $error
     * @param array<string,mixed> $data
     */
    public function set_flash_message( string $message, bool|string|null $error = false, array $data = array() ): void {
        if ( empty( $data ) ) {
            $this->flash_store->set( $message, $error );
            return;
        }
        $this->flash_store->set( $message, $error, $data );
    }

    /**
     * Get and clear the flash message.
     *
     * @return array{message?:string, message_type?:bool|string, flash_data?:array<string,mixed>}
     */
    public function pop_flash_message(): array {
        return $this->flash_store->pop();
    }

    /**
     * Display the current message (if set).
     */
    public function show_message(): void {
        if ( ! $this->current_message ) {
            return;
        }

        echo Public_Api::show_alert( $this->current_message['message'], $this->current_message['type'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        $this->current_message = null;
    }

    /**
     * Resolve legacy error type to alert class.
     *
     * @param bool|string|null $error
     * @return string
     */
    private function resolve_type( bool|string|null $error ): string {
        if ( true === $error || 'error' === $error || 'danger' === $error ) {
            return 'danger';
        }
        if ( 'warning' === $error ) {
            return 'warning';
        }
        if ( 'info' === $error ) {
            return 'info';
        }
        return 'success';
    }
}
