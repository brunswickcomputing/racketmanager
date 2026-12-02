<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Value_Objects;

use Stringable;

/**
 * A fixture participant may be a team, a bye or an unresolved knockout slot.
 */
final readonly class Team_Slot implements Stringable {
    /**
     * Initialises the instance with a raw value and optional team identifier.
     *
     * @param string       $raw Raw value.
     * @param Team_Id|null $team_id Optional team identifier.
     *
     * @return void
     */
    private function __construct( private string $raw, private ?Team_Id $team_id ) {}

    /**
     * Creates an instance from a string or integer value.
     *
     * @param string|int $value Value to convert into the instance.
     *
     * @return self Instance created from the provided value.
     */
    public static function from_value( string|int $value ): self {
        $raw = (string) $value;
        return new self( $raw, Team_Id::try_from( $raw ) );
    }

    /**
     * Returns the associated team identifier.
     *
     * @return Team_Id|null Team identifier, or null when no team is associated.
     */
    public function team_id(): ?Team_Id {
        return $this->team_id;
    }

    /**
     * Determines whether the current value represents a bye.
     *
     * @return bool True if the current value represents a bye, false otherwise.
     */
    public function is_bye(): bool {
        return '-1' === $this->raw;
    }

    /**
     * Determines whether this entry represents a placeholder team.
     *
     * @return bool True when no team is assigned and the entry is not a bye, false otherwise.
     */
    public function is_placeholder(): bool {
        return null === $this->team_id && ! $this->is_bye();
    }

    /**
     * Returns the raw value as a string.
     *
     * @return string Raw string value.
     */
    public function to_string(): string {
        return $this->raw;
    }

    /**
     * Returns the raw value as a string.
     *
     * @return string Raw string value.
     */
    public function __toString(): string {
        return $this->raw;
    }
}
