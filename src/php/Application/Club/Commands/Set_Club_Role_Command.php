<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Club\Commands;

/**
 * Command DTO for assigning a club role and contact details.
 */
readonly class Set_Club_Role_Command {
    public function __construct(
        public ?int $club_id,
        public ?int $user_id,
        public ?int $club_role_id,
        public ?string $contact_no,
        public ?string $email
    ) {
    }
}
