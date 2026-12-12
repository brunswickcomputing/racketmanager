<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\DTO\Championship;

use Racketmanager\Application\Admin\DTO\Admin_Message_Type;

/**
 * Carries the optional admin response data produced by a draw action.
 */
readonly class Draw_Action_Response_DTO {
    /**
     * Creates an admin message state container.
     *
     * @param string|null             $message The message text to display, or null when no message is set.
     * @param Admin_Message_Type|null $message_type The message type to display, or null when no type is set.
     * @param string|null             $tab_override The tab identifier to override, or null when no override is set.
     *
     * @return void
     */
    public function __construct(
        public ?string $message = null,
        public ?Admin_Message_Type $message_type = null,
        public ?string $tab_override = null,
    ) {
    }

    /**
     * Determines whether the instance has any handled state configured.
     *
     * @return bool True when a message, message type, or tab override is set; otherwise false.
     */
    public function is_handled(): bool {
        return null !== $this->message || null !== $this->message_type || null !== $this->tab_override;
    }
}
