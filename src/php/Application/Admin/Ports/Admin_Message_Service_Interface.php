<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Ports;

/**
 * Port interface for the current-request Admin message.
 */
interface Admin_Message_Service_Interface {
    /**
     * Check if a message is set for the current request.
     *
     * @return bool
     */
    public function has_message(): bool;

    /**
     * Set a message for the current request.
     *
     * @param string           $message Message text.
     * @param bool|string|null $error   Legacy type flag.
     */
    public function set_message( string $message, bool|string|null $error = false ): void;

    /**
     * Render the current message.
     *
     * @return void
     */
    public function show_message(): void;
}
