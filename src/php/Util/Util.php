<?php
declare( strict_types=1 );
/**
 * RacketManager_Util API: RacketManager-util class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Util
 */

namespace Racketmanager\Util;

use NumberFormatter;
use Racketmanager\Application\Auth\Auth_Error_Lookup;
use Racketmanager\Application\Common\Email_Opt_In_Lookup;
use Racketmanager\Domain\Event\Age_Check_Result;
use Racketmanager\Domain\Event\Age_Validator;
use Racketmanager\Domain\Match\Set_Type_Rules;
use Racketmanager\Domain\Player\Player_Index_Util;
use Racketmanager\Domain\Shared\Date_Util;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Domain\Team\Team_Placeholder_Ref;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Wp_Scheduler;
use Racketmanager\Repositories\Interfaces\Club_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Fixture_Repository_Interface;
use Racketmanager\Services\Club_Service;
use stdClass;

defined( 'ABSPATH' ) || die( 'Access denied !' );
/**
 * Helper and Util functions
 *
 * @package racketmanager
 * @subpackage include
 * @since 1.0.0
 * @author PaulMoffat
 */
class Util {

    /**
     * Get upload directory
     *
     * @param false|string $file file name.
     * @return string upload path
     */
    public static function get_file_path( false|string $file = false ): string {
        $base = WP_CONTENT_DIR . '/uploads/leagues';

        if ( $file ) {
            return $base . '/' . basename( $file );
        } else {
            return $base;
        }
    }

    /**
     * Add pages to the database
     *
     * @param array $page_definitions page definition array.
     */
    public static function add_racketmanager_pages( array $page_definitions ): void {
        foreach ( $page_definitions as $slug => $page ) {
            $post_id = self::add_racketmanager_page( $slug, $page );
        }
    }

    /**
     * Add page to the database
     *
     * @param string $slug slug of page.
     * @param array $page page definition array.
     */
    public static function add_racketmanager_page( string $slug, array $page ): int|null {
        // Check that the page doesn't exist already.
        if ( ! is_page( $slug ) ) {
            $page_template = $page['page_template'] ?? 'templates/page_template/template_notitle.php';
            // Add the page using the data from the array above.
            $post    = array(
                'post_content'   => $page['content'],
                'post_name'      => $slug,
                'post_title'     => $page['title'],
                'post_status'    => 'publish',
                'post_type'      => 'page',
                'ping_status'    => 'closed',
                'comment_status' => 'closed',
                'page_template'  => $page_template,
            );
            if ( ! empty( $page['parent'] ) ) {
                $post['post_parent'] = $page['parent'];
            }
            $page_id = wp_insert_post( $post );
            if ( $page_id ) {
                $page_name = sanitize_title_with_dashes( $page['title'] );
                $option    = 'racketmanager_page_' . $page_name . '_id';
                // Only update this option if `wp_insert_post()` was successful.
                update_option( $option, $page_id );
                return $page_id;
            }
        }
        return null;
    }
    /**
     * Get a list of players by surname initial
     *
     * @param array $players list of players.
     * @return array list of players by initial
     */
    public static function get_players_list( array $players ): array {
        return Player_Index_Util::group_by_initial( $players );
    }
    /**
     * Get set type function
     *
     * @param string $scoring scoring format.
     * @param string|null $round round.
     * @param int $num_sets number of sets.
     * @param int $set set number.
     * @param int|null $rubber_number rubber number.
     * @param int|null $num_rubbers number of rubbers.
     * @param int|null $leg leg number.
     * @return string set type.
     */
    public static function get_set_type( string $scoring, ?string $round = null, int $num_sets = 99, int $set = 1, ?int $rubber_number = null, ?int $num_rubbers = null, ?int $leg = null ): string {
        return Set_Type_Rules::type( $scoring, $round, $num_sets, $set, $rubber_number, $num_rubbers, $leg );
    }

    /**
     * Get set info function
     *
     * @param string $set_type set type.
     * @return object set information.
     */
    public static function get_set_info( string $set_type ): object {
        return Set_Type_Rules::info( $set_type );
    }
    /**
     * Get users for favourite
     *
     * @param string $type type of favourite.
     * @param string $key key of favourite.
     * @return array list of users
     */
    public static function get_users_for_favourite( string $type, string $key ): array {
        return get_users(
            array(
                'meta_key'   => 'favourite-' . $type, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                'fields'     => 'ids',
            )
        );
    }
    /**
     * Get message type function
     *
     * @param int $status status.
     * @return string status text
     */
    public static function get_message_type( int $status ): string {
        return match ($status) {
            0 => __('read', 'racketmanager'),
            1 => __('unread', 'racketmanager'),
            default => __('Unknown', 'racketmanager'),
        };
    }
    /**
     * Get key of final depending on number of teams
     *
     * @param int $num_teams number of teams in round.
     * @return string key
     */
    public static function get_final_key( int $num_teams ): string {
        if ( 2 === $num_teams ) {
            $key = 'final';
        } elseif ( 4 === $num_teams ) {
            $key = 'semi';
        } elseif ( 8 === $num_teams ) {
            $key = 'quarter';
        } else {
            $key = 'last-' . $num_teams;
        }
        return $key;
    }
    /**
     * Get name of final depending on number of teams
     *
     * @param false|string $key final key.
     * @return string|boolean name of the round
     */
    public static function get_final_name( false|string $key = false ): bool|string {
        if ( ! empty( $key ) ) {
            if ( 'final' === $key ) {
                $round = __( 'Final', 'racketmanager' );
            } elseif ( 'third' === $key ) {
                $round = __( 'Third Place', 'racketmanager' );
            } elseif ( 'semi' === $key ) {
                $round = __( 'Semi Final', 'racketmanager' );
            } elseif ( 'quarter' === $key ) {
                $round = __( 'Quarter Final', 'racketmanager' );
            } else {
                $tmp = explode( '-', $key );
                /* translators: %d: round number of teams in round */
                $round = sprintf( __( 'Round of %d', 'racketmanager' ), $tmp[1] );
            }
            return $round;
        } else {
            return false;
        }
    }
    /**
     * Clear scheduled event function
     *
     * @param string $name name of scheduled event.
     * @param array $args array of event arguments.
     * @return void
     */
    public static function clear_scheduled_event( string $name, array $args ): void {
        Wp_Scheduler::clear_scheduled_event( $name, $args );
    }
    /**
     * Calculate championship rating function
     *
     * @param object $match match object.
     * @param int $team_id team id.
     * @return int
     */
    public static function calculate_championship_rating( object $match, int $team_id ): int {
        $points = 0;
        if ( isset( $match->league->event->age_limit ) ) {
            if ( $match->league->event->age_limit >= 30 ) {
                $event_points = 0.25;
            } elseif ( 16 === $match->league->event->age_limit ) {
                $event_points = 0.4;
            } elseif ( 14 === $match->league->event->age_limit ) {
                $event_points = 0.25;
            } elseif ( 12 === $match->league->event->age_limit ) {
                $event_points = 0.15;
            } else {
                $event_points = 1;
            }
        } else {
            $event_points = 1;
        }
        if ( empty( $match->leg ) || 2 === $match->leg ) {
            if ( empty( $match->leg ) ) {
                $winner_id = $match->winner_id;
                $loser_id  = $match->loser_id;
            } else {
                $winner_id = $match->winner_id_tie;
                $loser_id  = $match->loser_id_tie;
            }
            $first_round = $match->league->championship->get_final_keys( 1 );
            switch ( $match->final_round ) {
                case 'final':
                    if ( $winner_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 88;
                        } else {
                            $base_points = 300;
                        }
                    } elseif ( $loser_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 80;
                        } else {
                            $base_points = 240;
                        }
                    }
                    break;
                case 'semi':
                    if ( $loser_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 72;
                        } else {
                            $base_points = 180;
                        }
                    }
                    break;
                case 'quarter':
                    if ( $loser_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 56;
                        } else {
                            $base_points = 120;
                        }
                    }
                    break;
                case 'last-16':
                    if ( $loser_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 24;
                        } else {
                            $base_points = 88;
                        }
                    }
                    break;
                case 'last-32':
                    if ( $loser_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 24;
                        } else {
                            $base_points = 72;
                        }
                    }
                    break;
                case 'last-64':
                    if ( $loser_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 0;
                        } else {
                            $base_points = 20;
                        }
                    }
                    break;
                default:
                    $base_points = 0;
                    break;
            }
            if ( $first_round === $match->final_round ) {
                $base_points = 0;
            }
            if ( ! empty( $base_points ) ) {
                $last_year    = gmdate( 'Y-m-d H:i:s', strtotime( '-1 year' ) );
                $point_adjust = 1;
                if ( $match->date < $last_year ) {
                    $point_adjust = 0.5;
                }
                $points = ceil( $base_points * $event_points * $point_adjust );
            }
        }
        return $points;
    }
    /**
     * Amend date function
     *
     * @param string $date date.
     * @param int $adjustment_value adjustment value.
     * @param string $adjustment_type adjustment type default to '+'.
     * @param string $adjustment_period adjustment period default to 'day'.
     * @return string new date.
     */
    public static function amend_date( string $date, int $adjustment_value, string $adjustment_type = '+', string $adjustment_period = 'day' ): string {
        return Date_Util::amend_date( $date, $adjustment_value, $adjustment_type, $adjustment_period );
    }

    /**
     * Get a schedule date function
     *
     * @param $date
     *
     * @return string
     */
    public static function get_schedule_date( $date ): string {
        $schedule_date  = strtotime( $date );
        $day            = intval( gmdate( 'd', $schedule_date ) );
        $month          = intval( gmdate( 'm', $schedule_date ) );
        $year           = intval( gmdate( 'Y', $schedule_date ) );
        return mktime( 00, 00, 01, $month, $day, $year );
    }

    /**
     * Get sports
     *
     * @return array
     */
    public static function get_sports(): array {
        $types = array();
        /**
         * Add custom league types
         *
         * @param array $types
         * @return array
         * @category wp-filter
         */
        $types = apply_filters( 'racketmanager_sports', $types );
        asort( $types );

        return $types;
    }
    /**
     * Get currency format
     *
     * @return object || null
     */
    public static function get_currency_format(): object {
        $locale = function_exists( 'get_locale' ) ? \get_locale() : 'en_GB';
        return numfmt_create( $locale, NumberFormatter::CURRENCY );
    }
    /**
     * Get currency code
     *
     * @return string
     */
    public static function get_currency_code(): string {
        $locale = function_exists( 'get_locale' ) ? \get_locale() : 'en_GB';
        setlocale( LC_ALL, $locale );
        $locale_info = localeconv();
        return empty( $locale_info['int_curr_symbol'] ) ? 'GBP' : trim( $locale_info['int_curr_symbol'] ) ;
    }
    /**
     * Finds and returns a matching error message for the given error code.
     *
     * @param string $error_code    The error code to look up.
     *
     * @return string               An error message.
     */
    public static function get_error_message( string $error_code ): string {
        return Auth_Error_Lookup::message( $error_code );
    }
    /**
     * Finds and returns a matching field for the given error code.
     *
     * @param string $error_code    The error code to look up.
     *
     * @return string               A field.
     */
    public static function get_error_field( string $error_code ): string {
        return Auth_Error_Lookup::field( $error_code );
    }
    /**
     * Get email opt in choices  function
     *
     * @return array
     */
    public static function get_email_opt_ins(): array {
        return Email_Opt_In_Lookup::all();
    }
    /**
     * Get email opt in value function
     *
     * @param string $opt_in opt in.
     * @return string $opt_in text
     */
    public static function get_email_opt_in( string $opt_in ): string {
        return Email_Opt_In_Lookup::label( $opt_in );
    }

    /**
     * Check age within limit
     *
     * @param int|null $player_age
     * @param int $age_limit
     * @param string $gender
     * @param int|null $age_offset
     *
     * @return stdClass
     */
    public static function check_age_within_limit( ?int $player_age, int $age_limit, string $gender, ?int $age_offset ): object {
        $result           = Age_Validator::check( $player_age, $age_limit, $gender, $age_offset );
        $age_check        = new stdClass();
        $age_check->valid = $result->valid;
        $age_check->msg   = self::format_age_check_message( $result );

        return $age_check;
    }

    /**
     * Build the localised message for a failed age check.
     *
     * @param Age_Check_Result $result Domain age check result.
     * @return string|null Message, or null when the check passed or the player age is missing.
     */
    private static function format_age_check_message( Age_Check_Result $result ): ?string {
        if ( Age_Validator::REASON_LESS_THAN_LIMIT === $result->reason ) {
            return sprintf(
                /* translators: 1: player age, 2: event age limit */
                __( 'player age (%1$d) less than event age limit (%2$d)', 'racketmanager' ),
                $result->player_age,
                $result->effective_limit
            );
        }

        if ( Age_Validator::REASON_GREATER_THAN_LIMIT === $result->reason ) {
            return sprintf(
                /* translators: 1: player age, 2: event age limit */
                __( 'player age (%1$d) greater than event age limit (%2$d)', 'racketmanager' ),
                $result->player_age,
                $result->effective_limit
            );
        }

        return null;
    }

    /**
     * Format localized placeholder role label.
     *
     * @param Team_Placeholder_Ref $placeholder
     *
     * @return string
     */
    public static function format_placeholder_label( Team_Placeholder_Ref $placeholder ): string {
        return $placeholder->is_winner()
            ? __( 'Winner of', 'racketmanager' )
            : __( 'Loser of', 'racketmanager' );
    }

    /**
     * Extract placeholder role label from slot title (e.g. '1_semi_1' -> 'Winner of').
     *
     * @param string $title
     *
     * @return string|null
     */
    public static function get_placeholder_team_title( string $title ): ?string {
        $placeholder = Team_Placeholder_Ref::parse( $title );
        if ( null === $placeholder ) {
            return null;
        }

        return self::format_placeholder_label( $placeholder );
    }

    /**
     * Set of fixture IDs currently being resolved in generate_team_name to prevent cycles.
     *
     * @var array<int, bool>
     */
    private static array $resolving_fixture_ids = array();

    /**
     * Generate team name for winner/loser of previous match
     *
     * @param string $title
     * @param Fixture_Repository_Interface $fixture_repository
     *
     * @return string|null
     */
    public static function generate_team_name( string $title, Fixture_Repository_Interface $fixture_repository ): ?string {
        $placeholder = Team_Placeholder_Ref::parse( $title );
        if ( null === $placeholder ) {
            return null;
        }
        $team_name = self::format_placeholder_label( $placeholder );
        if ( null !== $placeholder->fixture_id ) {
            if ( isset( self::$resolving_fixture_ids[ $placeholder->fixture_id ] ) ) {
                return $team_name;
            }
            self::$resolving_fixture_ids[ $placeholder->fixture_id ] = true;
            try {
                $match = $fixture_repository->find_by_id_with_relations( $placeholder->fixture_id );
                if ( $match ) {
                    $home_title = isset( $match->teams['home']->title ) ? trim( (string) $match->teams['home']->title ) : '';
                    $away_title = isset( $match->teams['away']->title ) ? trim( (string) $match->teams['away']->title ) : '';
                    if ( '' !== $home_title || '' !== $away_title ) {
                        $team_name .= ' ' . trim( $home_title . ' ' . __( 'vs', 'racketmanager' ) . ' ' . $away_title );
                    }
                }
            } finally {
                unset( self::$resolving_fixture_ids[ $placeholder->fixture_id ] );
            }
        }
        return $team_name;
    }
    /**
     * Schedule result chase
     *
     * @param string $competition_type type of competition.
     * @param array $options array of options to use for chasing result.
     */
    public static function schedule_result_chase( string $competition_type, array $options ): void {
        $day            = intval( gmdate( 'd' ) );
        $month          = intval( gmdate( 'm' ) );
        $year           = intval( gmdate( 'Y' ) );
        $schedule_start = mktime( 19, 0, 0, $month, $day, $year );
        $interval       = 'daily';
        $schedule_args  = array( $competition_type );
        if ( '' !== $options['resultPending'] ) {
            $schedule_name = 'rm_resultPending';
            Util::clear_scheduled_event( $schedule_name, $schedule_args );
            if ( ! wp_next_scheduled( $schedule_name, $schedule_args ) && ! wp_schedule_event( $schedule_start, $interval, $schedule_name, $schedule_args ) ) {
                error_log( __( 'Error scheduling pending results', 'racketmanager' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }
        if ( '' !== $options['confirmationPending'] ) {
            $schedule_name = 'rm_confirmationPending';
            Util::clear_scheduled_event( $schedule_name, $schedule_args );
            if ( ! wp_next_scheduled( $schedule_name, $schedule_args ) && ! wp_schedule_event( $schedule_start, $interval, $schedule_name, $schedule_args ) ) {
                error_log( __( 'Error scheduling result confirmations', 'racketmanager' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }
    }
    /**
     * Function to initialise match statistics
     *
     * @return array
     */
    public static function initialise_match_stats(): array {
        $stats                    = array();
        $stats['rubbers']['home'] = 0;
        $stats['rubbers']['away'] = 0;
        $stats['sets']['home']    = 0;
        $stats['sets']['away']    = 0;
        $stats['games']['home']   = 0;
        $stats['games']['away']   = 0;
        return $stats;
    }
    /**
     * Get default number of match days
     *
     * @param string $type competition type.
     * @param Option_Service $option_service
     * @param Club_Repository_Interface|Club_Service $club_collaborator
     *
     * @return int default number of match days.
     */
    public static function get_default_match_days(
        string $type,
        Option_Service $option_service,
        Club_Repository_Interface|Club_Service $club_collaborator
    ): int {
        $options                = $option_service->get_options();
        $rm_options             = $options['championship'] ?? array();
        $default_num_match_days = $rm_options['numRounds'] ?? 1;
        switch ( $type ) {
            case 'cup':
                $args      = array(
                    'count' => true,
                    'type'  => 'affiliated',
                );
                $num_clubs = $club_collaborator instanceof Club_Service
                    ? $club_collaborator->get_clubs( $args )
                    : $club_collaborator->find_all( $args );
                if ( $num_clubs ) {
                    $num_match_days = (int) ceil( log( (float) $num_clubs, 2 ) );
                } else {
                    $num_match_days = (int) $default_num_match_days;
                }
                break;
            case 'tournament':
                $num_match_days = (int) $default_num_match_days;
                break;
            default:
                $num_match_days = 0;
                break;
        }
        return $num_match_days;
    }

    /**
     * Function to return search string from array
     *
     * @param array $search_terms search terms.
     * @param bool $standalone standalone indicator.
     *
     * @return string
     */
    public static function search_string( array $search_terms, bool $standalone = false ) : string {
        $search = '';
        if ( ! empty( $search_terms ) ) {
            if ( $standalone ) {
                $search = ' WHERE ';
            } else {
                $search = ' AND ';
            }
            $search .= implode( ' AND ', $search_terms );
        }
        return $search;
    }

    /**
     * Function to return order by string from array
     *
     * @param array $order_by order by terms.
     *
     * @return string
     */
    public static function order_by_string( array $order_by ) : string {
        $orderby_string = '';
        $order          = '';
        $i              = 0;
        foreach ( $order_by as $order => $direction ) {
            if ( ! in_array( $direction, array( 'DESC', 'ASC', 'desc', 'asc' ), true ) ) {
                $direction = 'ASC';
            }
            $orderby_string .= '`' . $order . '` ' . $direction;
            if ( $i < ( count( $order_by ) - 1 ) ) {
                $orderby_string .= ',';
            }
            ++$i;
        }
        if ( $orderby_string ) {
            $order = ' ORDER BY ' . $orderby_string;
        }
        return $order;
    }
    /**
     * Set table group
     *
     * @param string $group group.
     * @param integer $id id.
     */
    public static function set_table_group( string $group, int $id ): void {
        global $wpdb;

        $wpdb->query( //phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "UPDATE $wpdb->racketmanager_league_teams SET `group` = %s WHERE `id` = %d",
                $group,
                $id
            )
        );
    }

    public static function get_formatted_date( $date ): string {
        if ( empty( $date ) ) {
            return __( 'N/A', 'racketmanager' );
        }
        return date_i18n( 'j M Y', strtotime( $date ) );
    }

    /**
     * Create SEO friendly string
     *
     * @see Seo_Slug::encode()
     *
     * @param string $string_field query string.
     */
    public static function seo_url( string $string_field ): string {
        return Seo_Slug::encode( $string_field );
    }
    /**
     * Reverses SEO friendly string
     *
     * @see Seo_Slug::decode()
     *
     * @param string $string_field query string.
     */
    public static function un_seo_url( string $string_field ): string {
        return Seo_Slug::decode( $string_field );
    }

}
