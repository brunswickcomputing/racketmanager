<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Event;

/**
 * Domain validator for player age eligibility against event age limits.
 *
 * @package RacketManager
 * @subpackage Domain\Event
 */
class Age_Validator {

    public const string REASON_MISSING_AGE        = 'missing_age';
    public const string REASON_LESS_THAN_LIMIT    = 'less_than_limit';
    public const string REASON_GREATER_THAN_LIMIT = 'greater_than_limit';

    /**
     * Check if a player's age is within the event age limit.
     *
     * @param int|null $player_age  Player age in years, or null if unknown.
     * @param int      $age_limit   Event age limit.
     * @param string   $gender      Player gender ('M', 'F', etc.).
     * @param int|null $age_offset  Age offset (for female players in senior events).
     * @return Age_Check_Result Domain facts about the check (no presentation text).
     */
    public static function check( ?int $player_age, int $age_limit, string $gender = '', ?int $age_offset = null ): Age_Check_Result {
        if ( empty( $player_age ) ) {
            return new Age_Check_Result( false, self::REASON_MISSING_AGE, $player_age, $age_limit );
        }

        if ( $age_limit >= 30 ) {
            $effective_limit = $age_limit;
            if ( ! empty( $age_offset ) && 'F' === $gender ) {
                $effective_limit -= $age_offset;
            }

            if ( $player_age < $effective_limit ) {
                return new Age_Check_Result( false, self::REASON_LESS_THAN_LIMIT, $player_age, $effective_limit );
            }

            return new Age_Check_Result( true, null, $player_age, $effective_limit );
        }

        if ( $player_age > $age_limit ) {
            return new Age_Check_Result( false, self::REASON_GREATER_THAN_LIMIT, $player_age, $age_limit );
        }

        return new Age_Check_Result( true, null, $player_age, $age_limit );
    }
}
