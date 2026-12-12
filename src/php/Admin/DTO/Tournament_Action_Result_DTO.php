<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\DTO;

use Racketmanager\Application\Admin\DTO\Admin_Message_Type;

/**
 * Represents the outcome of an admin tournament action.
 */
readonly class Tournament_Action_Result_DTO {
    public const string INTENT_NONE = 'none';
    public const string INTENT_ADD  = 'add';
    public const string INTENT_EDIT = 'edit';

    /**
     * Initialises the admin message context.
     *
     * @param string                  $intent The current action intent.
     * @param int|null                $tournament_id The related tournament identifier, if any.
     * @param string|null             $message The message text to display, if any.
     * @param Admin_Message_Type|null $message_type The message type, if any.
     * @param mixed                   $raw_error The original error payload, if any.
     *
     * @return void
     */
    public function __construct(
        public string $intent = self::INTENT_NONE,
        public ?int $tournament_id = null,
        public ?string $message = null,
        public ?Admin_Message_Type $message_type = null,
        public mixed $raw_error = null,
    ) {
    }
}
