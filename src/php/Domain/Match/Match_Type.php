<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Match;

/**
 * Domain lookup for match types (Singles and Doubles).
 *
 * @package RacketManager
 * @subpackage Domain\Match
 */
class Match_Type {

    /**
     * Singles match type code.
     */
    public const string TYPE_SINGLES = 'S';

    /**
     * Doubles match type code.
     */
    public const string TYPE_DOUBLES = 'D';

    /**
     * Canonical match type map.
     *
     * @var array<string, string>
     */
    private const array TYPES = [
        self::TYPE_SINGLES => 'Singles',
        self::TYPE_DOUBLES => 'Doubles',
    ];

    /**
     * Get all match types.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return self::TYPES;
    }

    /**
     * Get the match type label for a given type key.
     *
     * @param string $match_type Match type key ('S' or 'D').
     * @return false|string Match type label or false if not found.
     */
    public static function label( string $match_type ): false|string {
        return self::TYPES[ $match_type ] ?? false;
    }

    /**
     * Get the match type key for a given type label.
     *
     * @param string $match_type Match type label ('Singles' or 'Doubles').
     * @return false|string Match type key ('S' or 'D') or false if not found.
     */
    public static function key( string $match_type ): false|string {
        return array_search( $match_type, self::TYPES, true );
    }
}
