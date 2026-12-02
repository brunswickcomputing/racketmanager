<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Event;

/**
 * Result of player event eligibility check.
 */
final readonly class Event_Eligibility_Result {
    public const string REASON_GENDER_INVALID          = 'gender_invalid';
    public const string REASON_MISSING_TOURNAMENT_YEAR = 'missing_tournament_year';
    public const string REASON_NO_AGE_SPECIFIED        = 'no_age_specified';
    public const string REASON_TOO_YOUNG               = 'too_young';
    public const string REASON_TOO_OLD                 = 'too_old';

    /**
     * @param bool   $eligible Whether the player is eligible.
     * @param string $reason   Ineligibility reason code when ineligible, empty string when eligible.
     */
    public function __construct(
        public bool $eligible,
        public string $reason = '',
    ) {
    }

    /**
     * Determines whether the player is eligible.
     *
     * @return bool True when eligible, false otherwise.
     */
    public function is_eligible(): bool {
        return $this->eligible;
    }

    /**
     * Returns the reason.
     *
     * @return string The reason.
     */
    public function get_reason(): string {
        return $this->reason;
    }

    /**
     * Convert to array representation for backward compatibility.
     *
     * @return array{eligible: bool, reason: string}
     */
    public function to_array(): array {
        return [
            'eligible' => $this->eligible,
            'reason'   => $this->reason,
        ];
    }
}
