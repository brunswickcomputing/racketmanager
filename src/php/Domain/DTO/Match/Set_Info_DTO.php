<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Match;

/**
 * Data Transfer Object representing scoring and tiebreak rules for a set type.
 */
readonly class Set_Info_DTO {

    /**
     * Initialises a set scoring configuration.
     *
     * @param string   $set_type Set type identifier.
     * @param int      $max_win Maximum number of wins allowed.
     * @param int      $min_win Minimum number of wins required.
     * @param int      $max_loss Maximum number of losses allowed.
     * @param int      $min_loss Minimum number of losses required.
     * @param int|null $tiebreak_set Set number in which a tiebreak applies, or null when none is specified.
     * @param bool     $tiebreak_allowed Whether tiebreaks are allowed.
     * @param bool     $tiebreak_required Whether a tiebreak is required.
     *
     * @return void
     */
    public function __construct(
        public string $set_type,
        public int $max_win,
        public int $min_win,
        public int $max_loss,
        public int $min_loss,
        public ?int $tiebreak_set,
        public bool $tiebreak_allowed,
        public bool $tiebreak_required = false
    ) {
    }

    /**
     * Creates a copy of this configuration with a different set type.
     *
     * This method preserves all other scoring options and does not mutate the current instance.
     *
     * @param string $set_type Set type identifier to apply to the new configuration.
     *
     * @return self New configuration instance with the updated set type.
     */
    public function with_set_type( string $set_type ): self {
        return new self(
            set_type: $set_type,
            max_win: $this->max_win,
            min_win: $this->min_win,
            max_loss: $this->max_loss,
            min_loss: $this->min_loss,
            tiebreak_set: $this->tiebreak_set,
            tiebreak_allowed: $this->tiebreak_allowed,
            tiebreak_required: $this->tiebreak_required
        );
    }
}
