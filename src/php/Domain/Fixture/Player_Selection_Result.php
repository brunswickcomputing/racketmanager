<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture;

/**
 * Represents the outcome of validating a player selection.
 *
 * Encapsulates whether a selection is valid and, when invalid, the reason the
 * player could not be selected. Intended for returning a consistent result from
 * selection rules such as duplicate selection checks, missing selections, and
 * match-format eligibility requirements.
 */
final readonly class Player_Selection_Result {
    public const string REASON_NOT_SELECTED                    = 'Player not selected';
    public const string REASON_ALREADY_SELECTED                = 'Player already selected';
    public const string REASON_PLAYOFF_MUST_HAVE_PLAYED        = 'Player for playoff must have played';
    public const string REASON_REVERSE_RUBBER_MUST_HAVE_PLAYED = 'Player for reverse rubber must have played';

    /**
     * Creates a validation result with its status and optional failure reason.
     *
     * @param bool        $is_valid Whether the result is valid.
     * @param string|null $error_reason The reason validation failed, or null when no error is present.
     *
     * @return void
     */
    public function __construct(
        public bool $is_valid,
        public ?string $error_reason = null
    ) {
    }

    /**
     * Creates an instance representing a valid state.
     *
     * @return self Instance marked as valid.
     */
    public static function valid(): self {
        return new self( true );
    }

    /**
     * Creates an instance representing an invalid state with the specified reason.
     *
     * @param string $reason Reason describing why the state is invalid.
     *
     * @return self Instance marked as invalid.
     */
    public static function invalid( string $reason ): self {
        return new self( false, $reason );
    }

    /**
     * Determines whether this instance is in a valid state.
     *
     * @return bool True if the instance is valid, false otherwise.
     */
    public function is_valid(): bool {
        return $this->is_valid;
    }

    /**
     * Retrieves the reason associated with the error state.
     *
     * @return string|null Error reason when available, or null if none is set.
     */
    public function get_error_reason(): ?string {
        return $this->error_reason;
    }
}
