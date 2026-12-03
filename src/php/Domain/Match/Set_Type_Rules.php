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
    public const string FORMAT_MATCH_TIEBREAK                = 'MTB';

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
        self::FORMAT_MATCH_TIEBREAK                => 'Match tie break',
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
        return match ( $scoring ) {
            self::FORMAT_TIEBREAK                      => self::SET_TYPE_TB,
            self::FORMAT_FAST4                         => self::SET_TYPE_FAST4,
            self::FORMAT_MATCH_TIEBREAK                => self::SET_TYPE_MTB,
            self::FORMAT_PRO                           => self::SET_TYPE_PRO,
            self::FORMAT_TIEBREAK_MATCH_TIEBREAK       => $num_sets === $set ? self::SET_TYPE_MTB : self::SET_TYPE_TB,
            self::FORMAT_TIEBREAK_MATCH_TIEBREAK_FINAL => ( 'final' === $round && $num_sets === $set ) ? self::SET_TYPE_MTB : self::SET_TYPE_TB,
            self::FORMAT_FAST4_MATCH_TIEBREAK          => $num_sets === $set ? self::SET_TYPE_MTB : self::SET_TYPE_FAST4,
            self::FORMAT_TIEBREAK_PLAYOFF              => self::type_tiebreak_playoff( $set, $rubber_number, $num_rubbers ),
            self::FORMAT_MATCH_TIEBREAK_PLAYOFF        => self::type_match_tiebreak_playoff( $set, $num_sets, $rubber_number, $num_rubbers ),
            self::FORMAT_MATCH_TIEBREAK_PLAYOFF_LEG2   => self::type_match_tiebreak_playoff_leg2( $round, $leg, $set, $num_sets, $rubber_number, $num_rubbers ),
            default                                    => self::SET_TYPE_NULL,
        };
    }

    /**
     * Determine whether the rubber is the playoff rubber.
     *
     * @param int|null $rubber_number Rubber number.
     * @param int|null $num_rubbers Number of rubbers.
     *
     * @return bool True if the rubber number is set and matches the total number of rubbers, false otherwise.
     */
    private static function is_playoff_rubber( ?int $rubber_number, ?int $num_rubbers ): bool {
        return ! empty( $rubber_number ) && $rubber_number === $num_rubbers;
    }

    /**
     * Determine the set type for a tiebreak playoff context.
     *
     * @param int      $set Set number.
     * @param int|null $rubber_number Rubber number.
     * @param int|null $num_rubbers Number of rubbers.
     *
     * @return string Set type ('TB' or 'null').
     */
    private static function type_tiebreak_playoff( int $set, ?int $rubber_number, ?int $num_rubbers ): string {
        if ( self::is_playoff_rubber( $rubber_number, $num_rubbers ) && 1 !== $set ) {
            return self::SET_TYPE_NULL;
        }

        return self::SET_TYPE_TB;
    }

    /**
     * Determine the set type for a match tiebreak playoff format.
     *
     * @param int      $set Current set number.
     * @param int      $num_sets Total number of sets in the match.
     * @param int|null $rubber_number Rubber number.
     * @param int|null $num_rubbers Total number of rubbers.
     *
     * @return string Set type for the current set.
     */
    private static function type_match_tiebreak_playoff(
        int $set,
        int $num_sets,
        ?int $rubber_number,
        ?int $num_rubbers
    ): string {
        if ( self::is_playoff_rubber( $rubber_number, $num_rubbers ) ) {
            return 1 === $set ? self::SET_TYPE_MTB : self::SET_TYPE_NULL;
        }

        return $num_sets === $set ? self::SET_TYPE_MTB : self::SET_TYPE_TB;
    }

    /**
     * Determine the set type for a match tiebreak playoff format that applies in leg two or the final round.
     *
     * @param string|null $round Round name.
     * @param int|null    $leg Leg number.
     * @param int         $set Set number.
     * @param int         $num_sets Number of sets.
     * @param int|null    $rubber_number Rubber number.
     * @param int|null    $num_rubbers Number of rubbers.
     *
     * @return string Set type for the applicable match tiebreak playoff context.
     */
    private static function type_match_tiebreak_playoff_leg2(
        ?string $round,
        ?int $leg,
        int $set,
        int $num_sets,
        ?int $rubber_number,
        ?int $num_rubbers
    ): string {
        $applies = 2 === $leg || 'final' === $round;

        return self::type_match_tiebreak_playoff(
            $set,
            $num_sets,
            $applies ? $rubber_number : null,
            $num_rubbers
        );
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
