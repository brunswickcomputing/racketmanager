<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Event;

/**
 * Domain lookup for event competition grades.
 *
 * @package RacketManager
 * @subpackage Domain\Event
 */
class Event_Grade_Lookup {

    /**
     * Map of event grade keys to canonical descriptions.
     *
     * @var array<string, string>
     */
    private const array GRADES = [
        '1' => 'National',
        '2' => 'National',
        '3' => 'Regional',
        '4' => 'County',
        '5' => 'Local',
        '6' => 'Match plays',
        '7' => 'Internal',
        'U' => 'Ungraded',
    ];

    /**
     * Get all supported event grades.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return self::GRADES;
    }

    /**
     * Get the canonical label for an event grade.
     *
     * @param string $grade Grade key (e.g. '1', '2', 'U').
     * @return string Canonical label or 'Unknown'.
     */
    public static function label( string $grade ): string {
        return self::GRADES[ $grade ] ?? 'Unknown';
    }

    /**
     * Check if a grade key is valid.
     *
     * @param string $grade Grade key.
     * @return bool
     */
    public static function is_valid( string $grade ): bool {
        return isset( self::GRADES[ $grade ] );
    }
}
