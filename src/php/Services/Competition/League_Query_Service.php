<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Competition;

use Closure;
use InvalidArgumentException;
use LogicException;
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\League\Ports\League_Team_Query_Interface;
use Racketmanager\Application\League\Ports\League_View_State_Interface;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\League_Team;
use Racketmanager\Domain\Tournament\Championship_Settings;
use Racketmanager\Infrastructure\Wordpress\Request\Competition_Request;
use Racketmanager\Application\League\DTOs\League_View_State;
use Racketmanager\Domain\Ports\Fixture_Lookup_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Status_Lookup;
use Racketmanager\Domain\Team\Team_Naming;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;
use Racketmanager\Services\Championship_Factory;
use stdClass;
use Throwable;
use function __;
use function add_query_arg;
use function is_admin;
use function number_format_i18n;
use function paginate_links;
use function sprintf;

/**
 * Provides read-oriented league query operations and coordinates the repositories
 * required to retrieve and hydrate league-related domain objects.
 *
 * The service owns the primary league repository and accepts optional repository
 * collaborators for fixtures, rubbers, teams, league teams, clubs, and players.
 * Optional collaborators may be provided eagerly or as closures for lazy
 * initialisation. Repository accessors resolve lazy collaborators and validate
 * that required dependencies are available before use.
 *
 * Query methods normalise request arguments, delegate persistence concerns to
 * repositories, and enrich returned records with the associated domain data
 * needed by league-facing workflows.
 */
class League_Query_Service implements League_Match_Query_Interface, League_Team_Query_Interface, League_View_State_Interface {
    private League_Repository_Interface $league_repository;
    private Fixture_Repository_Interface|Closure|null $fixture_repository;
    private Rubber_Repository_Interface|Closure|null $rubber_repository;
    private Team_Repository_Interface|Closure|null $team_repository;
    private League_Team_Repository_Interface|Closure|null $league_team_repository;
    private Club_Repository_Interface|Closure|null $club_repository;
    private Player_Repository_Interface|Closure|null $player_repository;

    /**
     * Initialise the service with the repositories required for league operations.
     *
     * Optional repositories may be provided directly, deferred through a closure, or
     * left null when the related operation is not needed.
     *
     * @param League_Repository_Interface                   $league_repository League repository used for primary league access.
     * @param Fixture_Repository_Interface|Closure|null     $fixture_repository Optional fixture repository or lazy resolver.
     * @param Rubber_Repository_Interface|Closure|null      $rubber_repository Optional rubber repository or lazy resolver.
     * @param Team_Repository_Interface|Closure|null        $team_repository Optional team repository or lazy resolver.
     * @param League_Team_Repository_Interface|Closure|null $league_team_repository Optional league-team repository or lazy resolver.
     * @param Club_Repository_Interface|Closure|null        $club_repository Optional club repository or lazy resolver.
     * @param Player_Repository_Interface|Closure|null      $player_repository Optional player repository or lazy resolver.
     * @param Fixture_Lookup_Interface|Closure|null         $fixture_lookup Optional fixture lookup or lazy resolver.
     *
     * @return void
     */
    public function __construct(
        League_Repository_Interface $league_repository,
        Fixture_Repository_Interface|Closure|null $fixture_repository = null,
        Rubber_Repository_Interface|Closure|null $rubber_repository = null,
        Team_Repository_Interface|Closure|null $team_repository = null,
        League_Team_Repository_Interface|Closure|null $league_team_repository = null,
        Club_Repository_Interface|Closure|null $club_repository = null,
        Player_Repository_Interface|Closure|null $player_repository = null,
        private Fixture_Lookup_Interface|Closure|null $fixture_lookup = null
    ) {
        $this->league_repository      = $league_repository;
        $this->fixture_repository     = $fixture_repository;
        $this->rubber_repository      = $rubber_repository;
        $this->team_repository        = $team_repository;
        $this->league_team_repository = $league_team_repository;
        $this->club_repository        = $club_repository;
        $this->player_repository      = $player_repository;
    }

    /**
     * Get the league repository instance.
     *
     * @return League_Repository_Interface League repository used for league data access.
     */
    public function get_league_repository(): League_Repository_Interface {
        return $this->league_repository;
    }

    /**
     * Retrieves the fixture lookup used to read fixtures with their relations attached.
     *
     * @return Fixture_Lookup_Interface Fixture lookup.
     * @throws LogicException When no fixture lookup is configured.
     */
    private function get_fixture_lookup(): Fixture_Lookup_Interface {
        if ( $this->fixture_lookup instanceof Closure ) {
            $this->fixture_lookup = ( $this->fixture_lookup )();
        }
        if ( ! $this->fixture_lookup instanceof Fixture_Lookup_Interface ) {
            throw new LogicException( 'Fixture_Lookup_Interface is required by League_Query_Service for team relations.' );
        }
        return $this->fixture_lookup;
    }

    /**
     * Get the configured fixture repository.
     *
     * Lazily resolves the repository when it was provided as a closure and ensures
     * the resolved value implements the required fixture repository interface.
     *
     * @return Fixture_Repository_Interface The configured fixture repository.
     *
     * @throws LogicException When a valid fixture repository has not been configured.
     */
    public function get_fixture_repository(): Fixture_Repository_Interface {
        if ( $this->fixture_repository instanceof Closure ) {
            $this->fixture_repository = ( $this->fixture_repository )();
        }
        if ( ! $this->fixture_repository instanceof Fixture_Repository_Interface ) {
            throw new LogicException( 'Fixture_Repository_Interface is required by League_Query_Service but was not configured.' );
        }
        return $this->fixture_repository;
    }

    /**
     * Get the configured rubber repository, resolving a lazy factory when needed.
     *
     * @return Rubber_Repository_Interface The configured rubber repository instance.
     *
     * @throws LogicException If the configured value cannot provide a rubber repository.
     */
    public function get_rubber_repository(): Rubber_Repository_Interface {
        if ( $this->rubber_repository instanceof Closure ) {
            $this->rubber_repository = ( $this->rubber_repository )();
        }
        if ( ! $this->rubber_repository instanceof Rubber_Repository_Interface ) {
            throw new LogicException( 'Rubber_Repository_Interface is required by League_Query_Service but was not configured.' );
        }
        return $this->rubber_repository;
    }

    /**
     * Get the configured team repository, resolving it from a lazy factory when needed.
     *
     * @return Team_Repository_Interface The configured team repository instance.
     *
     * @throws LogicException If the team repository is not configured or does not implement the required interface.
     */
    public function get_team_repository(): Team_Repository_Interface {
        if ( $this->team_repository instanceof Closure ) {
            $this->team_repository = ( $this->team_repository )();
        }
        if ( ! $this->team_repository instanceof Team_Repository_Interface ) {
            throw new LogicException( 'Team_Repository_Interface is required by League_Query_Service but was not configured.' );
        }
        return $this->team_repository;
    }

    /**
     * Get the configured league team repository, resolving it if it was provided lazily.
     *
     * @return League_Team_Repository_Interface League team repository instance.
     *
     * @throws LogicException If the league team repository is not configured or does not implement the required interface.
     */
    public function get_league_team_repository(): League_Team_Repository_Interface {
        if ( $this->league_team_repository instanceof Closure ) {
            $this->league_team_repository = ( $this->league_team_repository )();
        }
        if ( ! $this->league_team_repository instanceof League_Team_Repository_Interface ) {
            throw new LogicException( 'League_Team_Repository_Interface is required by League_Query_Service but was not configured.' );
        }
        return $this->league_team_repository;
    }

    /**
     * Get the configured club repository, resolving a deferred factory when needed.
     *
     * @return Club_Repository_Interface The configured club repository.
     *
     * @throws LogicException If no valid club repository has been configured.
     */
    public function get_club_repository(): Club_Repository_Interface {
        if ( $this->club_repository instanceof Closure ) {
            $this->club_repository = ( $this->club_repository )();
        }
        if ( ! $this->club_repository instanceof Club_Repository_Interface ) {
            throw new LogicException( 'Club_Repository_Interface is required by League_Query_Service but was not configured.' );
        }
        return $this->club_repository;
    }

    /**
     * Get the configured player repository, resolving a lazy factory when needed.
     *
     * @return Player_Repository_Interface The player repository instance.
     *
     * @throws LogicException If the configured repository does not implement Player_Repository_Interface.
     */
    public function get_player_repository(): Player_Repository_Interface {
        if ( $this->player_repository instanceof Closure ) {
            $this->player_repository = ( $this->player_repository )();
        }
        if ( ! $this->player_repository instanceof Player_Repository_Interface ) {
            throw new LogicException( 'Player_Repository_Interface is required by League_Query_Service but was not configured.' );
        }
        return $this->player_repository;
    }

    /**
     * Get league teams, querying the repository and hydrating team objects.
     *
     * @param object $league League object.
     * @param array  $query_args Query arguments.
     *
     * @return array|int Database results
     * @throws InvalidArgumentException Missing league team repository.
     */
    public function get_league_teams( object $league, array $query_args = array() ): array|int {
        if ( ! $league instanceof League || empty( $league->id ) ) {
            return ( $query_args['count'] ?? false ) ? 0 : array();
        }

        $league_team_repository = $this->optional_league_team_repository();
        $old_query_args         = $league->get_team_query_args();
        $success                = false;

        try {
            // set query args.
            foreach ( $query_args as $key => $value ) {
                $league->set_team_query_arg( $key, $value );
            }
            $team_query_args  = $league->get_team_query_args();
            $reset_query_args = $team_query_args['reset_query_args'] ?? false;
            $count            = $team_query_args['count'] ?? false;

            $repo_args = $team_query_args;
            $season    = $repo_args['season'] ?? '';
            if ( empty( $season ) ) {
                $repo_args['season'] = $league->current_season['name'] ?? '';
            } elseif ( 'any' === $season ) {
                $repo_args['season'] = 'any';
            } elseif ( $league->season_exists( htmlspecialchars( (string) $season ) ) ) {
                $repo_args['season'] = htmlspecialchars( (string) $season );
            } else {
                unset( $repo_args['season'] );
                $repo_args['skip_season_filter'] = true;
            }
            $teams = $this->league_repository->query_league_teams( (int) $league->id, $repo_args, (bool) $count );

            if ( ! $count ) {
                $teams         = is_array( $teams ) ? $teams : array();
                $team_index    = array();
                $current_class = '';
                foreach ( $teams as $i => $team ) {
                    if ( $league_team_repository ) {
                        $team = $league_team_repository->find_by_id( (int) $team->table_id );
                    } elseif ( ! $team instanceof League_Team ) {
                        throw new InvalidArgumentException( 'League_Team_Repository_Interface collaborator is required to hydrate league teams.' );
                    }
                    if ( ! $team ) {
                        continue;
                    }
                    $current_class = ( 'alternate' === $current_class ) ? '' : 'alternate';
                    $row_classes   = array();
                    if ( '' !== $current_class ) {
                        $row_classes[] = $current_class;
                    }
                    $custom = isset( $team->custom ) ? \Racketmanager\Domain\Shared\Json_Column::unslash( \Racketmanager\Domain\Shared\Json_Column::decode_array( $team->custom ) ) : array();
                    $team->set_custom( $custom );
                    $roster = \Racketmanager\Domain\Shared\Json_Column::decode_roster( $team->roster ?? null );
                    $team->set_roster( $roster );
                    $title = htmlspecialchars( stripslashes( $team->title ?? '' ), ENT_QUOTES );
                    $team->set_title( $title );
                    $team->set_class( implode( ' ', $row_classes ) );
                    $team->set_points_formatted(
                        array(
                            'primary'   => sprintf( $league->point_format ?? '%d:%d', $team->points_plus ?? 0, $team->points_minus ?? 0 ),
                            'secondary' => sprintf( $league->point_2_format ?? '%d:%d', $team->points_2_plus ?? 0, $team->points_2_minus ?? 0 ),
                        )
                    );
                    if ( ! empty( $team->players ) && ! empty( $league->event->type ) ) {
                        $type        = substr( $league->event->type, 1, 1 );
                        $team_rating = 0.0;
                        foreach ( $team->players as $player ) {
                            $rating = $player->wtn[ $type ] ?? null;
                            if ( is_numeric( $rating ) ) {
                                $team_rating += (float) $rating;
                            }
                        }
                        $team->set_rating( $team_rating );
                    }

                    $team_index[ $team->id ] = $i;
                    $teams[ $i ]             = $team;
                }

                $league->set_teams( $teams );
                $league->set_team_index( $team_index );

                $league->set_num_teams( $league->num_teams_total );

                $get_details = $query_args['get_details'] ?? ( $team_query_args['get_details'] ?? false );
                if ( $get_details ) {
                    // Team details (match day/time, captain, league status) live on the league_teams row
                    // of the season being queried, so they must be read for that season rather than the
                    // league's current season.
                    $details_season = $repo_args['season'] ?? null;
                    if ( empty( $details_season ) || 'any' === $details_season ) {
                        $details_season = null;
                    }
                    foreach ( $teams as $team ) {
                        if ( isset( $team->id ) ) {
                            $team_dtls = $this->get_team_dtls( $league, (int) $team->id, $details_season );
                            if ( is_object( $team_dtls ) ) {
                                if ( $team instanceof League_Team ) {
                                    $team->set_match_day( $team_dtls->match_day ?? null );
                                    $team->set_match_time( $team_dtls->match_time ?? null );
                                    $team->set_captain_id( isset( $team_dtls->captain_id ) ? (int) $team_dtls->captain_id : null );
                                    $team->set_captain_name( $team_dtls->captain ?? null );
                                    $team->set_contactno( isset( $team_dtls->contactno ) && '' !== $team_dtls->contactno ? (string) $team_dtls->contactno : null );
                                    $team->set_contactemail( isset( $team_dtls->contactemail ) && '' !== $team_dtls->contactemail ? (string) $team_dtls->contactemail : null );
                                    $team->set_league_status( isset( $team_dtls->league_status ) && '' !== $team_dtls->league_status ? (string) $team_dtls->league_status : null );
                                } elseif ( $team instanceof stdClass ) {
                                    $team->match_day     = $team_dtls->match_day ?? null;
                                    $team->match_time    = $team_dtls->match_time ?? null;
                                    $team->captain_id    = isset( $team_dtls->captain_id ) ? (int) $team_dtls->captain_id : null;
                                    $team->captain_name  = $team_dtls->captain ?? null;
                                    $team->contactno     = isset( $team_dtls->contactno ) && '' !== $team_dtls->contactno ? (string) $team_dtls->contactno : null;
                                    $team->contactemail  = isset( $team_dtls->contactemail ) && '' !== $team_dtls->contactemail ? (string) $team_dtls->contactemail : null;
                                    $team->league_status = isset( $team_dtls->league_status ) && '' !== $team_dtls->league_status ? (string) $team_dtls->league_status : null;
                                }
                            }
                        }
                    }
                }
            }

            // reset team query args.
            if ( true === $reset_query_args ) {
                foreach ( $old_query_args as $key => $query_arg ) {
                    $league->set_team_query_arg( $key, $query_arg );
                }

                $league->set_team_query_arg( 'reset_query_args', false );
            }

            $success = true;
            return $teams;
        } finally {
            if ( ! $success ) {
                $league->restore_team_query_args( $old_query_args );
            }
        }
    }

    /**
     * Get detailed team information for a league and season.
     *
     * Resolves the current season when none is provided, handles the special bye
     * team record, normalises team display fields, loads captain and club details,
     * formats points, expands player rosters for player-based teams, and marks
     * withdrawn teams.
     *
     * @param object      $league League instance or compatible object used to retrieve team details.
     * @param int         $team_id Team identifier, or -1 to return the bye team details.
     * @param string|null $season Optional season name. Defaults to the league current season when omitted.
     *
     * @return object|false Team details object when found, or false when no matching team details exist.
     */
    public function get_team_dtls( object $league, int $team_id, ?string $season = null ): object|false {
        if ( ! $league instanceof League ) {
            return $league->get_team_dtls( $team_id, $season );
        }
        if ( empty( $season ) ) {
            $season = $league->current_season['name'] ?? '';
        }
        if ( -1 === $team_id ) {
            $team               = (object) array(
                'id'     => -1,
                'title'  => 'Bye',
                'player' => array(),
            );
            $team->captain      = '';
            $team->contactno    = '';
            $team->contactemail = '';
            $team->club_id      = '';
            $team->stadium      = '';
            $team->roster       = '';
            return $team;
        }

        $league_id = isset( $league->id ) ? (int) $league->id : 0;
        $team      = $league_id > 0 ? $this->league_repository->get_team_details( $league_id, $team_id, (string) $season ) : null;

        if ( ! isset( $team ) || ! $team ) {
            return false;
        }

        if ( str_contains( (string) ( $team->title ?? '' ), '_' ) ) {
            $team_name = Team_Naming::generate_name( $team->title, $this->get_fixture_lookup(), '__' );
            if ( ! empty( $team_name ) ) {
                $team->title = $team_name;
            }
        } else {
            $team->title = htmlspecialchars( stripslashes( (string) ( $team->title ?? '' ) ), ENT_QUOTES );
        }
        $captain_field = $team->captain ?? null;
        $captain       = $this->find_player( $this->optional_player_repository(), $captain_field );
        if ( $captain ) {
            $team->captain_id   = $captain_field;
            $team->captain      = $captain->display_name;
            $team->contactno    = $captain->contactno;
            $team->contactemail = $captain->user_email;
        } else {
            $team->captain_id   = 0;
            $team->captain      = '';
            $team->contactno    = '';
            $team->contactemail = '';
        }
        $club_repository = $this->optional_club_repository();
        if ( ! empty( $team->club_id ) ) {
            $team->club_id = stripslashes( (string) $team->club_id );
            $team->club    = $club_repository?->find_by_id( (int) $team->club_id );
        } else {
            $team->club_id = null;
            $team->club    = null;
        }
        $team->stadium          = isset( $team->stadium ) ? stripslashes( (string) $team->stadium ) : '';
        $team->roster           = \Racketmanager\Domain\Shared\Json_Column::decode_roster( $team->roster ?? null );
        $team->points_formatted = array(
            'primary'   => sprintf( $league->point_format ?? '%d:%d', $team->points_plus ?? 0, $team->points_minus ?? 0 ),
            'secondary' => sprintf( $league->point_2_format ?? '%d:%d', $team->points_2_plus ?? 0, $team->points_2_minus ?? 0 ),
        );
        if ( 'P' === ( $team->team_type ?? '' ) && is_iterable( $team->roster ) ) {
            $player_repo   = $this->optional_player_repository();
            $team->players = array();
            $i             = 1;
            foreach ( $team->roster as $player ) {
                $team_player = $this->find_player( $player_repo, $player );
                if ( $team_player ) {
                    $team->players[ $i ]   = $team_player;
                    $team->player[ $i ]    = $team_player->get_fullname() ?? '';
                    $team->player_id[ $i ] = $player;
                }
                ++$i;
            }
        }
        $team->is_withdrawn = false;
        if ( isset( $team->league_status ) && 'W' === $team->league_status ) {
            $team->is_withdrawn = true;
        }
        return $team;
    }

    /**
     * Get a team associated with a league.
     *
     * Returns the cached league team when available, delegates to the supplied
     * league-like object when it is not a League instance, or loads the team
     * details for the given team ID.
     *
     * @param object $league League instance or compatible object used to retrieve the team.
     * @param int    $team_id Team ID to retrieve from the league.
     *
     * @return object|false Team object when found, or false when no matching team is available.
     */
    public function get_league_team( object $league, int $team_id ): object|false {
        if ( ! $league instanceof League ) {
            return $league->get_league_team( $team_id );
        }
        if ( isset( $league->team_index[ $team_id ] ) && isset( $league->teams[ $league->team_index[ $team_id ] ] ) ) {
            return $league->teams[ $league->team_index[ $team_id ] ];
        }
        return $this->get_team_dtls( $league, $team_id );
    }

    /**
     * Retrieves players for a league using the supplied query arguments.
     *
     * @param object $league League object, or an object that provides its own get_players() method.
     * @param array  $args Optional player query arguments, including offset, limit, season, orderby, club, team, count, and group.
     *
     * @return array|int Array of players or grouped players, or an integer count when count is requested.
     */
    public function get_players( object $league, array $args = array() ): array|int {
        if ( ! $league instanceof League ) {
            return $league->get_players( $args );
        }
        $defaults = array(
            'offset'  => 0,
            'limit'   => 99999999,
            'season'  => false,
            'orderby' => array(),
            'club'    => false,
            'team'    => false,
            'count'   => false,
            'group'   => false,
        );
        $args     = array_merge( $defaults, $args );
        $count    = $args['count'];
        $group    = $args['group'];

        if ( ! $args['season'] ) {
            $args['season'] = $league->current_season['name'] ?? '';
        }

        if ( empty( $league->id ) ) {
            return $count ? 0 : array();
        }

        if ( $count ) {
            return $this->league_repository->query_players( (int) $league->id, $args, true );
        }

        $players           = $this->league_repository->query_players( (int) $league->id, $args );
        $player_repository = $this->optional_player_repository();
        $league_players    = array();
        foreach ( (array) $players as $player ) {
            $player = $this->find_player( $player_repository, $player->player_id ?? null );
            if ( ! $player || $player->system_record ) {
                continue;
            }
            $league_players[] = $player;
        }
        if ( $group ) {
            $grouped_players = array();
            foreach ( $league_players as $player ) {
                $key = strtoupper( substr( $player->get_fullname(), 0, 1 ) );
                if ( false === array_key_exists( $key, $grouped_players ) ) {
                    $grouped_players[ $key ] = array();
                }
                // now just add the row data.
                $grouped_players[ $key ][] = $player;
            }
            $league->set_players( $grouped_players );
        } else {
            $league->set_players( $league_players );
        }

        return $league->players;
    }

    /**
     * Retrieves the rank for a team in a league season.
     *
     * @param object $league League object containing the league ID.
     * @param int    $team_id Team ID to retrieve the rank for.
     * @param string $season Season to retrieve the rank from.
     *
     * @return int|null Team rank, or null if no rank is found.
     */
    public function get_rank( object $league, int $team_id, string $season ): ?int {
        return $this->league_repository->get_rank( (int) $league->id, $season, $team_id );
    }

    /**
     * Retrieves the status for a team in a league season.
     *
     * @param object $league League object containing the league ID.
     * @param int    $team_id Team ID to retrieve the status for.
     * @param string $season Season to retrieve the status from.
     *
     * @return string|null Team status, or null when no status is found.
     */
    public function get_status( object $league, int $team_id, string $season ): ?string {
        return $this->league_repository->get_status( (int) $league->id, $season, $team_id );
    }

    /**
     * Retrieves the number of teams in a league.
     *
     * @param object      $league League object containing the league ID and current season data.
     * @param string|null $status Optional team status filter. When provided, only active teams are counted.
     * @param bool        $latest Optional whether to bypass cached results and retrieve the latest count.
     *
     * @return int Number of teams in the league.
     */
    public function get_num_teams( object $league, ?string $status = null, bool $latest = false ): int {
        $args = array(
            'count'            => true,
            'season'           => $league->current_season['name'] ?? '',
            'reset_query_args' => true,
            'club'             => false,
        );
        if ( $status ) {
            $args['active'] = true;
        }
        if ( $latest ) {
            $args['cache'] = false;
        }
        return (int) $this->league_repository->query_league_teams( (int) $league->id, $args, true );
    }

    /**
     * Resolve the effective page size for matches or teams.
     *
     * @param object $league League entity.
     * @param string $which 'matches' or 'teams'.
     * @return int
     */
    private function get_per_page( object $league, string $which ): int {
        $default = 'teams' === $which ? 10 : 30;
        if ( ! $league instanceof League ) {
            return $default;
        }
        $args  = 'teams' === $which ? $league->get_team_query_args() : $league->get_match_query_args();
        $limit = $args['limit'] ?? $default;

        return ( is_numeric( $limit ) && (int) $limit > 0 ) ? (int) $limit : $default;
    }

    /**
     * Count teams and return the team pagination state.
     *
     * When $total is true only the total count is stored on the league and the state carries no links.
     * Handlers that need team pagination links must use the returned state.
     *
     * @param object $league League entity.
     * @param bool   $total Whether to only count the total teams.
     * @return League_View_State
     */
    public function set_num_teams( object $league, bool $total = false ): League_View_State {
        $requested_page = $this->resolve_requested_page( $league, 'teams' );
        $state          = new League_View_State( num_teams_per_page: $this->get_per_page( $league, 'teams' ) );

        if ( true === $total ) {
            $num_teams_total = (int) $this->league_repository->query_league_teams(
                (int) $league->id,
                array(
                    'count'            => true,
                    'season'           => $league->current_season['name'] ?? '',
                    'reset_query_args' => true,
                    'club'             => false,
                ),
                true
            );
            $league->set_num_teams_total( $num_teams_total );

            return $state->with_teams_pagination( $league->num_teams_total, $requested_page );
        }

        $league->set_num_teams( $league->num_teams_total );

        return $state->with_teams_pagination(
            $league->num_teams,
            $requested_page,
            $this->get_page_links( $league, 'teams', $requested_page )
        );
    }

    /**
     * Count matches and return the match pagination state.
     *
     * @param object $league League entity.
     * @param bool   $total Whether to count all matches without a limit restriction.
     * @return League_View_State
     */
    public function set_num_matches( object $league, bool $total = false ): League_View_State {
        $requested_page                 = $this->resolve_requested_page( $league );
        $match_args                     = array();
        $match_args['count']            = true;
        $match_args['season']           = null;
        $match_args['reset_query_args'] = true;
        if ( true !== $total ) {
            $match_args['limit'] = 0;
        }
        $num_matches = (int) $this->get_matches( $league, $match_args );
        $state       = new League_View_State( num_matches_per_page: $this->get_per_page( $league, 'matches' ) );

        if ( $total ) {
            $league->set_num_matches_total( $num_matches );

            return $state->with_matches_pagination( $num_matches, $requested_page );
        }

        $league->set_num_matches( $num_matches );

        return $state->with_matches_pagination(
            $num_matches,
            $requested_page,
            $this->get_page_links( $league, 'matches', $requested_page )
        );
    }

    /**
     * Gets the crosstable score field for a team against an opponent in a league.
     *
     * Returns a blank placeholder when the team is matched against itself or when no
     * matching fixture is available. When home-and-away mode is enabled, all matching
     * home fixtures are rendered and combined into the returned score string.
     *
     * @param League $league League whose matches and current season settings are used.
     * @param int    $team_id Team identifier for the crosstable row.
     * @param int    $opponent_id Opponent team identifier for the crosstable column.
     *
     * @return string Rendered score field or blank placeholder for the crosstable cell.
     */
    public function get_crosstable_field( League $league, int $team_id, int $opponent_id ): string {
        if ( $team_id === $opponent_id ) {
            return '&nbsp;';
        }
        $matches   = $this->get_matches(
            $league,
            array(
                'home_team'        => $team_id,
                'away_team'        => $opponent_id,
                'match_day'        => -1,
                'limit'            => false,
                'reset_query_args' => true,
            )
        );
        $matches   = is_array( $matches ) ? $matches : ( $matches ? array( $matches ) : array() );
        $home_away = empty( $league->event->current_season['home_away'] ) ? false : $league->event->current_season['home_away'];
        if ( $home_away ) {
            if ( $matches ) {
                $score = '';
                foreach ( $matches as $match ) {
                    $score .= Template_Tag_Dispatcher::render(
                        'score',
                        array(
                            'team'      => $team_id,
                            'opponent'  => $opponent_id,
                            'home_away' => $home_away,
                            'id'        => $match->id,
                        )
                    ) . '<br>';
                }
            } else {
                $score = '&nbsp;';
            }
        } elseif ( $matches ) {
            $match = $matches[0];
            $score = Template_Tag_Dispatcher::render(
                'score',
                array(
                    'team'      => $team_id,
                    'opponent'  => $opponent_id,
                    'home_away' => $home_away,
                    'id'        => $match->id,
                )
            );
        } else {
            $matches = $this->get_matches(
                $league,
                array(
                    'home_team'        => $opponent_id,
                    'away_team'        => $team_id,
                    'match_day'        => -1,
                    'limit'            => false,
                    'reset_query_args' => true,
                )
            );
            $matches = is_array( $matches ) ? $matches : ( $matches ? array( $matches ) : array() );
            if ( $matches ) {
                $match = $matches[0];
                $score = Template_Tag_Dispatcher::render(
                    'score',
                    array(
                        'team'      => $team_id,
                        'opponent'  => $opponent_id,
                        'home_away' => $home_away,
                        'id'        => $match->id,
                    )
                );
            } else {
                $score = '&nbsp;';
            }
        }
        return $score;
    }

    /**
     * Sets the active season for the league object.
     *
     * Resolves the requested season and final when applicable, updates the number of
     * teams for League instances, and initialises championship data when the league
     * is configured for championship mode.
     *
     * @param object       $league League-like object that receives the season value.
     * @param false|string $season Season identifier to set, or false to allow default resolution.
     * @param bool         $force_overwrite Whether to skip requested season resolution and force the provided season value.
     * @param string|null  $final Optional final identifier used when creating championship data.
     *
     * @return void
     */
    public function set_season( object $league, false|string $season = false, bool $force_overwrite = false, ?string $final = null ): void {
        if ( ! $force_overwrite ) {
            $requested_season = $this->resolve_requested_season( $league );
            $season           = false !== $requested_season ? $requested_season : $season;
        }
        if ( null === $final ) {
            $final = $this->resolve_requested_final();
        }
        if ( ! $league instanceof League ) {
            $league->set_season( $season, $force_overwrite );
            return;
        }
        $league->set_season( $season, $force_overwrite );
        $this->set_num_teams( $league, true );
        if ( 'championship' === ( $league->mode ?? '' ) ) {
            $settings_data = isset( $league->settings ) ? (array) $league->settings : array();
            $settings      = Championship_Settings::from_array( $settings_data );
            $factory       = new Championship_Factory( $this->league_repository, $this );
            $league->set_championship( $factory->create( $league, $settings, $final ) );
        }
    }

    /**
     * Sets the active match day for a league, resolving requested, relative, or numeric match day values.
     *
     * @param object           $league League object, or an object that provides its own set_match_day() method.
     * @param false|string|int $match_day Optional match day value, numeric match day, or relative value such as last, next, current, or latest.
     *
     * @return void
     */
    public function set_match_day( object $league, false|string|int $match_day = false ): void {
        $requested_match_day = $this->resolve_requested_match_day( $league );
        $match_day           = false !== $requested_match_day ? $requested_match_day : $match_day;
        if ( ! $league instanceof League ) {
            $league->set_match_day( $match_day );
            return;
        }
        if ( in_array( $match_day, array( 'last', 'next', 'current', 'latest' ), true ) ) {
            $type      = 'latest' === $match_day ? 'current' : $match_day;
            $match_day = $this->league_repository->get_match_day(
                (int) ( $league->id ?? 0 ),
                (string) ( $league->current_season['name'] ?? '' ),
                $type
            ) ?? 1;
        }
        $resolved_match_day = is_numeric( $match_day ) && 0 !== (int) $match_day ? (int) $match_day : 1;
        $league->set_match_day( $resolved_match_day );
    }

    /**
     * Resolves the requested season for the specified league.
     *
     * @param object $league League object containing the league identifier used to resolve the requested season.
     *
     * @return false|string Requested season name or identifier, or false when no season is available.
     */
    public function resolve_requested_season( object $league ): false|string {
        return Competition_Request::season( (int) ( $league->id ?? 0 ), true ) ?? false;
    }

    /**
     * Resolves the final round requested for the current competition request.
     *
     * @return string|null Requested final round value, or null when no final round is requested.
     */
    public function resolve_requested_final(): ?string {
        return Competition_Request::final_round();
    }

    /**
     * Resolves the requested match day for a league.
     *
     * @param object $league League object containing the league ID used to resolve the requested match day.
     *
     * @return false|string|int Requested match day value, or false when no match day is available.
     */
    public function resolve_requested_match_day( object $league ): false|string|int {
        return Competition_Request::match_day( (int) ( $league->id ?? 0 ) );
    }

    /**
     * Resolves the requested pagination page for a league context.
     *
     * @param object $league League object containing the league identifier.
     * @param string $which Optional request context used to resolve the page.
     *
     * @return int Requested page number for the specified league and context.
     */
    public function resolve_requested_page( object $league, string $which = 'matches' ): int {
        return Competition_Request::page( (int) ( $league->id ?? 0 ), $which );
    }

    /**
     * Resolves the active tab index requested for the specified league.
     *
     * Determines the tab to display by checking the league identifier and matching
     * request query parameters associated with match, team, or pagination state.
     *
     * @param object $league League-like object containing the identifier used to resolve request parameters.
     *
     * @return int|null Requested tab index, or null when no matching tab can be resolved.
     */
    public function resolve_requested_tab( object $league ): ?int {
        return Competition_Request::tab( (int) ( $league->id ?? 0 ) );
    }

    /**
     * Creates a league view state with the selected archive tab.
     *
     * Resolves the tab from the provided value, the current request, or defaults to 0.
     *
     * @param object   $league League-like object used to resolve the requested tab.
     * @param bool     $is_archive Whether the view state should represent an archive view.
     * @param int|null $tab Optional tab index to set explicitly.
     *
     * @return League_View_State View state containing the archive tab and archive flag.
     */
    public function set_tab( object $league, bool $is_archive = false, ?int $tab = null ): League_View_State {
        return new League_View_State(
            archive_tab: $tab ?? $this->resolve_requested_tab( $league ) ?? 0,
            is_archive: $is_archive,
        );
    }

    /**
     * Generates pagination links for a league's matches or teams listing.
     *
     * Resolves the current page and query arguments when they are not provided,
     * calculates the total number of pages, normalises the current page value, and
     * returns the rendered pagination markup. Returns an empty string when the
     * requested listing type is unsupported.
     *
     * @param object     $league League-like object containing pagination data and optional query arguments.
     * @param string     $which Listing type to paginate, either matches or teams.
     * @param int|null   $current_page Current page number, or null to resolve it from the request.
     * @param array|null $query_args Additional query arguments to include in pagination links, or null to resolve defaults.
     *
     * @return string Rendered pagination links, or an empty string when no valid pagination can be generated.
     */
    public function get_page_links( object $league, string $which = 'matches', ?int $current_page = null, ?array $query_args = null ): string {
        if ( null === $current_page ) {
            $current_page = $this->resolve_requested_page( $league, $which );
        }

        if ( 'matches' === $which ) {
            $base = is_admin() ? 'match_paged' : 'match_paged_' . ( $league->id ?? '' );
        } elseif ( 'teams' === $which ) {
            $base = is_admin() ? 'team_paged' : 'team_paged_' . ( $league->id ?? '' );
        } else {
            $base = '';
        }

        if ( null === $query_args ) {
            $query_args = $league instanceof League ? $league->get_query_args() : array();
            $match_day  = $this->resolve_requested_match_day( $league );
            if ( 'matches' === $which && false !== $match_day ) {
                $query_args['match_day'] = $match_day;
            }
        }

        if ( 'matches' === $which ) {
            $num_items = (int) ( $league->num_matches ?? 0 );
            $per_page  = $this->get_per_page( $league, 'matches' );
        } elseif ( 'teams' === $which ) {
            $num_items = (int) ( $league->num_teams ?? ( $league->num_teams_total ?? 0 ) );
            $per_page  = $this->get_per_page( $league, 'teams' );
        } else {
            return '';
        }

        $num_pages    = League_View_State::calculate_num_pages( $num_items, $per_page );
        $current_page = League_View_State::normalize_current_page( (int) $current_page, $num_pages );

        $query_args = $query_args ?? ( $league instanceof League ? $league->get_query_args() : array() );
        $page_links = paginate_links(
            array(
                'base'      => add_query_arg( $base, '%#%' ),
                'format'    => '',
                'prev_text' => '&#9668;',
                'next_text' => '&#9658;',
                'total'     => $num_pages,
                'current'   => $current_page,
                'add_args'  => $query_args,
            )
        );

        if ( $page_links && is_admin() ) {
            /* translators: %s: number of matches  */
            $page_links = sprintf( '<span class="displaying-num">' . __( '%s Matches', 'racketmanager' ) . '</span>%s', number_format_i18n( $num_items ), $page_links );
        }

        return (string) $page_links;
    }

    /**
     * Adds a team to a league for the specified season.
     *
     * Resolves a non-numeric team identifier by team title before adding the team.
     * Returns false when the team or league identifier cannot be resolved.
     *
     * @param object      $league League-like object containing the league identifier.
     * @param int|string  $team_id Team identifier or team title to add to the league.
     * @param string      $season Season identifier for which the team is being added.
     * @param string|null $rank Optional team rank for the season.
     * @param string|null $status Optional team status for the season.
     * @param int|string  $profile Profile identifier associated with the team entry.
     *
     * @return bool|int False on failure, or the result of adding the team to the league.
     */
    public function add_team( object $league, int|string $team_id, string $season, ?string $rank = null, ?string $status = null, int|string $profile = 1 ): bool|int {
        if ( ! is_numeric( $team_id ) ) {
            $team_repo   = $this->get_team_repository();
            $resolved_id = $team_repo->find_id_by_title( (string) $team_id );
            if ( $resolved_id <= 0 ) {
                return false;
            }
            $team_id = $resolved_id;
        }

        $team_id = (int) $team_id;
        if ( $team_id <= 0 ) {
            return false;
        }

        $league_id = (int) ( $league->id ?? 0 );
        if ( $league_id <= 0 ) {
            return false;
        }

        return $this->league_repository->add_team_to_league( $league_id, $team_id, $season, $rank, $status, (int) $profile );
    }

    /**
     * Updates the league title and optional sequence value.
     *
     * Persists the updated title and sequence to the repository when the provided
     * object is a League instance with a non-empty ID.
     *
     * @param object      $league League-like object to update.
     * @param string      $title New league title.
     * @param string|null $sequence Optional sequence value for ordering or display.
     *
     * @return void
     */
    public function update( object $league, string $title, ?string $sequence = null ): void {
        if ( ! $league instanceof League ) {
            $league->update( $title, $sequence );
            return;
        }
        $league->update( $title, $sequence );
        if ( ! empty( $league->id ) ) {
            $this->league_repository->update_title_and_sequence( (int) $league->id, $league->title, $league->sequence );
        }
    }

    /**
     * Sets the rounds for the specified season on the league object.
     *
     * Updates the league season data in the repository when the provided league is
     * an instance of League.
     *
     * @param object $league League-like object that receives the season rounds.
     * @param string $season Season identifier for which rounds are being set.
     * @param array  $rounds List of rounds to assign to the season.
     *
     * @return void
     */
    public function set_rounds( object $league, string $season, array $rounds ): void {
        if ( ! $league instanceof League ) {
            $league->set_rounds( $season, $rounds );
            return;
        }
        $league->set_rounds( $season, $rounds );
        $this->league_repository->update_seasons( (int) ( $league->id ?? 0 ), $league->seasons );
    }

    /**
     * Retrieves the optional fixture repository dependency.
     *
     * @return Fixture_Repository_Interface|null Fixture repository instance, or null when unavailable.
     */
    private function optional_fixture_repository(): ?Fixture_Repository_Interface {
        return $this->resolve_optional( 'fixture_repository' );
    }

    /**
     * Retrieves the optional rubber repository dependency when available.
     *
     * @return Rubber_Repository_Interface|null Rubber repository instance, or null when it cannot be resolved.
     */
    private function optional_rubber_repository(): ?Rubber_Repository_Interface {
        return $this->resolve_optional( 'rubber_repository' );
    }

    /**
     * Retrieves the optional league team repository when available.
     *
     * @return League_Team_Repository_Interface|null League team repository instance, or null when it cannot be resolved.
     */
    private function optional_league_team_repository(): ?League_Team_Repository_Interface {
        return $this->resolve_optional( 'league_team_repository' );
    }

    /**
     * Retrieves the optional club repository dependency when available.
     *
     * @return Club_Repository_Interface|null Club repository instance, or null when the dependency cannot be resolved.
     */
    private function optional_club_repository(): ?Club_Repository_Interface {
        return $this->resolve_optional( 'club_repository' );
    }

    /**
     * Retrieves the optional player repository dependency when available.
     *
     * @return Player_Repository_Interface|null Player repository instance, or null when it cannot be resolved.
     */
    private function optional_player_repository(): ?Player_Repository_Interface {
        return $this->resolve_optional( 'player_repository' );
    }

    /**
     * Resolves an optional dependency stored on the given property.
     *
     * @param string $property Name of the property containing an object, null, or a lazy resolver closure.
     *
     * @return object|null Resolved object instance, or null when the property still contains an unresolved closure.
     */
    private function resolve_optional( string $property ): ?object {
        if ( $this->{$property} instanceof Closure ) {
            $this->{$property} = ( $this->{$property} )();
        }
        return $this->{$property} instanceof Closure ? null : $this->{$property};
    }

    /**
     * Resolve a player through the supplied repository, tolerating missing ids.
     *
     * @param Player_Repository_Interface|null $player_repository player repository.
     * @param mixed                            $player_id player identifier.
     *
     * @return object|null
     */
    private function find_player( ?Player_Repository_Interface $player_repository, mixed $player_id ): ?object {
        if ( null === $player_repository || empty( $player_id ) || ! is_numeric( $player_id ) ) {
            return null;
        }
        try {
            return $player_repository->find( (int) $player_id );
        } catch ( Throwable ) {
            return null;
        }
    }

    /**
     * Retrieves matches for a league using the supplied match query arguments.
     *
     * @param mixed $league League instance, or an object that provides its own get_matches() method.
     * @param array $query_args Optional match query arguments, including limit, season, count, reset_limit, reset_query_args, player, and status.
     *
     * @return array|int|object Array of matches, a single match object when a single-match limit is applied, or an integer count when count is requested.
     */
    public function get_matches( mixed $league, array $query_args = array() ): array|int|object {
        if ( ! $league instanceof League ) {
            return $league->get_matches( $query_args );
        }
        $old_query_args = $league->get_match_query_args();
        $success        = false;

        try {
            // set query args.
            foreach ( $query_args as $key => $value ) {
                $league->set_match_query_arg( $key, $value );
            }
            $match_query_args = $league->get_match_query_args();
            $limit            = $match_query_args['limit'] ?? null;
            $season           = $match_query_args['season'] ?? null;
            $count            = $match_query_args['count'] ?? false;
            $reset_limit      = $match_query_args['reset_limit'] ?? false;
            $reset_query_args = $match_query_args['reset_query_args'] ?? false;
            $player           = $match_query_args['player'] ?? false;
            $status           = $match_query_args['status'] ?? false;

            $matches = array();

            // disable limit for championship mode.
            if ( $league->is_championship ) {
                $limit = false;
            }
            if ( ! empty( $season ) && 'any' !== $season && ! $league->season_exists( (string) $season ) ) {
                $success = true;
                return $matches;
            }

            $current_page                         = $this->resolve_requested_page( $league );
            $query_args_to_pass                   = $match_query_args;
            $query_args_to_pass['current_season'] = $league->current_season['name'] ?? '';
            // The requested page is resolved at the request boundary.
            $offset                                = ( is_numeric( $limit ) && (int) $limit > 0 ) ? ( max( 1, $current_page ) - 1 ) * (int) $limit : 0;
            $query_args_to_pass['offset']          = $offset;
            $query_args_to_pass['is_championship'] = $league->is_championship;

            if ( $status ) {
                $status_code = $status['status_code'] ?? null;
                $compare     = $status['compare'] ?? null;
                if ( $status_code ) {
                    $status_value = Match_Status_Lookup::code( $status_code );
                    if ( $status_value ) {
                        $query_args_to_pass['status_value']   = $status_value;
                        $query_args_to_pass['status_compare'] = $compare;
                    }
                }
            }

            $has_repository = ! empty( $league->id );
            if ( $count ) {
                $league->set_match_query_arg( 'count', false );
                $matches = $has_repository ? $this->league_repository->query_matches( (int) $league->id, $query_args_to_pass, true ) : 0;
            } else {
                $matches            = $has_repository ? $this->league_repository->query_matches( (int) $league->id, $query_args_to_pass ) : array();
                $matches            = is_array( $matches ) ? $matches : array();
                $fixture_repository = $this->optional_fixture_repository();
                if ( $fixture_repository ) {
                    $class = '';
                    foreach ( $matches as $i => $match ) {
                        $match = $fixture_repository->find_by_id( (int) $match->id );
                        $class = ( 'alternate' === $class ) ? '' : 'alternate';
                        $match?->set_class( $class );
                        if ( $player && $match ) {
                            $rubber_repository = $this->optional_rubber_repository();
                            if ( $rubber_repository ) {
                                $match->set_rubbers( $rubber_repository->find_by_fixture_id( (int) $match->get_id(), (int) $player ) );
                            }
                        }

                        $matches[ $i ] = $match;
                    }
                    if ( 1 === $limit && $matches ) {
                        $matches = $matches[0];
                    }
                }
            }

            // reset match limit.
            if ( true === $reset_limit ) {
                $league->set_match_query_arg( 'limit', $old_query_args['limit'] ?? null );
                $league->set_match_query_arg( 'reset_limit', false );
            }

            // reset match query args.
            if ( true === $reset_query_args ) {
                foreach ( $old_query_args as $key => $query_arg ) {
                    $league->set_match_query_arg( $key, $query_arg );
                }
                $league->set_match_query_arg( 'reset_query_args', false );
            }

            if ( true !== $count ) {
                $league->set_matches( is_array( $matches ) ? $matches : array( $matches ) );
            } else {
                $league->set_num_matches( (int) $matches );
            }

            $success = true;
            return $matches;
        } finally {
            if ( ! $success ) {
                $league->restore_match_query_args( $old_query_args );
            }
        }
    }
}
