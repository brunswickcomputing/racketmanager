<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Entrant;

/**
 * Value object representing a player as a competition entrant.
 */
final class Player_Entrant implements Entrant
{
    public function __construct(
        private int|string $id
    ) {
    }

    public function id(): int|string
    {
        return $this->id;
    }

    public function type(): string
    {
        return 'player';
    }
}
