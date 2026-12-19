<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Helpers;

use Racketmanager\Admin\Flash\Admin_Flash_Message_Store;

/**
 * In-memory flash message store for tests.
 */
final class In_Memory_Admin_Flash_Message_Store extends Admin_Flash_Message_Store {
    private ?array $data = null;

    public function set( string $message, bool|string $type = false, array $flash_data = array() ): void {
        $this->data = array(
            'message'      => $message,
            'message_type' => $type,
        );
        if ( ! empty( $flash_data ) ) {
            $this->data['flash_data'] = $flash_data;
        }
    }

    public function pop(): array {
        $copy       = $this->data ?? array();
        $this->data = null;
        return $copy;
    }
}
