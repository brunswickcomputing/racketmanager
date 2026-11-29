<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Match;

use stdClass;

/**
 * Domain rules and information for match set types and scoring formats.
 *
 * @package RacketManager
 * @subpackage Domain\Match
 */
class Set_Type_Rules {

    public const string FORMAT_FAST4                         = 'F4';
    public const string FORMAT_FAST4_MATCH_TIEBREAK          = 'FM';
    public const string FORMAT_PRO                           = 'PR';
    public const string FORMAT_TIEBREAK                      = 'TB';
    public const string FORMAT_TIEBREAK_MATCH_TIEBREAK_FINAL = 'TBM';
    public const string FORMAT_TIEBREAK_MATCH_TIEBREAK       = 'TM';
    public const string FORMAT_TIEBREAK_PLAYOFF              = 'TP';
    public const string FORMAT_MATCH_TIEBREAK_PLAYOFF        = 'MP';
    public const string FORMAT_MATCH_TIEBREAK_PLAYOFF_LEG2   = 'MPL';

    public const string SET_TYPE_TB       = 'TB';
    public const string SET_TYPE_MTB      = 'MTB';
    public const string SET_TYPE_FAST4    = 'fast4';
    public const string SET_TYPE_PRO      = 'pro';
    public const string SET_TYPE_STANDARD = 'standard';
    public const string SET_TYPE_NULL     = 'null';

    /**
     * Map of scoring format codes to canonical English descriptions.
     *
     * @var array<string, string>
     */
    private const array SCORING_RULES = [
        self::FORMAT_FAST4                         => 'Fast 4',
        self::FORMAT_FAST4_MATCH_TIEBREAK          => 'Fast 4 with match tie break',
        self::FORMAT_PRO                           => 'Pro',
        self::FORMAT_TIEBREAK                      => 'Tie break',
        self::FORMAT_TIEBREAK_MATCH_TIEBREAK_FINAL => 'Tie break with match tie break in final',
        self::FORMAT_TIEBREAK_MATCH_TIEBREAK       => 'Tie break with match tie break',
        self::FORMAT_TIEBREAK_PLAYOFF              => 'Tie break with tie break playoff',
        self::FORMAT_MATCH_TIEBREAK_PLAYOFF        => 'Tie break with match tie break playoff',
        self::FORMAT_MATCH_TIEBREAK_PLAYOFF_LEG2   => 'Tie break with match tie break playoff in 2nd Leg',
    ];

    /**
     * Get all supported scoring rules and their canonical descriptions.
     *
     * @return array<string, string>
     */
    public static function rules(): array {
        return self::SCORING_RULES;
    }

    /**
     * Get the canonical description for a scoring rule code.
     *
     * @param string $code Scoring format code.
     * @return string|null Description or null if not recognized.
     */
    public static function rule( string $code ): ?string {
        return self::SCORING_RULES[ $code ] ?? null;
    }

    /**
     * Determine the set type based on scoring format and match context.
     *
     * @param string      $scoring       Scoring format.
     * @param string|null $round         Round name.
     * @param int         $num_sets      Number of sets.
     * @param int         $set           Set number.
     * @param int|null    $rubber_number Rubber number.
     * @param int|null    $num_rubbers   Number of rubbers.
     * @param int|null    $leg           Leg number.
     * @return string Set type ('TB', 'MTB', 'fast4', 'pro', or 'null').
     */
    public static function type(
        string $scoring,
        ?string $round = null,
        int $num_sets = 99,
        int $set = 1,
        ?int $rubber_number = null,
        ?int $num_rubbers = null,
        ?int $leg = null
    ): string {
        if ( self::FORMAT_TIEBREAK === $scoring ) {
            $set_type = self::SET_TYPE_TB;
        } elseif ( self::FORMAT_TIEBREAK_MATCH_TIEBREAK_FINAL === $scoring ) {
            if ( 'final' === $round ) {
                if ( $num_sets === $set ) {
                    $set_type = self::SET_TYPE_MTB;
                } else {
                    $set_type = self::SET_TYPE_TB;
                }
            } else {
                $set_type = self::SET_TYPE_TB;
            }
        } elseif ( self::FORMAT_TIEBREAK_MATCH_TIEBREAK === $scoring ) {
            if ( $num_sets === $set ) {
                $set_type = self::SET_TYPE_MTB;
            } else {
                $set_type = self::SET_TYPE_TB;
            }
        } elseif ( self::FORMAT_FAST4 === $scoring ) {
            $set_type = self::SET_TYPE_FAST4;
        } elseif ( self::FORMAT_FAST4_MATCH_TIEBREAK === $scoring ) {
            if ( $num_sets === $set ) {
                $set_type = self::SET_TYPE_MTB;
            } else {
                $set_type = self::SET_TYPE_FAST4;
            }
        } elseif ( self::FORMAT_PRO === $scoring ) {
            $set_type = self::SET_TYPE_PRO;
        } elseif ( self::FORMAT_TIEBREAK_PLAYOFF === $scoring ) {
            $set_type = self::SET_TYPE_TB;
            if ( $rubber_number && $rubber_number === $num_rubbers && 1 !== $set ) {
                $set_type = self::SET_TYPE_NULL;
            }
        } elseif ( self::FORMAT_MATCH_TIEBREAK_PLAYOFF === $scoring ) {
            if ( $num_sets === $set ) {
                $set_type = self::SET_TYPE_MTB;
            } else {
                $set_type = self::SET_TYPE_TB;
            }
            if ( $rubber_number && (int) $num_rubbers === $rubber_number ) {
                $set_type = self::SET_TYPE_MTB;
                if ( 1 !== $set ) {
                    $set_type = self::SET_TYPE_NULL;
                }
            }
        } elseif ( self::FORMAT_MATCH_TIEBREAK_PLAYOFF_LEG2 === $scoring ) {
            if ( $num_sets === $set ) {
                $set_type = self::SET_TYPE_MTB;
            } else {
                $set_type = self::SET_TYPE_TB;
            }
            if ( ( 2 === $leg || 'final' === $round ) && $rubber_number && (int) $num_rubbers === $rubber_number ) {
                $set_type = self::SET_TYPE_MTB;
                if ( 1 !== $set ) {
                    $set_type = self::SET_TYPE_NULL;
                }
            }
        } else {
            $set_type = self::SET_TYPE_NULL;
        }

        return $set_type;
    }

    /**
     * Get set information and rules for a given set type.
     *
     * @param string $set_type Set type ('TB', 'MTB', 'fast4', 'standard', 'pro', etc.).
     * @return stdClass Set information object.
     */
    public static function info( string $set_type ): stdClass {
        $tiebreak_allowed = false;
        $tiebreak_set     = 6;

        if ( self::SET_TYPE_TB === $set_type ) {
            $max_win          = 7;
            $min_win          = 6;
            $max_loss         = $max_win - 2;
            $min_loss         = $min_win - 2;
            $tiebreak_allowed = true;
        } elseif ( self::SET_TYPE_MTB === $set_type ) {
            $max_win      = 99;
            $min_win      = 10;
            $max_loss     = $max_win - 2;
            $min_loss     = $min_win - 2;
            $tiebreak_set = null;
        } elseif ( self::SET_TYPE_FAST4 === $set_type ) {
            $max_win          = 4;
            $min_win          = 4;
            $tiebreak_set     = 3;
            $max_loss         = $max_win - 2;
            $min_loss         = $min_win - 2;
            $tiebreak_allowed = true;
        } elseif ( self::SET_TYPE_STANDARD === $set_type ) {
            $max_win  = 99;
            $min_win  = 6;
            $max_loss = $max_win - 2;
            $min_loss = $min_win - 2;
        } elseif ( self::SET_TYPE_PRO === $set_type ) {
            $max_win          = 9;
            $min_win          = 8;
            $max_loss         = $max_win - 2;
            $min_loss         = $min_win - 2;
            $tiebreak_set     = 7;
            $tiebreak_allowed = true;
        } else {
            $max_win  = 0;
            $min_win  = 0;
            $max_loss = 0;
            $min_loss = 0;
        }

        $set_info                    = new stdClass();
        $set_info->set_type          = $set_type;
        $set_info->max_win           = $max_win;
        $set_info->min_win           = $min_win;
        $set_info->max_loss          = $max_loss;
        $set_info->min_loss          = $min_loss;
        $set_info->tiebreak_set      = $tiebreak_set;
        $set_info->tiebreak_allowed  = $tiebreak_allowed;
        $set_info->tiebreak_required = false;

        return $set_info;
    }
}
