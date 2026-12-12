<?php
declare( strict_types=1 );
/**
 * Tournament_Request_DTO API: Tournament_Request_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Application/Tournament/DTO
 */

namespace Racketmanager\Application\Tournament\DTO;

use Racketmanager\Domain\DTO\Tournament\Tournament_Update_DTO;
use stdClass;

/**
 * Class to implement the Tournament Request Data Transfer Object
 */
readonly class Tournament_Request_DTO {
    public stdClass $fees;

    /**
     * @param array<int>|null $entry_events Null when the allowlist was not submitted.
     * @param stdClass|null   $fees         Fee data (competition, event, id); defaults to all-null fees.
     */
    public function __construct(
        public ?int $id = null,
        public ?int $competition_id = null,
        public ?string $season = null,
        public ?string $name = null,
        public ?int $venue = null,
        public ?string $date_open = null,
        public ?string $date_closing = null,
        public ?string $date_withdrawal = null,
        public ?string $date_start = null,
        public ?string $date_end = null,
        public ?string $start_time = null,
        public ?string $competition_code = null,
        public ?string $grade = null,
        public ?int $num_entries = null,
        public ?array $entry_events = null,
        ?stdClass $fees = null
    ) {
        if ( null === $fees ) {
            $fees              = new stdClass();
            $fees->competition = null;
            $fees->event       = null;
            $fees->id          = null;
        }
        $this->fees = $fees;
    }

    /**
     * Pure domain view of the sanitised attributes for Tournament::update_from_request().
     *
     * @return Tournament_Update_DTO
     */
    public function to_update_dto(): Tournament_Update_DTO {
        return new Tournament_Update_DTO(
            name: $this->name,
            competition_id: $this->competition_id,
            season: $this->season,
            venue: $this->venue,
            date_open: $this->date_open,
            date_closing: $this->date_closing,
            date_withdrawal: $this->date_withdrawal,
            date_start: $this->date_start,
            date_end: $this->date_end,
            competition_code: $this->competition_code,
            grade: $this->grade,
            num_entries: $this->num_entries,
            entry_events: $this->entry_events
        );
    }

}
