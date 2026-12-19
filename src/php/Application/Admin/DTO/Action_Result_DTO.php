<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\DTO;

/**
 * Carries the outcome data produced by an admin action.
 */
readonly class Action_Result_DTO {
    /**
     * Creates an admin message context with optional navigation, entity, query, and flash data.
     *
     * @param string|Admin_Message_Item|Admin_Message_List|null $message Message data to display.
     * @param Admin_Message_Type|null                           $message_type The type of admin message to display.
     * @param string|null                                       $tab_override The tab identifier to select instead of the default tab.
     * @param int|null                                          $entity_id The related entity identifier.
     * @param array<string, mixed>                              $query_params Query parameters to include with the admin context.
     * @param array<string, mixed>                              $flash_data Data to preserve in a PRG flash payload.
     * @param array<string, scalar|null>                        $error_context Scalar context for an error code message.
     *
     * @return void
     */
    public function __construct(
        public string|Admin_Message_Item|Admin_Message_List|null $message = null,
        public ?Admin_Message_Type $message_type = null,
        public ?string $tab_override = null,
        public ?int $entity_id = null,
        public array $query_params = array(),
        /** @var array<string, mixed> Data to preserve in a PRG flash payload. */
        public array $flash_data = array(),
        /** @var array<string, scalar|null> Scalar context for an error code message. */
        public array $error_context = array(),
    ) {
    }
}
