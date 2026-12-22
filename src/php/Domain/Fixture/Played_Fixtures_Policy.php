<?php
/**
 * Played_Fixtures_Policy class
 *
 * @package Racketmanager\Domain\Fixture
 */

declare(strict_types=1);

namespace Racketmanager\Domain\Fixture;

/**
 * Rule: a team's entry (e.g. doubles partner) is locked once any of its fixtures has been played.
 */
final class Played_Fixtures_Policy {

    /**
     * Whether any of the fixtures shows match play has started.
     *
     * @param iterable $fixtures Fixtures for the team.
     *
     * @phpstan-param iterable<Fixture> $fixtures
     *
     * @return bool True when at least one fixture has been played.
     */
    public static function any_played( iterable $fixtures ): bool {
        foreach ( $fixtures as $fixture ) {
            if ( self::is_played( $fixture ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a single fixture has been played.
     *
     * @param Fixture $fixture Fixture.
     *
     * @return bool
     */
    public static function is_played( Fixture $fixture ): bool {
        return $fixture->has_been_played();
    }
}
