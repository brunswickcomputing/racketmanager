<?php
declare( strict_types=1 );
/**
 * Shortcodes API: RacketManagerShortcodes class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage RacketManagerShortcodes
 */

namespace Racketmanager\Public;

use LogicException;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\Event_Factory;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\League_Factory;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\General_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Tournament_Shortcode_Adapter;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\RacketManager;
use Racketmanager\Repositories\Interfaces\Club_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Event_Repository_Interface;
use Racketmanager\Repositories\Interfaces\League_Repository_Interface;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\View\Template_Scope;
use function Racketmanager\show_alert;

/**
 * Class to implement shortcode functions
 */
class Shortcodes {
    public string $event_not_found;
    public string $no_event_id;
    public string $competition_not_found;
    public string $season_not_found;
    public string $club_not_found;
    public string $player_not_found;
    public string $tournament_not_found;
    public string $no_competition_id;
    public string $league_not_found;
    public string $not_played;
    public string $retired_player;
    public string $not_played_no_opponent;
    public string $match_not_found;
    public string $no_match_id;
    public string $team_not_found;
    public string $no_team_id;
    public string $club_player_not_found;
    public string $season_not_found_for_competition;

    protected ?Registration_Service $registration_service = null;
    protected RacketManager $racketmanager;
    protected ?Club_Presenter $club_presenter = null;
    protected ?Player_Presenter $player_presenter = null;
    protected ?League_Query_Service $league_query_service = null;
    protected ?Event_Query_Service $event_query_service = null;
    private ?League_Repository_Interface $league_repository = null;
    private ?Event_Repository_Interface $event_repository = null;
    private ?Club_Repository_Interface $club_repository = null;

    /**
     * Initialise shortcodes
     */
    public function __construct(
        $plugin_instance,
        ?League_Query_Service $league_query_service = null,
        ?Event_Query_Service $event_query_service = null,
        ?League_Repository_Interface $league_repository = null,
        ?Event_Repository_Interface $event_repository = null,
        ?Club_Repository_Interface $club_repository = null,
        private ?General_Shortcode_Adapter $general_adapter = null,
        private ?Tournament_Shortcode_Adapter $tournament_adapter = null,
        ?Registration_Service $registration_service = null,
        ?Club_Presenter $club_presenter = null,
        ?Player_Presenter $player_presenter = null,
    ) {
        $this->racketmanager = $plugin_instance;

        $this->competition_not_found            = __( 'Competition not found', 'racketmanager' );
        $this->club_not_found                   = __( 'Club not found', 'racketmanager' );
        $this->club_player_not_found            = __( 'Player not found for club', 'racketmanager' );
        $this->event_not_found                  = __( 'Event not found', 'racketmanager' );
        $this->league_not_found                 = __( 'League not found', 'racketmanager' );
        $this->match_not_found                  = __( 'Match not found', 'racketmanager' );
        $this->player_not_found                 = __( 'Player not found', 'racketmanager' );
        $this->season_not_found                 = __( 'Season not found', 'racketmanager' );
        $this->season_not_found_for_competition = __( 'Season not found for competition', 'racketmanager' );
        $this->team_not_found                   = __( 'Team not found', 'racketmanager' );
        $this->tournament_not_found             = __( 'Tournament not found', 'racketmanager' );
        $this->no_competition_id                = __( 'Competition id not supplied', 'racketmanager' );
        $this->no_event_id                      = __( 'Event id not supplied', 'racketmanager' );
        $this->no_match_id                      = __( 'Match id not found', 'racketmanager' );
        $this->no_team_id                       = __( 'Team id not supplied', 'racketmanager' );
        $this->not_played                       = __( 'Not played', 'racketmanager' );
        $this->retired_player                   = __( 'Retired - %s', 'racketmanager' );
        $this->not_played_no_opponent           = __( 'Match not played - %s did not show', 'racketmanager' );

        $this->league_query_service  = $league_query_service;
        $this->event_query_service   = $event_query_service;
        $this->league_repository     = $league_repository;
        $this->event_repository      = $event_repository;
        $this->club_repository       = $club_repository;
        $this->registration_service  = $registration_service;
        $this->club_presenter        = $club_presenter;
        $this->player_presenter      = $player_presenter;
    }

    /**
     * Resolve a league from an id, name, League instance or raw row object.
     *
     * Mirrors the legacy `Racketmanager\get_league()` helper (minus the implicit global fallback,
     * which callers must perform explicitly).
     *
     * @param object|int|string|null $league league id, name, League or row object.
     *
     * @return League|null
     */
    private function resolve_league( object|int|string|null $league ): ?League {
        if ( $league instanceof League ) {
            return $league;
        }
        if ( is_object( $league ) ) {
            $event = null;
            if ( isset( $league->event ) && is_object( $league->event ) ) {
                $event = $league->event instanceof Event ? $league->event : Event_Factory::from_object( $league->event );
            } elseif ( ! empty( $league->event_id ) ) {
                $event = $this->event_repository?->find_by_id( (int) $league->event_id );
            }
            $resolved = League_Factory::from_object( $league, $event );
            if ( $resolved && $this->league_query_service instanceof League_Query_Service ) {
                $this->league_query_service->set_season( $resolved, false, true );
            }
            return $resolved;
        }
        if ( empty( $league ) ) {
            return null;
        }
        if ( is_numeric( $league ) ) {
            return $this->league_repository?->find_by_id( (int) $league );
        }
        return $this->league_repository?->find_by_name( (string) $league );
    }

    protected function league_query(): League_Query_Service {
        if ( ! $this->league_query_service instanceof League_Query_Service ) {
            throw new LogicException( 'League_Query_Service is required by Shortcodes but was not configured.' );
        }
        return $this->league_query_service;
    }

    protected function event_query(): Event_Query_Service {
        if ( ! $this->event_query_service instanceof Event_Query_Service ) {
            throw new LogicException( 'Event_Query_Service is required by Shortcodes but was not configured.' );
        }
        return $this->event_query_service;
    }


    /**
     * Load template for user display. First, the current theme directory is checked for a template
     * before defaulting to the plugin
     *
     * @param string $template Name of the template file (without extension).
     * @param array $vars Array of variables name=>value available to display code (optional).
     * @param false|string $template_type Type of content template (email, page).
     *
     * @return string the content
     */
    public function load_template( string $template, array $vars = array(), false|string $template_type = false ): string {
        if ( $template_type ) {
            $template_dir = match ( $template_type ) {
                'competition' => 'templates/competition',
                'event' => 'templates/event',
                'email' => 'templates/email',
                'entry' => 'templates/entry',
                'form' => 'templates/forms',
                'includes' => 'templates/includes',
                'page' => 'templates/page',
                'tournament' => 'templates/tournament',
                'account' => 'templates/account',
                'league' => 'templates/league',
                'match' => 'templates/match',
                'club' => 'templates/club',
                default => 'templates',
            };
        } else {
            $template_dir = 'templates';
        }
        $default_vars = array(
            'club_presenter'   => $this->club_presenter,
            'player_presenter' => $this->player_presenter,
        );
        $vars = array_merge( $default_vars, $vars );
        // Explicit scope: templates get $vm (see Template_Scope::resolve_vm) and $vars; nothing is extracted.
        $vm = Template_Scope::resolve_vm( $vars );
        ob_start();

        if ( file_exists( get_stylesheet_directory() . "/racketmanager/$template.php" ) ) {
            require get_stylesheet_directory() . "/racketmanager/$template.php";
        } elseif ( file_exists( get_template_directory() . "/racketmanager/$template.php" ) ) {
            require get_template_directory() . "/racketmanager/$template.php";
        } elseif ( file_exists( RACKETMANAGER_PATH . $template_dir . '/' . $template . '.php' ) ) {
            require RACKETMANAGER_PATH . $template_dir . '/' . $template . '.php';
        } else {
            /* translators: %1$s: template %2$s: directory */
            $msg = sprintf( __( 'Could not load template %1$s.php from %2$s directory', 'racketmanager' ), $template, $template_dir );
            echo show_alert( $msg, 'danger' );
        }
        $output = ob_get_contents();
        ob_end_clean();

        return $output;
    }


    /**
     * Check if template exists
     *
     * @param string $template template name.
     * @param string|null $directory optional directory name.
     *
     * @return boolean
     */
    public function check_template( string $template, ?string $directory = null ): bool {
        $template_dir = 'templates/';
        if ( $directory ) {
            $template_dir .= $directory . '/';
        }

        return file_exists( get_stylesheet_directory() . "/racketmanager/$template.php" ) || file_exists( get_template_directory() . "/racketmanager/$template.php" ) || file_exists( RACKETMANAGER_PATH . $template_dir . $template . '.php' );
    }

    private function general_adapter(): General_Shortcode_Adapter {
        if ( ! $this->general_adapter instanceof General_Shortcode_Adapter ) {
            throw new LogicException( 'General_Shortcode_Adapter is required by Shortcodes but was not configured.' );
        }
        return $this->general_adapter;
    }

    /**
     * Function to display Players
     *
     *  [players template=X]
     *
     * @param array $atts shortcode attributes.
     *
     * @return string content
     */
    public function show_players( array $atts ): string {
        return $this->general_adapter()->show_players( $atts );
    }

    /**
     * Function to display Player
     *
     *  [player template=X]
     *
     * @param array $atts shortcode attributes.
     *
     * @return string content
     */
    public function show_player( array $atts ): string {
        return $this->general_adapter()->show_player( $atts );
    }

    /**
     * Function to show favourites
     *
     *    [favourites template=X]
     *
     * @param array $atts shortcode attributes.
     *
     * @return string content
     */
    public function show_favourites( array $atts ): string {
        return $this->general_adapter()->show_favourites( $atts );
    }

    /**
     * Return error function
     *
     * @param string $msg message to display.
     * @param string|null $template template suffix (modal or null).
     *
     * @return string output HTML
     */
    public function return_error( string $msg, ?string $template = null ): string {
        $filename = ! empty( $template ) ? 'alert-' . $template : 'alert';

        return $this->load_template( $filename, array(
                'msg'   => $msg,
                'class' => 'danger',
            ) );
    }

    /**
     * Function to show invoice
     *
     *    [invoice template=X]
     *
     * @param array $atts shortcode attributes.
     *
     * @return string content
     */
    public function show_invoice( array $atts ): string {
        return $this->general_adapter()->show_invoice( $atts );
    }

    /**
     * Function to show purchase order
     *
     *    [purchase-order id=X template=X]
     *
     * @param array $atts shortcode attributes.
     *
     * @return string content
     */
    public function show_purchase_order( array $atts ): string {
        return $this->general_adapter()->show_purchase_order( $atts );
    }

    /**
     * Function to show memberships
     *
     *    [memberships template=X]
     *
     * @param array $atts shortcode attributes.
     *
     * @return string content
     */
    public function show_memberships( array $atts ): string {
        return $this->general_adapter()->show_memberships( $atts );
    }

    /**
     * Function to search players
     *
     *    [search-players search=x template=X]
     *
     * @param array $atts shortcode attributes.
     *
     * @return string content
     */
    public function show_player_search( array $atts ): string {
        return $this->general_adapter()->show_player_search( $atts );
    }

    /**
     * Function to show team order
     *
     *    [team-order]
     *
     * @param array $atts shortcode attributes.
     *
     * @return string content
     */
    public function show_team_order( array $atts ): string {
        return $this->general_adapter()->show_team_order( $atts );
    }

    /**
     * Get league
     *
     * @param int $league_id league id.
     *
     * @return object
     */
    public function get_league( int $league_id ): ?object {
        global $league;

        if ( 0 === $league_id ) {
            // Legacy no-arg get_league() fell back to the global $league; read it explicitly and resolve it.
            $league = $this->resolve_league( $GLOBALS['league'] ?? null );
        } else {
            $league = $this->resolve_league( $league_id );
        }

        return $league ?: null;
    }

    /**
     * Get draws for event function
     *
     * @param object $event event object.
     * @param string $season season.
     *
     * @return array of leagues with draws.
     */
    public function get_draw( object $event, string $season ): array {
        $leagues = $this->event_query()->get_leagues( $event );
        foreach ( $leagues as $l => $league ) {
            $league = $this->resolve_league( $league->id );
            $finals = array_reverse( $league->championship->get_finals() );
            foreach ( $finals as $f => $final ) {
                $matches = $this->league_query()->get_matches( $league, array(
                        'season'  => $season,
                        'final'   => $final['key'],
                        'orderby' => array(
                            'id' => 'ASC',
                        ),
                    ) );
                if ( count( $matches ) ) {
                    $final['matches'] = $matches;
                    $finals[ $f ]     = (object) $final;
                } else {
                    unset( $finals[ $f ] );
                }
            }
            $league->set_finals_list( $finals );
            $leagues[ $l ] = $league;
        }

        return $leagues;
    }

    /**
     * Show alert function
     *
     *    [show-alert msg=x type-x]
     *
     * @param array $atts shortcode attributes.
     *
     * @return string output HTML
     */
    public function show_alert( array $atts ): string {
        return $this->general_adapter()->show_alert( $atts );
    }

    /**
     * Function to display the finals' order of play
     *
     *    [orderofplay id=ID template=X]
     *
     * @param array $atts shortcode attributes.
     *
     * @return string the content
     */
    public function show_order_of_play( array $atts ): string {
        return $this->tournament_adapter()->show_order_of_play( $atts );
    }

    private function tournament_adapter(): Tournament_Shortcode_Adapter {
        if ( ! $this->tournament_adapter instanceof Tournament_Shortcode_Adapter ) {
            throw new LogicException( 'Tournament_Shortcode_Adapter is required by Shortcodes but was not configured.' );
        }
        return $this->tournament_adapter;
    }

    /**
     * Get players for a club by event type and age
     *
     * @param object $event event.
     * @param object $club club.
     *
     * @return array
     */
    protected function get_club_players( object $event, object $club ): array {
        $max_age        = null;
        $min_age        = null;
        $min_age_female = null;
        $options        = $this->racketmanager->get_options( 'rosters' );
        $age_limit      = $event->age_limit ?? null;
        if ( $age_limit ) {
            $age_offset = $event->age_offset ?? 0;
        }
        if ( ! empty( $options['ageLimitCheck'] ) && $age_limit && 'open' !== $age_limit ) {
            if ( $age_limit < 30 ) {
                $max_age = $age_limit;
            } else {
                $min_age        = $age_limit;
                $min_age_female = $min_age - $age_offset;
            }
        }

        switch ( substr( $event->type, 0, 1 ) ) {
            case 'B':
            case 'M':
                $club_players['m'] = $this->registration_service->get_registered_players_list( 'active', null, $club->get_id(), 'm', true, $max_age, $min_age );
                break;
            case 'G':
            case 'W':
                $club_players['f'] = $this->registration_service->get_registered_players_list( 'active', null, $club->get_id(), 'f', true, $max_age, $min_age );
                break;
            case 'X':
            case 'L':
                $club_players['m'] = $this->registration_service->get_registered_players_list( 'active', null, $club->get_id(), 'm', true, $max_age, $min_age );
                $club_players['f'] = $this->registration_service->get_registered_players_list( 'active', null, $club->get_id(), 'f', true, $max_age, $min_age_female );
                break;
            case 'S':
            case 'O':
                $club_players['x'] = $this->registration_service->get_registered_players_list( 'active', null, $club->get_id(), null, true, $max_age, $min_age );
                break;
            default:
                $club_players['m'] = array();
                $club_players['f'] = array();
        }

        return $club_players;
    }
}
