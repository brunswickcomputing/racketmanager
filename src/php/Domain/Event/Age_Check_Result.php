<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Event;

/**
 * Immutable outcome of an age eligibility check, holding domain facts only (no presentation text).
 *
 * @package RacketManager
 * @subpackage Domain\Event
 */
final readonly class Age_Check_Result {

    /**
     * @param bool        $valid           Whether the player meets the age requirement.
     * @param string|null $reason          Failure reason (Age_Validator::REASON_*), or null when valid.
     * @param int|null    $player_age      Player age used for the check.
     * @param int         $effective_limit Age limit applied after any offset.
     */
    public function __construct(
        public bool $valid,
        public ?string $reason,
        public ?int $player_age,
        public int $effective_limit,
    ) {
    }
}
