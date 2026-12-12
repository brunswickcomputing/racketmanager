<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\DTO;

use Racketmanager\Application\Admin\DTO\Admin_Message_Type;

/**
 * Represents the immutable result of a tournament contact action.
 *
 * The intent should be one of the INTENT_* constants and may be paired with an
 * optional admin-facing message and message type.
 */
readonly class Tournament_Contact_Action_Result_DTO {
    public const string INTENT_NONE        = 'none';
    public const string INTENT_PREVIEW     = 'preview';
    public const string INTENT_SEND        = 'send';
    public const string INTENT_SEND_ACTIVE = 'send_active';

    /**
     * Creates an admin message state value.
     *
     * @param string                  $intent The message intent.
     * @param string|null             $message The message text, if available.
     * @param Admin_Message_Type|null $message_type The message type, if available.
     *
     * @return void
     */
    public function __construct(
        public string $intent = self::INTENT_NONE,
        public ?string $message = null,
        public ?Admin_Message_Type $message_type = null,
    ) {
    }
}
