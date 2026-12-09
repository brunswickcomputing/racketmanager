<?php
declare( strict_types=1 );
/**
 * Event_Repository class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Repositories
 */

namespace Racketmanager\Repositories;

use Racketmanager\Domain\Competition\Event_Factory;
use Racketmanager\Domain\DTO\Competition\Event_Details_DTO;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Repositories\Support\Query_Builder;
use Throwable;

/**
 * Class to implement the Event repository
 */
class Event_Repository implements Event_Repository_Interface {
    private ?object $wpdb;
    private ?string $table_name = null;
    private ?Competition_Repository_Interface $competition_repository;

    /**
     * Initialises the repository with an optional database connection and competition repository.
     *
     * @param object|null                           $db Optional database connection object.
     * @param Competition_Repository_Interface|null $competition_repository Optional competition repository instance.
     *
     * @return void
     */
    public function __construct( ?object $db = null, ?Competition_Repository_Interface $competition_repository = null ) {
        $this->wpdb                   = $db ?? ( $GLOBALS['wpdb'] ?? null );
        $this->competition_repository = $competition_repository;
        if ( $this->wpdb ) {
            $this->table_name = $this->table( 'racketmanager_events' );
        }
    }

    /**
     * Resolve the competition an event row belongs to.
     *
     * @param object $row Database row.
     *
     * @return Competition|null
     */
    private function resolve_competition( object $row ): ?Competition {
        $competition_id = (int) ( $row->competition_id ?? 0 );
        if ( $competition_id <= 0 ) {
            return null;
        }
        return $this->competition_repository?->find_by_id( $competition_id );
    }

    /**
     * Build an Event from a database row, including its competition and league count.
     *
     * @param object $row Database row.
     *
     * @return Event
     */
    private function hydrate_event( object $row ): Event {
        $event = Event_Factory::from_object( $row, $this->resolve_competition( $row ) );
        $event->set_league_count( $this->count_leagues( $event->id ) );

        return $event;
    }

    /**
     * Builds a database table name using the configured database prefix.
     *
     * @param string $suffix Table name suffix to append to the database prefix.
     *
     * @return string Fully prefixed database table name.
     */
    private function table( string $suffix ): string {
        $prefix = isset( $this->wpdb->prefix ) ? (string) $this->wpdb->prefix : 'wp_';
        return $prefix . $suffix;
    }

    /**
     * Retrieves the database table name used for leagues.
     *
     * @return string League table name.
     */
    private function get_leagues_table(): string {
        if ( isset( $this->wpdb->racketmanager ) && is_string( $this->wpdb->racketmanager ) && '' !== $this->wpdb->racketmanager ) {
            return $this->wpdb->racketmanager;
        }
        return $this->table( 'racketmanager_leagues' );
    }

    /**
     * Saves an event entity to the database.
     *
     * @param object $entity Event entity to insert or update.
     *
     * @return bool|int Inserted record ID on successful insert, true on successful update, or false on failure.
     */
    public function save( object $entity ): bool|int {
        if ( ! $this->wpdb ) {
            return false;
        }
        /** @var Event $entity */
        if ( empty( $entity->get_id() ) ) {
            $inserted = $this->wpdb->insert(
                $this->table_name,
                array(
                    'name'           => $entity->get_name(),
                    'settings'       => wp_json_encode( $entity->get_settings() ),
                    // Persist seasons as JSON.
                    'seasons'        => $entity->get_seasons_json(),
                    'type'           => $entity->get_type(),
                    'num_sets'       => $entity->get_num_sets(),
                    'num_rubbers'    => $entity->get_num_rubbers(),
                    'competition_id' => $entity->get_competition_id(),
                ),
                array(
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%d',
                    '%d',
                    '%d',
                )
            );
            if ( $inserted ) {
                $entity->set_id( $this->wpdb->insert_id );
                return $this->wpdb->insert_id;
            }
            return false;
        } else {
            $updated = $this->wpdb->update(
                $this->table_name,
                array(
                    'name'           => $entity->get_name(),
                    'settings'       => wp_json_encode( $entity->get_settings() ),
                    // Persist seasons as JSON.
                    'seasons'        => $entity->get_seasons_json(),
                    'type'           => $entity->get_type(),
                    'num_sets'       => $entity->get_num_sets(),
                    'num_rubbers'    => $entity->get_num_rubbers(),
                    'competition_id' => $entity->get_competition_id(),
                ), // Data to update.
                array(
                    'id' => $entity->get_id(),
                ), // Where clause.
                array(
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%d',
                    '%d',
                    '%d',
                ),
                array(
                    '%d',
                ) // Where format.
            ) !== false;
            if ( $updated ) {
                wp_cache_delete( $entity->get_id(), 'events' );
                if ( $entity->get_name() ) {
                    wp_cache_delete( $entity->get_name(), 'events' );
                }
            }
            return $updated;
        }
    }

    /**
     * Finds an event by its ID or name.
     *
     * @param mixed $id Event ID or name to search for.
     *
     * @return Event|null Event instance when found, or null when no matching event exists.
     */
    public function find_by_id( $id ): ?Event {
        if ( empty( $id ) ) {
            return null;
        }
        $event = wp_cache_get( $id, 'events' );

        if ( ! $event && $this->wpdb ) {
            if ( is_numeric( $id ) ) {
                $search = '`id` = %d';
            } else {
                $search = '`name` = %s';
            }
            $row = $this->wpdb->get_row(
                $this->wpdb->prepare(
                    "SELECT `name`, `id`, `num_sets`, `num_rubbers`, `type`, `settings`, `seasons`, `competition_id` FROM $this->table_name WHERE $search LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
                    $id
                )
            );

            if ( ! $row ) {
                return null;
            }
            $event = $this->hydrate_event( $row );

            wp_cache_set( $event->id, $event, 'events' );
        }

        return $event ?: null;
    }

    /**
     * Finds an event by its name.
     *
     * @param string $name Event name to search for.
     *
     * @return Event|null Event instance when found, or null if no matching event exists.
     */
    public function find_by_name( string $name ): ?Event {
        if ( '' === $name ) {
            return null;
        }
        $event = wp_cache_get( $name, 'events' );
        if ( $event instanceof Event ) {
            return $event;
        }
        if ( ! $this->wpdb ) {
            return null;
        }
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT `name`, `id`, `num_sets`, `num_rubbers`, `type`, `settings`, `seasons`, `competition_id` FROM $this->table_name WHERE `name` = %s LIMIT 1",
                $name
            )
        );
        if ( ! $row ) {
            return null;
        }
        $event = $this->hydrate_event( $row );
        wp_cache_set( $event->id, $event, 'events' );
        return $event;
    }

    /**
     * Retrieves events matching the provided query arguments.
     *
     * @param array $args Optional query arguments, including offset, limit, competition_type, entry_type, name, season, reverse_rubbers, and orderby.
     *
     * @return array Array of matching event objects, or an empty array when none are found.
     */
    public function find_all( array $args = [] ): array {
        if ( ! $this->wpdb ) {
            return [];
        }

        $defaults         = [
            'offset'           => 0,
            'limit'            => 99999999,
            'competition_type' => false,
            'entry_type'       => false,
            'name'             => false,
            'season'           => false,
            'reverse_rubbers'  => false,
            'orderby'          => [ 'name' => 'ASC' ],
        ];
        $args             = array_merge( $defaults, $args );
        $offset           = (int) $args['offset'];
        $limit            = (int) $args['limit'];
        $competition_type = $args['competition_type'];
        $entry_type       = $args['entry_type'];
        $name             = $args['name'];
        $season           = $args['season'];
        $reverse_rubbers  = $args['reverse_rubbers'];
        $orderby          = (array) $args['orderby'];

        $search_terms = [];
        if ( $name ) {
            $escaped_name   = method_exists( $this->wpdb, 'esc_like' ) ? $this->wpdb->esc_like( stripslashes( (string) $name ) ) : addcslashes( stripslashes( (string) $name ), '_%\\' );
            $name_like      = $escaped_name . '%';
            $search_terms[] = $this->wpdb->prepare( '`name` like %s', $name_like );
        }
        $competitions_table = $this->table( 'racketmanager_competitions' );
        if ( $competition_type ) {
            $search_terms[] = $this->wpdb->prepare( "`competition_id` in (select `id` from $competitions_table WHERE `type` = %s)", $competition_type );
        }
        switch ( $entry_type ) {
            case 'team':
                $search_terms[] = "`competition_id` in (select `id` from $competitions_table WHERE `type` in ( 'league', 'cup' ) )";
                break;
            case 'player':
            case 'individual':
                $search_terms[] = "`competition_id` in (select `id` from $competitions_table WHERE `type` = 'tournament' )";
                break;
            default:
                break;
        }

        $search = Query_Builder::search_string( $search_terms, true );
        $order  = Query_Builder::order_by_string( $orderby );

        $sql = $this->wpdb->prepare(
            "SELECT `name`, `id`, `num_sets`, `num_rubbers`, `type`, `settings`, `seasons`, `competition_id` FROM $this->table_name $search $order LIMIT %d, %d",
            $offset,
            $limit
        );

        $results = wp_cache_get( md5( $sql ), 'events' );
        if ( ! $results ) {
            $results = $this->wpdb->get_results( $sql );
            wp_cache_set( md5( $sql ), $results, 'events' );
        }

        if ( empty( $results ) ) {
            return [];
        }

        $events = [];
        foreach ( $results as $row ) {
            $event = $this->find_by_id( (int) $row->id ) ?? $this->hydrate_event( $row );
            if ( ! $event ) {
                continue;
            }

            if ( $season && empty( $event->get_season_by_name( $season ) ) ) {
                continue;
            }

            if ( $reverse_rubbers && ! empty( $event->reverse_rubbers ) ) {
                continue;
            }

            $events[] = $event;
        }

        return $events;
    }

    /**
     * Finds events associated with the specified competition ID.
     *
     * @param int $competition_id Competition ID used to retrieve matching events.
     *
     * @return array List of hydrated event objects, or an empty array if none are found.
     */
    public function find_by_competition_id( int $competition_id ): array {
        $events = wp_cache_get( md5( (string) $competition_id ), 'events' );
        if ( ! $events && $this->wpdb ) {
            $results = $this->wpdb->get_results(
                $this->wpdb->prepare(
                    "SELECT * FROM $this->table_name WHERE `competition_id` = %d ORDER BY `name`",
                    $competition_id
                )
            );
            $events  = array_map(
                function ( $row ) {
                    return $this->hydrate_event( $row );
                },
                $results ?: []
            );
            wp_cache_set( md5( (string) $competition_id ), $events, 'events' );
        }
        return $events ?: [];
    }

    /**
     * Deletes an event by its identifier and clears related cached entries when successful.
     *
     * @param int $id Event identifier to delete.
     *
     * @return bool True if the delete operation succeeds, false otherwise.
     */
    public function delete( int $id ): bool {
        if ( ! $this->wpdb ) {
            return false;
        }
        $existing = wp_cache_get( $id, 'events' );
        if ( method_exists( $this->wpdb, 'delete' ) ) {
            $deleted = $this->wpdb->delete( $this->table_name, array( 'id' => $id ), array( '%d' ) ) !== false;
        } else {
            $deleted = $this->wpdb->query(
                $this->wpdb->prepare(
                    "DELETE FROM $this->table_name WHERE `id` = %d",
                    $id
                )
            ) !== false;
        }
        if ( $deleted ) {
            wp_cache_delete( $id, 'events' );
            if ( $existing instanceof Event && ! empty( $existing->name ) ) {
                wp_cache_delete( $existing->name, 'events' );
            }
        }
        return $deleted;
    }

    /**
     * Finds events for a competition and includes related league, team, club, and active player counts.
     *
     * @param int      $competition_id Competition identifier.
     * @param int      $season Season used to filter league teams, matches, and player activity.
     * @param int|null $min_fixtures Minimum number of rubber player records required for a player to be counted as active.
     *
     * @return Event_Details_DTO[] List of event detail data transfer objects with aggregate counts.
     */
    public function find_events_by_competition_with_counts( int $competition_id, int $season, ?int $min_fixtures = 1 ): array {
        if ( ! $this->wpdb ) {
            return [];
        }
        $events_table         = $this->table_name;
        $leagues_table        = $this->get_leagues_table();
        $league_teams_table   = $this->table( 'racketmanager_league_teams' );
        $teams_table          = $this->table( 'racketmanager_teams' );
        $rubber_players_table = $this->table( 'racketmanager_rubber_players' );
        $rubbers_table        = $this->table( 'racketmanager_rubbers' );
        $matches_table        = $this->table( 'racketmanager_matches' );

        $player_activity_subquery = $this->wpdb->prepare(
            "SELECT l.event_id, rp.player_id FROM $rubber_players_table rp INNER JOIN $rubbers_table r ON rp.rubber_id = r.id INNER JOIN $matches_table f ON r.match_id = f.id AND f.season = %d INNER JOIN $leagues_table l ON f.league_id = l.id GROUP BY l.event_id, rp.player_id HAVING COUNT(rp.id) >= %d",
            $season,
            $min_fixtures
        );

        $query = $this->wpdb->prepare(
            "SELECT e.id as event_id, e.name as event_name, e.type as format, e.settings as settings, COUNT(DISTINCT l.id) as num_leagues, COUNT(DISTINCT lte.team_id) as num_teams, COUNT(DISTINCT t.club_id) as num_clubs, COUNT(DISTINCT active_players.player_id) as num_players FROM `$events_table` e LEFT JOIN `$leagues_table` l ON e.id = l.event_id LEFT JOIN `$league_teams_table` lte ON l.id = lte.league_id AND lte.season = %d LEFT JOIN `$teams_table` t ON lte.team_id = t.id LEFT JOIN ($player_activity_subquery) AS active_players ON e.id = active_players.event_id WHERE e.competition_id = %d GROUP BY e.id, e.name, e.type ORDER BY e.name",
            $season,
            $competition_id
        );

        $results = $this->wpdb->get_results( $query );

        return array_map(
            function ( $row ) {
                return new Event_Details_DTO( $row );
            },
            $results ?: []
        );
    }

    /**
     * Inserts an event record into the events table.
     *
     * @param object $event Event object containing the name, competition ID, number of rubbers, number of sets, and type.
     *
     * @return int Inserted event ID, or 0 if the database connection is unavailable.
     */
    public function insert_event( object $event ): int {
        if ( ! $this->wpdb ) {
            return 0;
        }
        $settings = array();
        $this->wpdb->query(
            $this->wpdb->prepare(
                "INSERT INTO $this->table_name (`name`, `competition_id`, `num_rubbers`, `num_sets`, `type`, `settings`) VALUES (%s, %d, %d, %d, %s, %s)",
                $event->name,
                $event->competition_id,
                $event->num_rubbers,
                $event->num_sets,
                $event->type,
                wp_json_encode( $settings )
            )
        );
        return (int) $this->wpdb->insert_id;
    }

    /**
     * Updates the name of an event and clears related cache entries.
     *
     * @param int    $id Event ID.
     * @param string $name New event name.
     *
     * @return bool True if the update succeeds, false otherwise.
     */
    public function update_name( int $id, string $name ): bool {
        if ( ! $this->wpdb ) {
            return false;
        }
        $existing = wp_cache_get( $id, 'events' );
        $result   = $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE $this->table_name SET `name` = %s WHERE `id` = %d",
                $name,
                $id
            )
        );
        if ( false !== $result ) {
            wp_cache_delete( $id, 'events' );
            wp_cache_delete( $name, 'events' );
            if ( $existing instanceof Event && ! empty( $existing->name ) ) {
                wp_cache_delete( $existing->name, 'events' );
            }
            return true;
        }
        return false;
    }

    /**
     * Updates an event's settings, rules, and type.
     *
     * @param int      $id Event ID.
     * @param array    $settings Event settings to store.
     * @param int|null $num_rubbers Number of rubbers, or null if not set.
     * @param int|null $num_sets Number of sets, or null if not set.
     * @param string   $type Event type.
     *
     * @return bool True if the update succeeds, false otherwise.
     */
    public function update_settings_and_rules( int $id, array $settings, ?int $num_rubbers, ?int $num_sets, string $type ): bool {
        if ( ! $this->wpdb ) {
            return false;
        }
        $result = $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE $this->table_name SET `settings` = %s, `num_rubbers` = %d, `num_sets` = %d, `type` = %s WHERE `id` = %d",
                wp_json_encode( $settings ),
                $num_rubbers,
                $num_sets,
                $type,
                $id
            )
        );
        if ( false !== $result ) {
            wp_cache_delete( $id, 'events' );
            return true;
        }
        return false;
    }

    /**
     * Counts the leagues associated with a specific event.
     *
     * @param int $event_id Event identifier.
     *
     * @return int Number of leagues associated with the event.
     */
    public function count_leagues( int $event_id ): int {
        if ( ! $this->wpdb ) {
            return 0;
        }
        $leagues_table = $this->get_leagues_table();
        $sql           = $this->wpdb->prepare(
            "SELECT COUNT(ID) FROM $leagues_table WHERE `event_id` = %d",
            $event_id
        );
        $cache_key     = md5( $sql );
        $cache_value   = wp_cache_get( $cache_key, 'leagues' );
        if ( false !== $cache_value ) {
            return (int) $cache_value;
        }
        $cache_value = (int) $this->wpdb->get_var( $sql );
        wp_cache_set( $cache_key, $cache_value, 'leagues' );
        return $cache_value;
    }

    /**
     * Queries leagues for an event using the supplied filters and pagination options.
     *
     * Reads from and writes query results to the WordPress object cache when returning league rows.
     *
     * @param int                                                                                                                     $event_id Event identifier to query leagues for.
     * @param array{offset?: int, limit?: int, orderby?: array<string, string>, consolation?: bool, count?: bool, season?: int|false} $args Optional query arguments.
     *
     * @return array<int, object>|int List of league result objects, or the matching league count when count mode is enabled.
     *
     * @throws Throwable If query building, database access, or cache operations throw an exception.
     */
    public function query_leagues( int $event_id, array $args = [] ): array|int {
        if ( ! $this->wpdb ) {
            return $args['count'] ?? false ? 0 : [];
        }
        $defaults    = array(
            'offset'      => 0,
            'limit'       => 99999999,
            'orderby'     => array( 'title' => 'ASC' ),
            'consolation' => false,
            'count'       => false,
            'season'      => false,
        );
        $args        = array_merge( $defaults, $args );
        $offset      = $args['offset'];
        $limit       = $args['limit'];
        $orderby     = $args['orderby'];
        $consolation = $args['consolation'];
        $count       = $args['count'];
        $season      = $args['season'];

        $leagues_table      = $this->get_leagues_table();
        $league_teams_table = $this->table( 'racketmanager_league_teams' );

        $search_terms   = array();
        $search_terms[] = $this->wpdb->prepare( '`event_id` = %d', $event_id );
        if ( $consolation ) {
            $search_terms[] = "`settings` LIKE '%\"is_consolation\";b:1;%'";
        }
        if ( $season ) {
            $search_terms[] = $this->wpdb->prepare( "`id` IN (SELECT DISTINCT `league_id` FROM $league_teams_table t, $leagues_table l WHERE t.`league_id` = l.`id` AND `season` = %d AND `event_id` = %d)", intval( $season ), $event_id );
        }
        $search = Query_Builder::search_string( $search_terms, true );
        if ( $count ) {
            $sql = "SELECT COUNT(*) FROM $leagues_table $search ";
            return (int) $this->wpdb->get_var( $sql );
        }
        $order   = Query_Builder::order_by_string( $orderby );
        $sql     = $this->wpdb->prepare(
            "SELECT `title`, `id`, `settings`, `event_id` FROM $leagues_table $search $order LIMIT %d, %d",
            intval( $offset ),
            intval( $limit )
        );
        $leagues = wp_cache_get( md5( $sql ), 'leagues' );
        if ( ! $leagues ) {
            $leagues = $this->wpdb->get_results( $sql );
            wp_cache_set( md5( $sql ), $leagues, 'leagues' );
        }

        return $leagues ?: [];
    }

    /**
     * Retrieves player statistics for an event using optional season, club, league, system, and player filters.
     *
     * @param int   $event_id Event identifier used to limit statistics to leagues within the event.
     * @param array $args Filter arguments for narrowing the player statistics query.
     *
     * @return array Array of player statistics objects, each including related matchday statistics, or an empty array when unavailable.
     */
    public function get_player_stats( int $event_id, array $args ): array {
        if ( ! $this->wpdb ) {
            return [];
        }
        $defaults  = array(
            'season'    => false,
            'club'      => false,
            'league_id' => false,
            'system'    => false,
            'player'    => false,
        );
        $args      = array_merge( $defaults, $args );
        $season    = $args['season'];
        $club      = $args['club'];
        $league_id = $args['league_id'];
        $system    = $args['system'];
        $player    = $args['player'];

        $leagues_table        = $this->get_leagues_table();
        $teams_table          = $this->table( 'racketmanager_teams' );
        $rubbers_table        = $this->table( 'racketmanager_rubbers' );
        $rubber_players_table = $this->table( 'racketmanager_rubber_players' );
        $matches_table        = $this->table( 'racketmanager_matches' );
        $club_players_table   = $this->table( 'racketmanager_club_players' );
        $users_table          = $this->wpdb->users ?? $this->table( 'users' );

        $sql1            = "SELECT p.ID AS `player_id`, p.`display_name` AS `fullname`, ro.`id` AS `roster_id`, ro.`club_id` FROM $club_players_table AS ro, $users_table AS p WHERE ro.`player_id` = p.`ID`";
        $sql2            = "FROM $teams_table AS t, $rubbers_table AS r, $rubber_players_table AS rp, $matches_table AS m, $club_players_table AS ro WHERE r.`winner_id` != 0 AND r.`id` = rp.`rubber_id` AND ((rp.`player_team` = 'home' AND rp.`club_player_id` = ro.`id` AND m.`home_team` = t.`id`) OR (rp.`player_team` = 'away' AND rp.`club_player_id` = ro.`id` AND m.`away_team` = t.`id`)) AND ro.`club_id` = t.`club_id` AND r.`match_id` = m.`id` ";
        $search_terms2   = array();
        $search_terms2[] = $this->wpdb->prepare( "m.`league_id` IN (SELECT `id` FROM $leagues_table WHERE `event_id` = %d)", $event_id );

        if ( $season ) {
            $search_terms2[] = $this->wpdb->prepare( 'm.`season` = %s', wp_strip_all_tags( $season ) );
        }
        if ( $league_id ) {
            $search_terms2[] = $this->wpdb->prepare( 'm.`league_id` = %d', intval( $league_id ) );
        }
        if ( $club ) {
            $search_terms2[] = $this->wpdb->prepare( 'ro.`club_id` = %d', intval( $club ) );
        }
        if ( $player ) {
            $search_terms2[] = $this->wpdb->prepare( 'ro.`id` = %d', $player );
        }
        if ( ! $system ) {
            $search_terms2[] = 'ro.`system_record` IS NULL';
        }

        $order       = '`club_id`, `fullname` ';
        $search_2    = Query_Builder::search_string( $search_terms2 );
        $sql2        = $sql2 . $search_2;
        $sql         = $sql1 . ' AND ro.`id` in (SELECT ro.id ' . $sql2 . ')';
        $sql        .= " ORDER BY $order";
        $playerstats = wp_cache_get( md5( $sql ), 'playerstats' );
        if ( ! $playerstats ) {
            $playerstats = $this->wpdb->get_results( $sql );
            wp_cache_set( md5( $sql ), $playerstats, 'playerstats' );
        }

        if ( ! is_array( $playerstats ) ) {
            return [];
        }

        foreach ( $playerstats as $i => $playerstat ) {
            $sql3  = 'SELECT t.`id` AS team_id, t.`title` AS team_title, m.`season`, m.`match_day`, m.`home_team`, m.`away_team`, m.`winner_id` AS match_winner, m.`home_points`, m.`away_points`, m.`loser_id` AS match_loser, r.`rubber_number`, r.`winner_id` AS rubber_winner, r.`loser_id` AS rubber_loser, r.`custom`, m.`final` as `final_round`';
            $sql4  = $this->wpdb->prepare( 'ro.`ID` = %d', $playerstat->roster_id );
            $sql3 .= $sql2 . ' AND ' . $sql4;
            $sql3 .= ' ORDER BY m.`season`, m.`match_day`';

            $sql   = $sql3;
            $stats = wp_cache_get( md5( $sql ), 'playerstats' );
            if ( ! $stats ) {
                $stats = $this->wpdb->get_results( $sql );
                wp_cache_set( md5( $sql ), $stats, 'playerstats' );
            }

            if ( is_array( $stats ) ) {
                foreach ( $stats as $s => $stat ) {
                    $stat->custom = \Racketmanager\Domain\Shared\Json_Column::unslash( \Racketmanager\Domain\Shared\Json_Column::decode_array( $stat->custom ) );
                    $stats[ $s ]  = $stat;
                }
            } else {
                $stats = [];
            }

            $playerstat->matchdays = $stats;
            $playerstats[ $i ]     = (object) (array) $playerstat;
        }

        return $playerstats;
    }

    /**
     * Retrieves team information for an event and season, optionally filtered and ordered by the provided arguments.
     *
     * @param int         $event_id Event identifier used to find related leagues.
     * @param string|null $season Season identifier to filter league teams.
     * @param array       $args Optional query arguments, including league_id, rank, home, club, and orderby.
     *
     * @return array List of team information records, or an empty array when no results are found.
     */
    public function get_teams_info( int $event_id, ?string $season, array $args = [] ): array {
        if ( ! $this->wpdb || empty( $season ) ) {
            return [];
        }
        $defaults  = array(
            'league_id' => false,
            'rank'      => false,
            'home'      => false,
            'club'      => false,
            'orderby'   => array(
                'rank'  => 'ASC',
                'title' => 'ASC',
            ),
        );
        $args      = array_merge( $defaults, $args );
        $league_id = $args['league_id'];
        $rank      = $args['rank'];
        $orderby   = $args['orderby'];
        $home      = $args['home'];
        $club      = $args['club'];

        $leagues_table      = $this->get_leagues_table();
        $teams_table        = $this->table( 'racketmanager_teams' );
        $league_teams_table = $this->table( 'racketmanager_league_teams' );

        $search_terms = array();
        if ( $league_id ) {
            if ( 'any' === $league_id ) {
                $search_terms[] = "A.`league_id` != ''";
            } else {
                $search_terms[] = $this->wpdb->prepare( 'A.`league_id` = %d', intval( $league_id ) );
            }
        }
        if ( $club ) {
            $search_terms[] = $this->wpdb->prepare( '`club_id` = %d', intval( $club ) );
        }
        if ( $rank ) {
            $search_terms[] = $this->wpdb->prepare( 'A.`rank` = %s', $rank );
        }
        if ( $home ) {
            $search_terms[] = 'B.`home` = 1';
        }

        $search = Query_Builder::search_string( $search_terms );
        $order  = Query_Builder::order_by_string( $orderby );
        $sql    = "SELECT DISTINCT B.`id`, B.`title`, A.`captain`, B.`club_id`, B.`stadium`, B.`home`, B.`roster`, B.`profile`, A.`group`, A.`match_day`, A.`match_time` FROM $teams_table B, $league_teams_table A WHERE B.id = A.team_id AND A.league_id in (select `id` from $leagues_table WHERE `event_id` = " . $event_id . ') AND A.season = ' . $this->wpdb->prepare( '%s', $season ) . " $search $order";

        $teams = wp_cache_get( md5( $sql ), 'teams' );
        if ( ! $teams ) {
            $teams = $this->wpdb->get_results( $sql );
            wp_cache_set( md5( $sql ), $teams, 'teams' );
        }

        return $teams ?: [];
    }

    /**
     * Retrieves team information for a specific event, team, and season.
     *
     * @param int         $event_id Event identifier used to limit the league lookup.
     * @param int         $team_id Team identifier.
     * @param string|null $season Season identifier.
     *
     * @return object|null Team information containing captain, match day, and match time, or null when unavailable.
     */
    public function get_team_info( int $event_id, int $team_id, ?string $season ): ?object {
        if ( ! $this->wpdb || empty( $season ) ) {
            return null;
        }
        $leagues_table      = $this->get_leagues_table();
        $league_teams_table = $this->table( 'racketmanager_league_teams' );

        $sql = $this->wpdb->prepare(
            "SELECT TBL.`captain`, TBL.`match_day`, TBL.`match_time` FROM $league_teams_table TBL WHERE TBL.`team_id` = %d AND TBL.`season` = %s AND TBL.`league_id` IN (SELECT `id` FROM $leagues_table WHERE `event_id` = %d) LIMIT 1",
            $team_id,
            $season,
            $event_id
        );

        $team = wp_cache_get( md5( $sql ), 'team' );
        if ( ! $team ) {
            $team = $this->wpdb->get_row( $sql );
            wp_cache_set( md5( $sql ), $team, 'team' );
        }

        return $team ?: null;
    }

    /**
     * Retrieves the stored settings for the specified record.
     *
     * @param int $id Record identifier.
     *
     * @return array Settings array, or an empty array if no settings are found or the database is unavailable.
     */
    public function get_settings( int $id ): array {
        if ( ! $this->wpdb ) {
            return [];
        }
        $result = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT `settings` FROM $this->table_name WHERE `id` = %d",
                $id
            )
        );
        return $result ? \Racketmanager\Domain\Shared\Json_Column::decode_array( $result->settings ) : [];
    }

    /**
     * Queries constitution records for an event, optionally filtered by season, previous season, club, and pagination.
     *
     * @param int   $event_id Event identifier used to restrict the constitution query.
     * @param array $args Optional query arguments.
     *
     * @return array|int List of constitution result objects, an empty array when no results are found, or the matching record count when count is requested.
     */
    public function query_constitution( int $event_id, array $args = [] ): array|int {
        if ( ! $this->wpdb ) {
            return $args['count'] ?? false ? 0 : [];
        }
        $defaults  = array(
            'offset'    => 0,
            'limit'     => 99999999,
            'season'    => false,
            'oldseason' => false,
            'club'      => false,
            'count'     => false,
        );
        $args      = array_merge( $defaults, $args );
        $offset    = $args['offset'];
        $limit     = $args['limit'];
        $season    = $args['season'];
        $oldseason = $args['oldseason'];
        $club      = $args['club'];
        $count     = $args['count'];

        $leagues_table      = $this->get_leagues_table();
        $teams_table        = $this->table( 'racketmanager_teams' );
        $league_teams_table = $this->table( 'racketmanager_league_teams' );

        $search_terms   = array();
        $search_terms[] = $this->wpdb->prepare( '`event_id` = %d', $event_id );

        if ( $season ) {
            $search_terms[] = $this->wpdb->prepare( 't1.`season` = %s', $season );
        }

        if ( ! $oldseason ) {
            $oldseason = $season;
        }

        if ( $club ) {
            $search_terms[] = $this->wpdb->prepare( 't2.`club_id` = %d', intval( $club ) );
        }

        $search = Query_Builder::search_string( $search_terms );
        if ( $count ) {
            $sql = 'SELECT COUNT(*)';
        } else {
            $sql = 'SELECT `l`.`title` AS `league_name`, `l`.`title` AS `league_title`, l.`id` AS `league_id`, ot.`league_id` AS old_league_id, t2.`id` AS `team_id`, t1.`id` AS `table_id`, `t2`.`title`,`t1`.`rank`,`ot`.`rank` AS old_rank, l.`id`, ot.`points_plus`, ot.`add_points`, t1.`status`, t1.`profile`, t1.`rating`';
        }
        $sql .= " FROM $leagues_table l, $teams_table t2, $league_teams_table t1 LEFT OUTER JOIN $league_teams_table ot ON `ot`.`season` = %s and `ot`.`team_id` = `t1`.`team_id` and ot.league_id in (select id from $leagues_table ol where ol.`event_id` = %d) WHERE t1.`team_id` = t2.`id` AND l.`id` = t1.`league_id` $search ";
        $sql  = $this->wpdb->prepare(
            $sql,
            $oldseason,
            $event_id
        );

        if ( $count ) {
            return (int) $this->wpdb->get_var( $sql );
        }
        $sql = $this->wpdb->prepare(
            $sql . ' ORDER BY l.`title` ASC, t1.`rank` ASC LIMIT %d, %d',
            intval( $offset ),
            intval( $limit )
        );

        $constitutions = wp_cache_get( md5( $sql ), 'constitution' );
        if ( ! $constitutions ) {
            $constitutions = $this->wpdb->get_results( $sql );
            wp_cache_set( md5( $sql ), $constitutions, 'constitution' );
        }

        return $constitutions ?: [];
    }

    /**
     * Queries constitutions for a specified event using the provided arguments.
     *
     * @param int   $event_id Event identifier.
     * @param array $args Optional query arguments.
     *
     * @return array|int List of matching constitutions or an integer result, depending on the query arguments.
     */
    public function query_constitutions( int $event_id, array $args = [] ): array|int {
        return $this->query_constitution( $event_id, $args );
    }

    /**
     * Builds a constitution list for an event using optional filtering and pagination arguments.
     *
     * @param int   $event_id Event identifier used to retrieve constitution entries.
     * @param array $args Optional query arguments, including offset, limit, season, and club filters.
     *
     * @return array Constitution records matching the requested criteria, or an empty array when unavailable.
     */
    public function build_constitution( int $event_id, array $args = [] ): array {
        if ( ! $this->wpdb ) {
            return [];
        }
        $defaults = array(
            'offset' => 0,
            'limit'  => 99999999,
            'season' => false,
            'club'   => false,
        );
        $args     = array_merge( $defaults, $args );
        $offset   = $args['offset'];
        $limit    = $args['limit'];
        $season   = $args['season'];
        $club     = $args['club'];

        $leagues_table      = $this->get_leagues_table();
        $teams_table        = $this->table( 'racketmanager_teams' );
        $league_teams_table = $this->table( 'racketmanager_league_teams' );

        $search_terms   = array();
        $search_terms[] = $this->wpdb->prepare( '`event_id` = %d', $event_id );

        if ( $season ) {
            $search_terms[] = $this->wpdb->prepare( '`season` = %s', $season );
        }

        if ( $club ) {
            $search_terms[] = $this->wpdb->prepare( 't2.`club_id` = %d', intval( $club ) );
        }

        $search        = Query_Builder::search_string( $search_terms );
        $sql           = $this->wpdb->prepare(
            "SELECT `l`.`title` AS `old_league_name`, `l`.`title` AS `old_league_title`, l.`id` AS `old_league_id`, t2.`id` AS `team_id`, t1.`id` AS `table_id`, `t2`.`title`,`t1`.`rank` AS old_rank, l.`id`, t1.`points_plus`, t1.`add_points`, t1.`status`, t1.`profile`, t1.captain, t1.match_day, t1.match_time FROM $leagues_table l, $league_teams_table t1, $teams_table t2 WHERE t1.`team_id` = t2.`id` AND l.`id` = t1.`league_id` $search ORDER BY l.`title` ASC, t1.`rank` ASC LIMIT %d, %d",
            intval( $offset ),
            intval( $limit )
        );
        $constitutions = wp_cache_get( md5( $sql ), 'constitution' );
        if ( ! $constitutions ) {
            $constitutions = $this->wpdb->get_results( $sql );
            wp_cache_set( md5( $sql ), $constitutions, 'constitution' );
        }

        return $constitutions ?: [];
    }

    /**
     * Queries clubs associated with an event, optionally filtering and returning a count.
     *
     * @param int   $event_id Event identifier used to find associated clubs.
     * @param array $args Optional query arguments.
     *
     * @return array|int List of matching club records with team counts, or the number of matching clubs when count is requested.
     */
    public function query_clubs( int $event_id, array $args = [] ): array|int {
        if ( ! $this->wpdb ) {
            return $args['count'] ?? false ? 0 : [];
        }
        $defaults = array(
            'offset' => 0,
            'limit'  => 99999999,
            'season' => false,
            'status' => false,
            'count'  => false,
            'name'   => false,
        );
        $args     = array_merge( $defaults, $args );
        $offset   = $args['offset'];
        $limit    = $args['limit'];
        $season   = $args['season'];
        $status   = $args['status'];
        $count    = $args['count'];
        $name     = $args['name'];

        $leagues_table      = $this->get_leagues_table();
        $teams_table        = $this->table( 'racketmanager_teams' );
        $league_teams_table = $this->table( 'racketmanager_league_teams' );
        $clubs_table        = $this->table( 'racketmanager_clubs' );

        $search_terms   = array();
        $search_terms[] = $this->wpdb->prepare( '`event_id` = %d', $event_id );
        if ( $season ) {
            $search_terms[] = $this->wpdb->prepare( 't1.`season` = %s', $season );
        }
        if ( $status ) {
            $search_terms[] = $this->wpdb->prepare( 't1.`profile` = %d', intval( $status ) );
        }
        if ( $name ) {
            $search_terms[] = $this->wpdb->prepare( 't2.`title` like %s', '%' . $name . '%' );
        }

        $search = Query_Builder::search_string( $search_terms );
        if ( $count ) {
            $sql = 'SELECT COUNT(DISTINCT(c.`id`))';
        } else {
            $sql = 'SELECT t2.`club_id`, count(t2.`id`) as `team_count`';
        }
        $sql .= " FROM $leagues_table l, $teams_table t2, $league_teams_table t1, $clubs_table c WHERE t1.`team_id` = t2.`id` AND l.`id` = t1.`league_id` AND t2.`club_id` = c.`id`" . $search;

        if ( $count ) {
            return (int) $this->wpdb->get_var( $sql );
        } else {
            $sql .= ' GROUP BY t2.`club_id`';
        }
        $sql = $this->wpdb->prepare(
            $sql . ' ORDER BY c.`name` ASC LIMIT %d, %d',
            intval( $offset ),
            intval( $limit )
        );

        $event_clubs = wp_cache_get( md5( $sql ), 'event_clubs' );
        if ( ! $event_clubs ) {
            $event_clubs = $this->wpdb->get_results( $sql );
            wp_cache_set( md5( $sql ), $event_clubs, 'event_clubs' );
        }

        return $event_clubs ?: [];
    }

    /**
     * Queries teams associated with an event using optional filters, ordering, pagination, or count mode.
     *
     * @param int   $event_id Event ID to query teams for.
     * @param array $args {Optional query arguments.
     *
     * @return array|int Array of matching team records, or the matching team count when count mode is enabled.
     */
    public function query_teams( int $event_id, array $args = [] ): array|int {
        if ( ! $this->wpdb ) {
            return $args['count'] ?? false ? 0 : [];
        }
        $defaults = array(
            'offset'  => 0,
            'limit'   => 99999999,
            'season'  => false,
            'orderby' => array(
                'league_name' => 'ASC',
                'name'        => 'ASC',
            ),
            'club'    => false,
            'league'  => false,
            'status'  => false,
            'count'   => false,
            'name'    => false,
            'player'  => false,
            'partner' => false,
        );
        $args     = array_merge( $defaults, $args );
        $offset   = $args['offset'];
        $limit    = $args['limit'];
        $season   = $args['season'];
        $orderby  = $args['orderby'];
        $club     = $args['club'];
        $league   = $args['league'];
        $status   = $args['status'];
        $count    = $args['count'];
        $name     = $args['name'];
        $player   = $args['player'];
        $partner  = $args['partner'];

        if ( is_array( $orderby ) ) {
            $normalized_orderby = array();
            foreach ( $orderby as $key => $direction ) {
                if ( 'league_title' === $key ) {
                    $normalized_orderby['league_name'] = $direction;
                } else {
                    $normalized_orderby[ $key ] = $direction;
                }
            }
            $orderby = $normalized_orderby;
        }

        $leagues_table      = $this->get_leagues_table();
        $teams_table        = $this->table( 'racketmanager_teams' );
        $league_teams_table = $this->table( 'racketmanager_league_teams' );
        $team_players_table = $this->table( 'racketmanager_team_players' );

        $search_terms   = array();
        $search_terms[] = $this->wpdb->prepare( '`event_id` = %d', $event_id );

        if ( $season ) {
            $search_terms[] = $this->wpdb->prepare( 't1.`season` = %s', $season );
        }
        if ( $club ) {
            $search_terms[] = $this->wpdb->prepare( 't2.`club_id` = %d', intval( $club ) );
        }
        if ( $league ) {
            $search_terms[] = $this->wpdb->prepare( 'l.`id` = %d', intval( $league ) );
        }
        if ( $status ) {
            $search_terms[] = $this->wpdb->prepare( 't1.`profile` = %d', intval( $status ) );
        }
        if ( $name ) {
            $search_terms[] = $this->wpdb->prepare( 't2.`title` like %s', '%' . $name . '%' );
        }
        if ( $player ) {
            $search_terms[] = $this->wpdb->prepare( "t2.`id` IN (SELECT `team_id` FROM $team_players_table WHERE `player_id` = %d )", $player );
        }
        if ( $partner ) {
            $search_terms[] = $this->wpdb->prepare( "t2.`id` IN (SELECT `team_id` FROM $team_players_table WHERE `player_id` = %d )", $partner );
        }
        $search = Query_Builder::search_string( $search_terms );
        if ( $count ) {
            $sql = 'SELECT COUNT(distinct(`team_id`))';
        } else {
            $sql = 'SELECT `l`.`title` AS `league_name`, `l`.`title` AS `league_title`, l.`id` AS `league_id`, t2.`id` AS `team_id`, t1.`id` AS `table_id`, `t2`.`title` as `name`,`t1`.`rank`, l.`id`, t1.`status`, t1.`profile`, t1.`group`, t2.`roster`, t2.`club_id`, t2.`team_type` AS `team_type`, t1.`rating`';
        }
        $sql .= " FROM $leagues_table l, $teams_table t2, $league_teams_table t1 WHERE t1.`team_id` = t2.`id` AND l.`id` = t1.`league_id` " . $search;

        if ( $count ) {
            $event_teams = wp_cache_get( md5( $sql ), 'event_teams' );
            if ( ! $event_teams ) {
                $event_teams = $this->wpdb->get_var( $sql );
                wp_cache_set( md5( $sql ), $event_teams, 'event_teams' );
            }
            return (int) $event_teams;
        }
        $sql        .= Query_Builder::order_by_string( $orderby );
        $sql         = $this->wpdb->prepare(
            $sql . ' LIMIT %d, %d',
            intval( $offset ),
            intval( $limit )
        );
        $event_teams = wp_cache_get( md5( $sql ), 'event_teams' );
        if ( ! $event_teams ) {
            $event_teams = $this->wpdb->get_results( $sql );
            wp_cache_set( md5( $sql ), $event_teams, 'event_teams' );
        }

        return $event_teams ?: [];
    }

    /**
     * Queries distinct player IDs for an event from player entries or rubber participation records.
     *
     * @param int   $event_id Event identifier used to restrict the player query.
     * @param bool  $is_player_entry Whether to query registered team player entries instead of rubber player records.
     * @param array $args Optional query arguments for filtering, ordering, pagination, and count mode.
     *
     * @return array|int Array of player result objects, an empty array when no results are found, or the player count when count mode is enabled.
     */
    public function query_players( int $event_id, bool $is_player_entry, array $args = [] ): array|int {
        if ( ! $this->wpdb ) {
            return $args['count'] ?? false ? 0 : [];
        }
        $defaults = array(
            'offset'  => 0,
            'limit'   => 99999999,
            'season'  => false,
            'orderby' => array(),
            'club'    => false,
            'team'    => false,
            'count'   => false,
            'stats'   => false,
        );
        $args     = array_merge( $defaults, $args );
        $offset   = $args['offset'];
        $limit    = $args['limit'];
        $season   = $args['season'];
        $orderby  = $args['orderby'];
        $club     = $args['club'];
        $team     = $args['team'];
        $count    = $args['count'];

        $leagues_table        = $this->get_leagues_table();
        $teams_table          = $this->table( 'racketmanager_teams' );
        $league_teams_table   = $this->table( 'racketmanager_league_teams' );
        $team_players_table   = $this->table( 'racketmanager_team_players' );
        $rubber_players_table = $this->table( 'racketmanager_rubber_players' );
        $rubbers_table        = $this->table( 'racketmanager_rubbers' );
        $matches_table        = $this->table( 'racketmanager_matches' );

        if ( $count ) {
            $sql = 'SELECT COUNT(distinct(`player_id`))';
        } else {
            $sql = 'SELECT DISTINCT `player_id`';
        }
        if ( $is_player_entry ) {
            $sql .= " FROM $team_players_table tp, $league_teams_table t, $leagues_table l WHERE tp.`team_id` = t.`team_id` AND t.`league_id` = l.`id` AND l.`event_id` = %d";
        } else {
            $sql .= " FROM $rubber_players_table rp, $rubbers_table r, $matches_table m WHERE rp.`rubber_id` = r.`id` AND r.`match_id` = m.`id` AND m.`league_id` IN (SELECT `id` FROM $leagues_table WHERE `event_id` = %d)";
        }
        $search_terms  = array();
        $search_args   = array();
        $search_args[] = $event_id;

        if ( $season ) {
            $search_terms[] = '`season` = %s';
            $search_args[]  = $season;
        }
        if ( $team ) {
            if ( $is_player_entry ) {
                $search_terms[] = 'tp.`team_id` = %d';
                $search_args[]  = $team;
            } else {
                $search_terms[] = '(( `home_team` = %d AND `player_team` = %s) OR (`away_team` = %d AND `player_team` = %s))';
                $search_args[]  = $team;
                $search_args[]  = 'home';
                $search_args[]  = $team;
                $search_args[]  = 'away';
            }
        }
        if ( $club ) {
            $search_terms[] = "(( `home_team` in (SELECT `id` FROM $teams_table WHERE `club_id` = %d) AND `player_team` = %s) OR (`away_team` in (SELECT `id` FROM $teams_table WHERE `club_id` = %d) AND `player_team` = %s))";
            $search_args[]  = $club;
            $search_args[]  = 'home';
            $search_args[]  = $club;
            $search_args[]  = 'away';
        }
        $search = Query_Builder::search_string( $search_terms );
        $order  = Query_Builder::order_by_string( $orderby );
        $sql   .= $search;
        if ( $count ) {
            $sql         = $this->wpdb->prepare(
                $sql,
                $search_args
            );
            $num_players = wp_cache_get( md5( $sql ), 'event_rubber_players' );
            if ( ! $num_players ) {
                $num_players = $this->wpdb->get_var( $sql );
                wp_cache_set( md5( $sql ), $num_players, 'event_rubber_players' );
            }
            return (int) $num_players;
        }
        $sql .= $order;
        if ( intval( $limit > 0 ) ) {
            $sql          .= ' LIMIT %d, %d';
            $search_args[] = $offset;
            $search_args[] = $limit;
        }
        $sql     = $this->wpdb->prepare(
            $sql,
            $search_args
        );
        $players = wp_cache_get( md5( $sql ), 'event_rubber_players' );
        if ( ! $players ) {
            $players = $this->wpdb->get_results( $sql );
            wp_cache_set( md5( $sql ), $players, 'event_rubber_players' );
        }

        return $players ?: [];
    }

    /**
     * Marks league teams for a club as withdrawn for the specified event and season.
     *
     * @param int       $event_id Event identifier used to find matching leagues.
     * @param string    $season Season identifier for the league team records.
     * @param int       $club Club identifier used to find matching teams.
     * @param false|int $team Optional team identifier to restrict the update to a single team.
     *
     * @return bool True if the update query completed successfully, false otherwise.
     */
    public function mark_teams_withdrawn( int $event_id, string $season, int $club, false|int $team = false ): bool {
        if ( ! $this->wpdb ) {
            return false;
        }
        $leagues_table      = $this->get_leagues_table();
        $teams_table        = $this->table( 'racketmanager_teams' );
        $league_teams_table = $this->table( 'racketmanager_league_teams' );

        $search_terms = array();
        if ( $team ) {
            $search_terms[] = $this->wpdb->prepare( '`team_id` = %d', $team );
        }
        $search = Query_Builder::search_string( $search_terms );
        $result = $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE $league_teams_table SET `profile` = 3, `status` = 'W' WHERE `league_id` IN (select `id` FROM $leagues_table WHERE `event_id` = %d) AND `season` = %s AND `team_id` IN (SELECT `id` FROM $teams_table WHERE `club_id` = %d) $search ",
                $event_id,
                $season,
                $club
            )
        );
        return false !== $result;
    }

    /**
     * Marks a team as entered for all leagues in an event for the specified season.
     *
     * @param int    $event_id Event identifier used to find related leagues.
     * @param int    $team Team identifier to mark as entered.
     * @param string $season Season identifier for the league team records.
     *
     * @return bool True if the update query completes successfully, false otherwise.
     */
    public function mark_teams_entered( int $event_id, int $team, string $season ): bool {
        if ( ! $this->wpdb ) {
            return false;
        }
        $leagues_table      = $this->get_leagues_table();
        $league_teams_table = $this->table( 'racketmanager_league_teams' );

        $result = $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE $league_teams_table SET `profile` = 1 WHERE `league_id` IN (select `id` FROM $leagues_table WHERE `event_id` = %d) AND `season` = %s AND `team_id` = %d",
                $event_id,
                $season,
                $team
            )
        );
        return false !== $result;
    }

    /**
     * Queries matches for an event using optional filters and can return either matching records or a count.
     *
     * @param int   $event_id Event identifier used to limit matches to leagues within the event.
     * @param array $match_args Optional query arguments, including leagueId, season, final, orderby, confirmed, player, match_date, time, timeOffset, history, club, league_name, team_id, team_name, home_team, away_team, match_day, home_club, count, confirmationPending, resultPending, status, and pending.
     *
     * @return array|int Array of matching match records, an empty array when no database connection is available for record queries, or an integer count when count mode is requested.
     */
    public function query_matches( int $event_id, array $match_args = [] ): array|int {
        if ( ! $this->wpdb ) {
            return $match_args['count'] ?? false ? 0 : [];
        }
        $defaults             = array(
            'leagueId'            => false,
            'season'              => false,
            'final'               => false,
            'orderby'             => array(
                'league_id' => 'ASC',
                'id'        => 'ASC',
            ),
            'confirmed'           => false,
            'player'              => false,
            'match_date'          => false,
            'time'                => false,
            'timeOffset'          => false,
            'history'             => false,
            'club'                => false,
            'league_name'         => false,
            'team_id'             => false,
            'team_name'           => false,
            'home_team'           => false,
            'away_team'           => false,
            'match_day'           => false,
            'home_club'           => false,
            'count'               => false,
            'confirmationPending' => false,
            'resultPending'       => false,
            'status'              => false,
            'pending'             => false,
        );
        $match_args           = array_merge( $defaults, $match_args );
        $league_id            = $match_args['leagueId'];
        $season               = $match_args['season'];
        $final                = $match_args['final'];
        $orderby              = $match_args['orderby'];
        $confirmed            = $match_args['confirmed'];
        $player               = $match_args['player'];
        $match_date           = $match_args['match_date'];
        $time                 = $match_args['time'];
        $time_offset          = $match_args['timeOffset'];
        $history              = $match_args['history'];
        $club                 = $match_args['club'];
        $league_name          = $match_args['league_name'];
        $team_id              = $match_args['team_id'];
        $team_name            = $match_args['team_name'];
        $home_team            = $match_args['home_team'];
        $home_club            = $match_args['home_club'];
        $away_team            = $match_args['away_team'];
        $match_day            = $match_args['match_day'];
        $count                = $match_args['count'];
        $confirmation_pending = $match_args['confirmationPending'];
        $result_pending       = $match_args['resultPending'];
        $status               = $match_args['status'];
        $pending              = $match_args['pending'];

        $leagues_table        = $this->get_leagues_table();
        $teams_table          = $this->table( 'racketmanager_teams' );
        $rubbers_table        = $this->table( 'racketmanager_rubbers' );
        $rubber_players_table = $this->table( 'racketmanager_rubber_players' );
        $matches_table        = $this->table( 'racketmanager_matches' );

        $search_terms   = array();
        $sql_from       = " FROM $matches_table AS m, $leagues_table AS l, $rubbers_table AS r ";
        $sql            = ' WHERE m.`league_id` = l.`id` AND m.`id` = r.`match_id`';
        $search_terms[] = $this->wpdb->prepare( ' l.`event_id` = %d ', $event_id );
        if ( $count ) {
            $sql_fields = 'SELECT COUNT( distinct m.id ) AS count';
        } else {
            $sql_fields = "SELECT DISTINCT m.`final` AS final_round, m.`group`, `home_team`, `away_team`, DATE_FORMAT(m.`date`, '%Y-%m-%d %H:%i') AS date, DATE_FORMAT(m.`date`, '%e') AS day, DATE_FORMAT(m.`date`, '%c') AS month, DATE_FORMAT(m.`date`, '%Y') AS year, DATE_FORMAT(m.`date`, '%H') AS `hour`, DATE_FORMAT(m.`date`, '%i') AS `minutes`, `match_day`, `location`, l.`id` AS `league_id`, m.`home_points`, m.`away_points`, m.`winner_id`, m.`loser_id`, m.`post_id`, `season`, m.`id` AS `id`, m.`custom`, `confirmed`, `home_captain`, `away_captain`, `comments`, `updated`, m.`status`";
        }

        if ( $match_date ) {
            $search_terms[] = $this->wpdb->prepare( 'DATEDIFF( %s, `date`) = 0', htmlspecialchars( wp_strip_all_tags( $match_date ) ) );
        }
        if ( $league_id ) {
            $search_terms[] = $this->wpdb->prepare( '`league_id`  = %d', $league_id );
        }
        if ( $league_name ) {
            $search_terms[] = $this->wpdb->prepare( "`league_id` in ( select `id` from $leagues_table WHERE `title` = %s ) ", $league_name );
        }
        if ( $season ) {
            $search_terms[] = $this->wpdb->prepare( '`season`  = %s', $season );
        }
        if ( $final ) {
            $search_terms[] = $this->wpdb->prepare( '`final`  = %s', $final );
        }
        if ( $time_offset ) {
            $time_offset = intval( $time_offset ) . ':00:00';
        } else {
            $time_offset = '00:00:00';
        }
        if ( $status ) {
            $search_terms[] = $this->wpdb->prepare( '`confirmed` = %s', $status );
        }
        if ( $confirmed ) {
            $search_terms[] = "`confirmed` in ('P','A','C') ";
            if ( $time_offset ) {
                $search_terms[] = $this->wpdb->prepare( 'ADDTIME(`updated`, %s) <= NOW()', $time_offset );
            }
        }
        if ( $player ) {
            $sql_from      .= ", $rubber_players_table AS rp";
            $search_terms[] = 'r.`id` = rp.`rubber_id`';
            $search_terms[] = $this->wpdb->prepare( 'rp.`player_id` = %d', $player );
        }
        if ( $confirmation_pending ) {
            $confirmation_pending = intval( $confirmation_pending ) . ':00:00';
            $sql_fields          .= ",ADDTIME(`updated`,'" . $confirmation_pending . "') as confirmation_overdue_date, TIME_FORMAT(TIMEDIFF(now(),ADDTIME(`updated`,'" . $confirmation_pending . "')), '%H')/24 as overdue_time";
        }
        if ( $result_pending ) {
            $result_pending = intval( $result_pending ) . ':00:00';
            $sql_fields    .= ",ADDTIME(`date`,'" . $result_pending . "') as result_overdue_date, TIME_FORMAT(TIMEDIFF(now(),ADDTIME(`date`,'" . $result_pending . "')), '%H')/24 as overdue_time";
        }

        // get only finished matches with score for time 'latest'.
        if ( 'latest' === $time ) {
            $search_terms[] = "(m.`home_points` != '' OR m.`away_points` != '')";
        } elseif ( 'outstanding' === $time ) {
            $search_terms[] = $this->wpdb->prepare( 'ADDTIME(m.`date`, %s) <= NOW() AND m.`winner_id` = 0 AND `confirmed` IS NULL', $time_offset );
        } elseif ( 'next' === $time ) {
            $search_terms[] = 'TIMESTAMPDIFF(MINUTE, NOW(), m.`date`) >= 0';
        }
        // get only updated matches in specified period for history.
        if ( $history ) {
            $search_terms[] = $this->wpdb->prepare( '`updated` >= NOW() - INTERVAL %s DAY', $history );
        }

        if ( $club ) {
            $search_terms[] = $this->wpdb->prepare( "(`home_team` IN (SELECT `id` FROM $teams_table WHERE `club_id` = %d) OR `away_team` IN (SELECT `id` FROM $teams_table WHERE `club_id` = %d))", $club, $club );
        }
        if ( $home_club ) {
            $search_terms[] = $this->wpdb->prepare( "`home_team` IN (SELECT `id` FROM $teams_table WHERE `club_id` = %d)", $home_club );
        }
        if ( ! empty( $home_team ) ) {
            $search_terms[] = $this->wpdb->prepare( '`home_team` = %s', $home_team );
        }
        if ( ! empty( $away_team ) ) {
            $search_terms[] = $this->wpdb->prepare( '`away_team` = %s', $away_team );
        }
        if ( ! empty( $team_id ) ) {
            $search_terms[] = $this->wpdb->prepare( '(`home_team` = %d OR `away_team` = %d)', $team_id, $team_id );
        }
        if ( ! empty( $team_name ) ) {
            $team_name_search = '%' . $this->wpdb->esc_like( $team_name ) . '%';
            $search_terms[]   = $this->wpdb->prepare( "(`home_team` IN (SELECT `id` FROM $teams_table WHERE `title` LIKE %s) OR `away_team` IN (SELECT `id` FROM $teams_table WHERE `title` LIKE %s))", $team_name_search, $team_name_search );
        }
        if ( $match_day && intval( $match_day ) > 0 ) {
            $search_terms[] = $this->wpdb->prepare( '`match_day` = %s', $match_day );
        }
        if ( $pending ) {
            $search_terms[] = 'm.`winner_id` = 0';
        }
        $search = Query_Builder::search_string( $search_terms );
        $sql    = $sql_fields . $sql_from . $sql . $search;
        if ( $count ) {
            return (int) $this->wpdb->get_var( $sql );
        }
        $sql    .= Query_Builder::order_by_string( $orderby );
        $matches = $this->wpdb->get_results( $sql );
        if ( empty( $matches ) || ! is_array( $matches ) ) {
            $matches = [];
        }

        foreach ( $matches as $match ) {
            if ( isset( $match->id ) ) {
                $match->id = (int) $match->id;
            }
        }

        return $matches;
    }

    /**
     * Counts matches for an event in a given season, optionally including only completed matches.
     *
     * @param int    $event_id Event identifier.
     * @param string $season Season identifier.
     * @param bool   $completed_only Optional. Whether to count only completed matches. Default false.
     *
     * @return int Number of matching matches.
     */
    public function count_by_event_season( int $event_id, string $season, bool $completed_only = false ): int {
        if ( ! $this->wpdb ) {
            return 0;
        }
        $leagues_table = $this->get_leagues_table();
        $matches_table = $this->table( 'racketmanager_matches' );

        $sql = "SELECT COUNT( distinct m.id ) FROM $matches_table AS m, $leagues_table AS l WHERE m.`league_id` = l.`id` AND l.`event_id` = %d AND m.`season` = %s";
        if ( $completed_only ) {
            $sql .= " AND (m.`home_points` != '' OR m.`away_points` != '')";
        }

        return (int) $this->wpdb->get_var(
            $this->wpdb->prepare( $sql, $event_id, $season )
        );
    }

    /**
     * Updates the seasons data for an event and clears its cache entry on success.
     *
     * @param int   $id Event ID.
     * @param array $seasons Seasons data to store.
     *
     * @return bool True if the seasons data was updated successfully, false otherwise.
     */
    public function update_seasons( int $id, array $seasons ): bool {
        if ( ! $this->wpdb ) {
            return false;
        }
        $seasons_json = wp_json_encode( $seasons );
        $result       = $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE $this->table_name SET `seasons` = %s WHERE `id` = %d",
                $seasons_json,
                $id
            )
        );
        if ( false !== $result ) {
            wp_cache_delete( $id, 'events' );
            return true;
        }
        return false;
    }

    /**
     * Deletes all league team records for a specific league and season.
     *
     * @param int    $league_id League identifier.
     * @param string $season Season value used to match league team records.
     *
     * @return bool True if the delete query succeeds, false if the database connection is unavailable or the query fails.
     */
    public function delete_league_teams_for_season( int $league_id, string $season ): bool {
        if ( ! $this->wpdb ) {
            return false;
        }
        $league_teams_table = $this->table( 'racketmanager_league_teams' );
        $result             = $this->wpdb->query(
            $this->wpdb->prepare(
                "DELETE FROM $league_teams_table WHERE `league_id` = %d AND `season` = %s",
                $league_id,
                $season
            )
        );
        return false !== $result;
    }
}
