<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Enums;

use Racketmanager\Domain\DTO\Club\Club_Role_Object_DTO;

/**
 * Backed Enum representing club role IDs stored in database.
 */
enum Club_Role: int {
    case MATCH_SECRETARY = 1;
    case COACH           = 2;
    case TREASURER       = 3;

    /**
     * Check whether this role is the match secretary.
     *
     * @return bool True if the role is match secretary.
     */
    public function is_match_secretary(): bool {
        return self::MATCH_SECRETARY === $this;
    }

    /**
     * Check whether this role is the coach.
     *
     * @return bool True if the role is coach.
     */
    public function is_coach(): bool {
        return self::COACH === $this;
    }

    /**
     * Check whether this role is the treasurer.
     *
     * @return bool True if the role is treasurer.
     */
    public function is_treasurer(): bool {
        return self::TREASURER === $this;
    }

    /**
     * Get the maximum number of club assignments allowed for this role.
     *
     * @return int|null Assignment limit, or null when unlimited.
     */
    public function limit(): ?int {
        return match ( $this ) {
            self::MATCH_SECRETARY => 1,
            self::COACH           => null,
            self::TREASURER       => 1,
        };
    }

    /**
     * Get domain role object with description and limit.
     *
     * @return Club_Role_Object_DTO Role description and assignment limit.
     */
    public function role_object(): Club_Role_Object_DTO {
        return new Club_Role_Object_DTO(
            desc: match ( $this ) {
                self::MATCH_SECRETARY => 'Match secretary',
                self::COACH           => 'Coach',
                self::TREASURER       => 'Treasurer',
            },
            limit: $this->limit()
        );
    }

    /**
     * Get club role reference ID from description.
     *
     * @param string $desc Role description.
     * @return int Role ID, or the legacy last-role ID when the description is unknown.
     */
    public static function ref_from_description( string $desc ): int {
        return match ( $desc ) {
            'Match secretary' => self::MATCH_SECRETARY->value,
            'Coach'           => self::COACH->value,
            'Treasurer'       => self::TREASURER->value,
            default           => self::TREASURER->value,
        };
    }

    /**
     * Create safely from integer, string, or self.
     *
     * @param int|string|self $value Role ID, string ID, or existing role.
     * @return self Matching role.
     */
    public static function from_value( int|string|self $value ): self {
        if ( $value instanceof self ) {
            return $value;
        }
        return self::from( (int) $value );
    }

    /**
     * Create from integer, string, or self, returning null when not resolvable.
     *
     * @param int|string|self|null $value Role ID, string ID, existing role, or null.
     * @return self|null Matching role, or null when absent or unknown.
     */
    public static function try_from_value( int|string|self|null $value ): ?self {
        if ( null === $value ) {
            return null;
        }
        if ( $value instanceof self ) {
            return $value;
        }
        return self::tryFrom( (int) $value );
    }
}
