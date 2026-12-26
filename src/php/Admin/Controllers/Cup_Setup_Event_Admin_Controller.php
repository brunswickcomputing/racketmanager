<?php
declare( strict_types=1 );
/**
 * Cup Setup Event Admin Controller
 *
 * Handles display and actions for cup event round setup view.
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Setup_Page_View_Model;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Application\Admin\Ports\Cup_Setup_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Domain\Shared\Date_Util;
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;

/**
 * Cup Setup Event Admin Controller.
 */
final readonly class Cup_Setup_Event_Admin_Controller {

    /**
     * Construct.
     *
     * @param Competition_Lookup_Interface          $competition_lookup Competition lookup.
     * @param League_Repository_Interface           $league_repository League repository.
     * @param League_Match_Query_Interface          $league_match_queries League query service.
     * @param Action_Guard_Interface                $action_guard Action guard.
     * @param Cup_Setup_Action_Dispatcher_Interface $cup_setup_dispatcher Cup setup dispatcher.
     */
    public function __construct(
        private Competition_Lookup_Interface $competition_lookup,
        private League_Repository_Interface $league_repository,
        private League_Match_Query_Interface $league_match_queries,
        private Action_Guard_Interface $action_guard,
        private Cup_Setup_Action_Dispatcher_Interface $cup_setup_dispatcher,
    ) {
    }

    /**
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post  Posted form data.
     *
     * @return array{view_model?: Setup_Page_View_Model, redirect?: string, message?: string, message_type?: bool|string, flash_data?: array<string, mixed>}
     *
     * @throws Competition_Not_Found_Exception When the operation fails.
     * @throws League_Not_Found_Exception When the operation fails.
     * @throws Season_Not_Found_Exception When the operation fails.
     */
    public function setup_event_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_matches' );

        if ( isset( $post['action'] ) || isset( $post['rank'] ) ) {
            return $this->handle_post_action( $query, $post );
        }

        $league             = $this->resolve_league( $query, $post );
        $competition        = $this->resolve_competition( $query, $league );
        $season             = $this->resolve_season( $query );
        $competition_season = $this->resolve_competition_season( $competition, $season );

        $match_count   = $this->count_league_matches( $league );
        $league_season = $league->seasons[ $season ] ?? array();
        $event_season  = isset( $league->event ) && method_exists( $league->event, 'get_season_by_name' )
            ? $league->event->get_season_by_name( (string) $season )
            : null;

        return array(
            'view_model' => new Setup_Page_View_Model(
                competition: $competition,
                season: (string) $season,
                current_season: $league_season,
                event: $league->event ?? null,
                league: $league,
                match_count: $match_count,
                match_dates: $this->resolve_match_dates( $league, $league_season, $event_season, $competition_season ),
            ),
        );
    }

    /**
     * Count all matches in a league.
     *
     * @param League $league League.
     *
     * @return int
     */
    private function count_league_matches( League $league ): int {
        return (int) $this->league_match_queries->get_matches(
            $league,
            array(
                'count' => true,
                'final' => 'all',
            )
        );
    }

    /**
     * Resolve match dates from league rounds, event season or competition season.
     *
     * @param League               $league             League.
     * @param array<string, mixed> $league_season      League season.
     * @param array|null           $event_season       Event season.
     * @param array<string, mixed> $competition_season Competition season.
     *
     * @return array<int|string, mixed>
     */
    private function resolve_match_dates( League $league, array $league_season, array|null $event_season, array $competition_season ): array {
        $match_dates       = array();
        $competition_dates = $competition_season['match_dates'] ?? null;
        if ( ! empty( $league_season['rounds'] ) ) {
            foreach ( array_reverse( $league_season['rounds'] ) as $round ) {
                $match_dates[] = $round->date;
            }
        } elseif ( ! empty( $event_season['match_dates'] ) ) {
            $match_dates = $event_season['match_dates'];
        } elseif ( empty( $league->event->offset ) ) {
            $match_dates = $competition_dates ?? array();
        } elseif ( is_array( $competition_dates ) ) {
            $match_dates = $this->offset_match_dates( $competition_dates, $league->event->offset );
        }
        return $match_dates;
    }

    /**
     * Shift all dates except the last by an offset in weeks.
     *
     * @param array<int|string, mixed> $dates  Match dates.
     * @param int                      $offset Offset in weeks.
     *
     * @return array<int, mixed>
     */
    private function offset_match_dates( array $dates, int $offset ): array {
        $dates = array_values( $dates );
        $last  = count( $dates ) - 1;
        foreach ( $dates as $i => $match_date ) {
            if ( $i !== $last ) {
                $dates[ $i ] = Date_Util::amend_date( (string) $match_date, $offset, '+', 'week' );
            }
        }
        return $dates;
    }

    /**
     * Handle a posted action and build the redirect response.
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post  Posted form data.
     *
     * @return array{redirect: string, message: string, message_type: bool|string, flash_data: array<string, mixed>}
     */
    private function handle_post_action( array $query, array $post ): array {
        try {
            $result = $this->cup_setup_dispatcher->handle( $query, $post );
        } catch ( Invalid_Status_Exception $e ) {
            $result = new Action_Result_DTO( $e->getMessage(), Admin_Message_Type::ERROR );
        }

        return array(
            'redirect'     => Admin_Redirect_Url_Builder::cup_screen( $query, $this->build_redirect_args( $result ) ),
            'message'      => $result->message,
            'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
            'flash_data'   => $result->flash_data,
        );
    }

    /**
     * Build extra redirect arguments from an action result.
     *
     * @param Action_Result_DTO $result Action result.
     *
     * @return array<string, mixed>
     */
    private function build_redirect_args( Action_Result_DTO $result ): array {
        $extra_args = array();
        if ( null !== $result->tab_override && '' !== $result->tab_override ) {
            $extra_args['tab'] = $result->tab_override;
        }

        return array_merge( $extra_args, $result->query_params );
    }

    /**
     * Resolve the league from query or post data.
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post  Posted form data.
     *
     * @return League
     *
     * @throws League_Not_Found_Exception When the league cannot be found.
     */
    private function resolve_league( array $query, array $post ): League {
        $raw_league_id = $query['league'] ?? $query['league_id'] ?? $post['league_id'] ?? null;
        $league_id     = null !== $raw_league_id ? intval( $raw_league_id ) : null;
        if ( ! $league_id ) {
            throw new League_Not_Found_Exception( esc_html__( 'League not found', 'racketmanager' ) );
        }

        $league = $this->league_repository->find_by_id( $league_id );
        if ( ! $league ) {
            throw new League_Not_Found_Exception( esc_html__( 'League not found', 'racketmanager' ) );
        }

        return $league;
    }

    /**
     * Resolve the competition from query or league.
     *
     * @param array<string, mixed> $query  Query parameters.
     * @param League               $league League.
     *
     * @return Competition|null
     *
     * @throws Competition_Not_Found_Exception When the competition cannot be found.
     */
    private function resolve_competition( array $query, League $league ): ?Competition {
        $competition_id = $this->get_competition_id( $query, $league );
        $competition    = $competition_id ? $this->competition_lookup->get_by_id( $competition_id ) : null;
        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( esc_html__( 'Competition not found', 'racketmanager' ) );
        }
        return $competition;
    }

    /**
     * Get the competition ID from the query or league event hierarchy.
     *
     * @param array<string, mixed> $query Query parameters.
     * @param League|null          $league League instance.
     *
     * @return int|null Competition ID, or null when unavailable.
     */
    private function get_competition_id( array $query, ?League $league ): ?int {
        if ( isset( $query['competition_id'] ) ) {
            return intval( $query['competition_id'] );
        }
        $league_competition_id = $league?->event?->competition?->id;
        return null !== $league_competition_id ? $league_competition_id : null;
    }

    /**
     * Resolve the season from query.
     *
     * @param array<string, mixed> $query Query parameters.
     *
     * @return int
     *
     * @throws Season_Not_Found_Exception When the season is missing.
     */
    private function resolve_season( array $query ): int {
        $season = isset( $query['season'] ) ? intval( $query['season'] ) : null;
        if ( ! $season ) {
            throw new Season_Not_Found_Exception( __( 'Season is required', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        return $season;
    }

    /**
     * Resolve the competition season.
     *
     * @param Competition|null $competition Competition.
     * @param int              $season      Season.
     *
     * @return array<string, mixed>
     *
     * @throws Season_Not_Found_Exception When the season cannot be found.
     */
    private function resolve_competition_season( Competition|null $competition, int $season ): array {
        $competition_season = $competition->get_season_by_name( (string) $season );
        if ( ! $competition_season ) {
            throw new Season_Not_Found_Exception( __( 'Season not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        return $competition_season;
    }
}
