<?php
declare( strict_types=1 );
/**
 * RacketManager_Util API: RacketManager_Util_Lookup class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Util
 */

namespace Racketmanager\Util;

use Racketmanager\Application\Club\Club_Role_Lookup;
use Racketmanager\Application\Common\Age_Group_Lookup;
use Racketmanager\Application\Common\Event_Type_Lookup;
use Racketmanager\Application\Common\Match_Day_Lookup;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Domain\Competition\Standing_Status;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Event\Age_Limit_Lookup;
use Racketmanager\Domain\Event\Event_Grade_Lookup;
use Racketmanager\Domain\Match\Match_Type;
use Racketmanager\Domain\Match\Set_Type_Rules;
use Racketmanager\Domain\Tournament\Seed_Rules;
use Racketmanager\Infrastructure\Wordpress\Request\Request_Context;

class Util_Lookup {
    public static function set_query_vars( ?Query_Vars_Interface $query_vars ): void {
        Request_Context::set_query_vars( $query_vars );
    }
    /**
     * Get event types
     *
     * @return array event types.
     */
    public static function get_event_types(): array {
        return Event_Type_Lookup::all();
    }

    /**
     * Get event type
     *
     * @param string $type event.
     * @return string event description.
     */
    public static function get_event_type( string $type ): string {
        return Event_Type_Lookup::label( $type );
    }

    /**
     * Get available league standing status
     *
     * @return array
     */
    public static function get_standing_statuses(): array {
        $translated = array(
            'C'  => __( 'Champions', 'racketmanager' ),
            'P1' => __( 'Promoted in first place', 'racketmanager' ),
            'P2' => __( 'Promoted in second place', 'racketmanager' ),
            'P3' => __( 'Promoted in third place', 'racketmanager' ),
            'P4' => __( 'Promoted in fourth place', 'racketmanager' ),
            'W1' => __( 'League winners but league locked', 'racketmanager' ),
            'W2' => __( 'Second place but league locked', 'racketmanager' ),
            'W3' => __( 'Third place but league locked', 'racketmanager' ),
            'RB' => __( 'Relegated in bottom place', 'racketmanager' ),
            'R2' => __( 'Relegated in second bottom place', 'racketmanager' ),
            'RQ' => __( 'Relegated by request', 'racketmanager' ),
            'RT' => __( 'Relegated as team in division above', 'racketmanager' ),
            'BT' => __( 'Finished bottom but not relegated', 'racketmanager' ),
            'NT' => __( 'New team', 'racketmanager' ),
            'W'  => __( 'Withdrawn', 'racketmanager' ),
            '+'  => __( 'Move up', 'racketmanager' ),
            '-'  => __( 'Move down', 'racketmanager' ),
            '='  => __( 'No movement', 'racketmanager' ),
        );

        $statuses = array();
        foreach ( Standing_Status::all() as $key => $default_label ) {
            $statuses[ $key ] = $translated[ $key ] ?? $default_label;
        }

        return $statuses;
    }

    /**
     * Get available league standing status
     *
     * @param string|null $status status value.
     *
     * @return string
     */
    public static function get_standing_status( ?string $status = null ): string {
        $standing_statuses = self::get_standing_statuses();
        return empty( $standing_statuses[ $status ] ) ? __( 'Unknown', 'racketmanager' ) : $standing_statuses[ $status ];
    }
    /**
     * Get available competition types
     *
     * @return array
     */
    public static function get_competition_types(): array {
        $competition_types               = array();
        $competition_types['cup']        = __( 'cup', 'racketmanager' );
        $competition_types['league']     = __( 'league', 'racketmanager' );
        $competition_types['tournament'] = __( 'tournament', 'racketmanager' );
        return $competition_types;
    }
    /**
     * Get competition type
     *
     * @param string|null $type competition type.
     * @return string|bool competition type text
     */
    public static function get_competition_type( ?string $type ): string|bool {
        $competition_types = self::get_competition_types();
        return empty( $competition_types[ $type ] ) ? false : $competition_types[ $type ];
    }
    /**
     * Get available league modes
     *
     * @return array
     */
    public static function get_modes(): array {
        $modes                 = array();
        $modes['default']      = __( 'Default', 'racketmanager' );
        $modes['championship'] = __( 'Championship', 'racketmanager' );
        /**
         * Fired when league modes are built
         *
         * @param array $modes
         * @return array
         * @category wp-filter
         */
        return apply_filters( 'racketmanager_modes', $modes );
    }

    /**
     * Get available entry types
     *
     * @return array
     */
    public static function get_entry_types(): array {
        $entry_types           = array();
        $entry_types['team']   = __( 'Team', 'racketmanager' );
        $entry_types['player'] = __( 'Player', 'racketmanager' );
        return $entry_types;
    }
    /**
     * Get an array of supported scoring rules
     *
     * @return array
     */
    public static function get_scoring_types(): array {
        $translated = array(
            'F4'  => __( 'Fast 4', 'racketmanager' ),
            'FM'  => __( 'Fast 4 with match tie break', 'racketmanager' ),
            'PR'  => __( 'Pro', 'racketmanager' ),
            'TB'  => __( 'Tie break', 'racketmanager' ),
            'TBM' => __( 'Tie break with match tie break in final', 'racketmanager' ),
            'TM'  => __( 'Tie break with match tie break', 'racketmanager' ),
            'TP'  => __( 'Tie break with tie break playoff', 'racketmanager' ),
            'MP'  => __( 'Tie break with match tie break playoff', 'racketmanager' ),
            'MPL' => __( 'Tie break with match tie break playoff in 2nd Leg', 'racketmanager' ),
        );

        $types = array();
        foreach ( Set_Type_Rules::rules() as $key => $default_label ) {
            $types[ $key ] = $translated[ $key ] ?? $default_label;
        }

        return $types;
    }
    /**
     * Get an array of supported point rules
     *
     * @return array
     */
    public static function get_point_rules(): array {
        $rules                          = array();
        $rules['manual']                = __( 'Update Standings Manually', 'racketmanager' );
        $rules['one']                   = __( 'One-Point-Rule', 'racketmanager' );
        $rules['two']                   = __( 'Two-Point-Rule', 'racketmanager' );
        $rules['three']                 = __( 'Three-Point-Rule', 'racketmanager' );
        $rules['score']                 = __( 'Score', 'racketmanager' );
        $rules['user']                  = __( 'User defined', 'racketmanager' );
        $rules['tennis']                = __( 'Tennis', 'racketmanager' );
        $rules['tennisNoPenalty']       = __( 'Tennis No Penalty', 'racketmanager' );
        $rules['tennisSummer']          = __( 'Tennis Summer', 'racketmanager' );
        $rules['tennisSummerNoPenalty'] = __( 'Tennis Summer No Penalty', 'racketmanager' );
        $rules['tennisRubber']          = __( 'Tennis Rubber', 'racketmanager' );
        asort( $rules );

        return $rules;
    }

    /**
     * Get available point formats
     *
     * @return array
     */
    public static function get_point_formats(): array {
        $point_formats                = array();
        $point_formats['%s:%s']       = '%s:%s';
        $point_formats['%s']          = '%s';
        $point_formats['%d:%d']       = '%d:%d';
        $point_formats['%d - %d']     = '%d - %d';
        $point_formats['%d']          = '%d';
        $point_formats['%.1f:%.1f']   = '%f:%f';
        $point_formats['%.1f - %.1f'] = '%f - %f';
        $point_formats['%.1f']        = '%f';
        /**
         * Fired when league point formats are built
         *
         * @param array $point_formats
         * @return array
         * @category wp-filter
         */
        return apply_filters( 'racketmanager_point_formats', $point_formats );
    }
    /**
     * Get match status values function
     *
     * @return array
     */
    private static function get_match_statuses(): array {
        $match_status      = array();
        $match_status[ (string) Fixture_Status::COMPLETE->value ]    = __( 'Complete', 'racketmanager' );
        $match_status[ (string) Fixture_Status::WALKOVER->value ]    = __( 'Not played', 'racketmanager' );
        $match_status[ (string) Fixture_Status::RETIRED->value ]     = __( 'Retired', 'racketmanager' );
        $match_status[ (string) Fixture_Status::SHARED->value ]      = __( 'Not played', 'racketmanager' );
        $match_status[ (string) Fixture_Status::RESCHEDULED->value ] = __( 'Rescheduled', 'racketmanager' );
        $match_status[ (string) Fixture_Status::ABANDONED->value ]   = __( 'Abandoned', 'racketmanager' );
        $match_status[ (string) Fixture_Status::WITHDRAWN->value ]   = __( 'Withdrawn', 'racketmanager' );
        $match_status[ (string) Fixture_Status::CANCELLED->value ]   = __( 'Cancelled', 'racketmanager' );
        $match_status[ (string) Fixture_Status::INVALID->value ]     = __( 'Invalid', 'racketmanager' );
        return $match_status;
    }
    /**
     * Get match status value function
     *
     * @param int $status status.
     * @return string status text
     */
    public static function get_match_status( int $status ): string {
        $match_statuses = self::get_match_statuses();
        return empty( $match_statuses[ $status ] ) ? __( 'Unknown', 'racketmanager' ) : $match_statuses[ $status ];
    }
    /**
     * Get match status code function
     *
     * @param mixed $status_value status description.
     * @return int
     */
    public static function get_match_status_code( mixed $status_value ): int {
        $match_statuses = self::get_match_statuses();
        $status         = array_search( ucwords( $status_value ), $match_statuses, true );
        if ( false === $status ) {
            $status = 0;
        }
        return intval( $status );
    }
    /**
     * Get match days function
     *
     * @return array of match days
     */
    public static function get_match_days(): array {
        return Match_Day_Lookup::all();
    }
    /**
     * Get the match day number from the match day name function
     *
     * @param string $match_day match day name.
     * @return int match day number
     */
    public static function get_match_day_number( string $match_day ): int {
        $match_days = self::get_match_days();
        $day        = array_search( $match_day, $match_days, true );
        if ( false === $day ) {
            $day = 0;
        }
        return intval( $day );
    }
    /**
     * Get the match day name from the day number function
     *
     * @param string $match_day_num match day number.
     * @return string match day name
     */
    public static function get_match_day( string $match_day_num ): string {
        $match_days = self::get_match_days();
        return empty( $match_days[ intval( $match_day_num ) ] ) ? __( 'Unknown', 'racketmanager' ) : $match_days[ $match_day_num ];
    }
    /**
     * Get match types function
     *
     * @return array of match types
     */
    public static function get_match_types(): array {
        $translated = array(
            Match_Type::TYPE_SINGLES => __( 'Singles', 'racketmanager' ),
            Match_Type::TYPE_DOUBLES => __( 'Doubles', 'racketmanager' ),
        );

        $types = array();
        foreach ( Match_Type::all() as $key => $default_label ) {
            $types[ $key ] = $translated[ $key ] ?? $default_label;
        }

        return $types;
    }
    /**
     * Get the match type key from the name function
     *
     * @param string $match_type match type name.
     * @return false|string $key match type key, or false when not found.
     */
    public static function get_match_type_key( string $match_type ): false|string {
        $match_types = self::get_match_types();
        return array_search( $match_type, $match_types, true );
    }

    /**
     * Get match type function
     *
     * @param string $match_type match type name.
     * @return false|string
     */
    public static function get_match_type( string $match_type ): false|string {
        $match_types = self::get_match_types();
        return $match_types[ $match_type ] ?? false;
    }
    /**
     * Get event grades function
     *
     * @return array of event grades
     */
    public static function get_event_grades(): array {
        $translated = array(
            '1' => __( 'National', 'racketmanager' ),
            '2' => __( 'National', 'racketmanager' ),
            '3' => __( 'Regional', 'racketmanager' ),
            '4' => __( 'County', 'racketmanager' ),
            '5' => __( 'Local', 'racketmanager' ),
            '6' => __( 'Match plays', 'racketmanager' ),
            '7' => __( 'Internal', 'racketmanager' ),
            'U' => __( 'Ungraded', 'racketmanager' ),
        );

        $grades = array();
        foreach ( Event_Grade_Lookup::all() as $key => $default_label ) {
            $grades[ $key ] = $translated[ $key ] ?? $default_label;
        }

        return $grades;
    }

    /**
     * Get match status values function
     *
     * @param string|null $age_range age range.
     *
     * @return array
     */
    public static function get_age_limits( ?string $age_range = null ): array {
        $translated = array(
            'open' => __( 'Open', 'racketmanager' ),
            '8'    => __( 'Under 8', 'racketmanager' ),
            '9'    => __( 'Under 9', 'racketmanager' ),
            '10'   => __( 'Under 10', 'racketmanager' ),
            '11'   => __( 'Under 11', 'racketmanager' ),
            '12'   => __( 'Under 12', 'racketmanager' ),
            '14'   => __( 'Under 14', 'racketmanager' ),
            '16'   => __( 'Under 16', 'racketmanager' ),
            '18'   => __( 'Under 18', 'racketmanager' ),
            '21'   => __( 'Under 21', 'racketmanager' ),
            '30'   => __( 'Over 30', 'racketmanager' ),
            '35'   => __( 'Over 35', 'racketmanager' ),
            '40'   => __( 'Over 40', 'racketmanager' ),
            '45'   => __( 'Over 45', 'racketmanager' ),
            '50'   => __( 'Over 50', 'racketmanager' ),
            '55'   => __( 'Over 55', 'racketmanager' ),
            '60'   => __( 'Over 60', 'racketmanager' ),
            '65'   => __( 'Over 65', 'racketmanager' ),
            '70'   => __( 'Over 70', 'racketmanager' ),
            '75'   => __( 'Over 75', 'racketmanager' ),
            '80'   => __( 'Over 80', 'racketmanager' ),
            '85'   => __( 'Over 85', 'racketmanager' ),
        );

        $limits = array();
        foreach ( Age_Limit_Lookup::for_range( $age_range ) as $key => $default_label ) {
            $limits[ $key ] = $translated[ $key ] ?? $default_label;
        }

        return $limits;
    }
    /**
     * Get age limit value function
     *
     * @param string|null $age_limit age limit.
     * @return string age_limit text
     */
    public static function get_age_limit( ?string $age_limit ): string {
        $age_limits = self::get_age_limits();
        return empty( $age_limits[ $age_limit ] ) ? __( 'Open', 'racketmanager' ) : $age_limits[ $age_limit ];
    }
    /**
     * Get age groups function
     *
     * @return array
     */
    public static function get_age_groups(): array {
        return Age_Group_Lookup::all();
    }
    /**
     * Get age group value function
     *
     * @param string|null $age_group age limit.
     * @return string|false age_limit text
     */
    public static function get_age_group( ?string $age_group ): string|false {
        return Age_Group_Lookup::label( $age_group );
    }
    /**
     * Get club roles function
     *
     * @return array
     */
    public static function get_club_roles(): array {
        return Club_Role_Lookup::roles();
    }
    /**
     * Get club role description function
     *
     * @param string|null $club_role role.
     * @return object|bool club_role info.
     */
    public static function get_club_role( ?string $club_role ): object|bool {
        $club_roles = self::get_club_roles();
        return empty( $club_roles[ $club_role ] ) ? false : $club_roles[ $club_role ];
    }
    /**
     * Get club role reference
     *
     * @param string $club_role club role description.
     * @return int club role id
     */
    public static function get_club_role_ref( string $club_role ): int {
        $club_roles = self::get_club_roles();
        $role       = 0;
        foreach ( $club_roles as $role => $details ) {
            if ( $club_role === $details->desc ) {
                break;
            }
        }
        return intval( $role );
    }
    /**
     * Get ranking types function
     *
     * @return array
     */
    public static function get_ranking_types(): array {
        $ranking_types           = array();
        $ranking_types['auto']   = __( 'Automatic', 'racketmanager' );
        $ranking_types['manual'] = __( 'Manual', 'racketmanager' );
        return $ranking_types;
    }
    /**
     * Get standings display options
     *
     * @return array
     */
    public static function get_standings_display_options(): array {
        return array(
            'status'     => __( 'Team Status', 'racketmanager' ),
            'pld'        => __( 'Played Games', 'racketmanager' ),
            'won'        => __( 'Won Games', 'racketmanager' ),
            'tie'        => __( 'Tie Games', 'racketmanager' ),
            'lost'       => __( 'Lost Games', 'racketmanager' ),
            'winPercent' => __( 'Win Percentage', 'racketmanager' ),
            'last5'      => __( 'Last 5 Matches', 'racketmanager' ),
            'sets'       => __( 'Sets', 'racketmanager' ),
            'games'      => __( 'Games', 'racketmanager' ),
        );
    }

    /**
     * Get number of seeds based on team count.
     *
     * @param int|null $num_teams Number of teams.
     * @return int Number of seeds.
     */
    public static function get_number_of_seeds( ?int $num_teams ): int {
        return Seed_Rules::seed_count_for_teams( $num_teams );
    }

    /**
     * Get player id
     *
     */
    public static function get_player_id( int|null|string $player_id = null, ?Query_Vars_Interface $query_vars = null ): ?string {
        return Request_Context::player_id( $player_id, $query_vars );
    }

    public static function get_tab( ?Query_Vars_Interface $query_vars = null ): ?string {
        return Request_Context::tab( $query_vars );
    }


}
