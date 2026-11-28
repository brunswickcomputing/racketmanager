<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Value_Objects;

/**
 * Strongly-typed immutable identity Value Object representing a Player ID.
 */
final readonly class Player_Id extends Positive_Integer_Id {

    /**
     * Descriptive name of the identifier.
     *
     * @return string
     */
    protected static function identifier_name(): string {
        return 'Player ID';
    }
}
