<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Club\Commands;

use stdClass;

/**
 * Command DTO for club profile updates from AJAX POST.
 */
readonly class Update_Club_Command {
    public function __construct(
        public ?int $club_id,
        public ?string $contact_no,
        public ?string $facilities,
        public ?int $founded,
        public ?string $website,
        public ?string $address,
        public ?int $match_secretary_id,
        public ?string $match_secretary_contact_no,
        public ?string $match_secretary_email
    ) {
    }

    public function match_secretary(): stdClass {
        $match_secretary            = new stdClass();
        $match_secretary->id        = $this->match_secretary_id;
        $match_secretary->contactno = $this->match_secretary_contact_no;
        $match_secretary->email     = $this->match_secretary_email;

        return $match_secretary;
    }
}
