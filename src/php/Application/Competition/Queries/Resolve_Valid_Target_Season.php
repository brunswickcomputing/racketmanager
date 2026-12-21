<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Domain\Tournament\Tournament;

/**
 * Resolve a valid target season for a competition or tournament.
 *
 * A competition keeps a requested season it has, otherwise uses its current target season.
 * A tournament has a single season, which is always the target.
 */
final class Resolve_Valid_Target_Season {

    /**
     * Constructor.
     *
     * @param Clock_Interface $clock Clock.
     */
    public function __construct( private readonly Clock_Interface $clock ) {
    }

    /**
     * Resolve the target season.
     *
     * @param Competition|Tournament $target    Competition or tournament.
     * @param string|null            $requested Requested season name.
     * @return string|null Valid season name, or null when the target has no seasons.
     */
    public function resolve( Competition|Tournament $target, ?string $requested ): ?string {
        if ( $target instanceof Tournament ) {
            if ( null !== $target->season && '' !== $target->season ) {
                return $target->season;
            }
            return null === $requested || '' === $requested ? null : $requested;
        }
        return $target->resolve_valid_season( $this->clock->now(), $requested );
    }
}
