<?php
/**
 * Admin championship finals presenter
 *
 * @package RacketManager
 * @subpackage Admin/Presenters
 */

declare( strict_types=1 );

namespace Racketmanager\Admin\Presenters;

use Racketmanager\Admin\View_Models\Admin_Championship_Final_Fixture_View_Model;
use Racketmanager\Application\Admin\Ports\Championship_Finals_Presenter_Interface;
use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Not_Found_Exception;
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;

/**
 * Maps championship finals to preformatted fixture view models.
 */
final readonly class Admin_Championship_Finals_Presenter implements Championship_Finals_Presenter_Interface {

    /**
     * Constructor.
     *
     * @param Admin_Date_Presenter          $date_presenter Date presenter.
     * @param Manage_Url_Resolver_Interface $url_resolver   URL resolver for admin and portal routes.
     */
    public function __construct(
        private Admin_Date_Presenter $date_presenter,
        private Manage_Url_Resolver_Interface $url_resolver,
    ) {
    }

    /**
     * @param array       $finals Finals.
     * @param object|null $tournament Tournament.
     * @param object      $league League.
     * @param string      $season Season.
     *
     * @return array
     */
    public function present_finals( array $finals, ?object $tournament, object $league, string $season ): array {
        $presented = array();
        foreach ( $finals as $final_key => $final ) {
            $final_obj          = is_object( $final ) ? clone $final : (object) $final;
            $fixtures           = $final_obj->fixtures ?? array();
            $presented_fixtures = array();

            foreach ( $fixtures as $fixture_details ) {
                if ( ! is_object( $fixture_details ) ) {
                    continue;
                }
                $presented_fixtures[] = $this->present_fixture_details( $fixture_details, $tournament, $league, $season );
            }

            $final_obj->fixtures     = $presented_fixtures;
            $presented[ $final_key ] = $final_obj;
        }

        return $presented;
    }

    /**
     * Build presented finals for a cup or league championship.
     *
     * Loads the matches of every round that has fixtures, hydrates them with fixture details and maps
     * them to fixture view models. Rounds without fixtures are omitted.
     *
     * @param object                           $league         League entity with a championship.
     * @param string                           $season         Season name.
     * @param League_Match_Query_Interface     $league_queries Query service used to load round matches.
     * @param Fixture_Detail_Service_Interface $details       Service hydrating a match with its details.
     *
     * @return array Presented finals, indexed as a list (latest round first).
     */
    public function present_league_finals( object $league, string $season, League_Match_Query_Interface $league_queries, Fixture_Detail_Service_Interface $details ): array {
        if ( empty( $league->championship ) || ! method_exists( $league->championship, 'get_finals' ) ) {
            return array();
        }
        $active_finals = array();
        foreach ( array_reverse( (array) $league->championship->get_finals() ) as $final ) {
            $matches = $league_queries->get_matches(
                $league,
                array(
                    'season'           => $season,
                    'final'            => $final['key'],
                    'orderby'          => array( 'id' => 'ASC' ),
                    'reset_query_args' => true,
                )
            );
            if ( empty( $matches ) || ! is_array( $matches ) ) {
                continue;
            }
            $fixtures = array();
            foreach ( $matches as $match ) {
                try {
                    $fixture_details = $details->get_fixture_with_details( $match );
                } catch ( Fixture_Not_Found_Exception ) {
                    continue;
                }
                if ( $fixture_details ) {
                    $fixtures[] = $fixture_details;
                }
            }
            $final['fixtures'] = $fixtures;
            $active_finals[]   = (object) $final;
        }

        return $this->present_finals( $active_finals, null, $league, $season );
    }

    /**
     * Map fixture details to a final fixture view model.
     *
     * @param object      $fixture_details Fixture details.
     * @param object|null $tournament Tournament.
     * @param object      $league League.
     * @param string      $season Season.
     *
     * @return Admin_Championship_Final_Fixture_View_Model View model.
     */
    public function present_fixture_details( object $fixture_details, ?object $tournament, object $league, string $season ): Admin_Championship_Final_Fixture_View_Model {
        $match          = $fixture_details->fixture ?? (object) array();
        $competition    = $fixture_details->competition ?? ( $league->event->competition ?? (object) array() );
        $event          = $fixture_details->event ?? ( $league->event ?? (object) array() );
        $fixture_league = $fixture_details->league ?? $league;
        $home_team      = $fixture_details->home_team->team ?? ( $fixture_details->home_team ?? null );
        $away_team      = $fixture_details->away_team->team ?? ( $fixture_details->away_team ?? null );

        $formatted_date     = $this->format_fixture_date( $match );
        $formatted_time     = $this->format_fixture_time( $match );
        $formatted_location = $this->format_location( $match );
        $home_name          = $this->resolve_team_name( $home_team );
        $away_name          = $this->resolve_team_name( $away_team );

        $teams_label     = trim( $home_name . ' - ' . $away_name );
        $highlights      = $this->resolve_team_highlights( $match );
        $formatted_score = $this->format_score( $match );
        $match_link      = $this->build_match_link( $match, $competition, $fixture_league, $tournament, $season );

        return new Admin_Championship_Final_Fixture_View_Model(
            fixture_details: $fixture_details,
            fixture: $match,
            league: $fixture_league,
            event: $event,
            competition: $competition,
            home_team: $home_team,
            away_team: $away_team,
            formatted_date: $formatted_date,
            formatted_time: $formatted_time,
            formatted_location: $formatted_location,
            match_link: $match_link,
            teams_label: $teams_label,
            home_name: $home_name,
            away_name: $away_name,
            home_class: $highlights['home_class'],
            away_class: $highlights['away_class'],
            home_tip: $highlights['home_tip'],
            away_tip: $highlights['away_tip'],
            formatted_score: $formatted_score,
        );
    }

    /**
     * Format the fixture date, or 'N/A' when empty or a zero date.
     *
     * @param object $match Fixture.
     *
     * @return string
     */
    private function format_fixture_date( object $match ): string {
        return ( isset( $match->date ) && '' !== $match->date && '0000-00-00' !== $match->date && '0000-00-00 00:00:00' !== $match->date )
            ? $this->date_presenter->format_date( (string) $match->date )
            : 'N/A';
    }

    /**
     * Format the fixture time, or 'N/A' when not set.
     *
     * @param object $match Fixture.
     *
     * @return string
     */
    private function format_fixture_time( object $match ): string {
        $hour_min = ( $match->hour ?? '' ) . ':' . ( $match->minutes ?? '' );

        return ( '00:00' === $hour_min || ! isset( $match->hour ) || '' === $match->hour || empty( $match->date ) )
            ? 'N/A'
            : $this->date_presenter->format_time( (string) $match->date );
    }

    /**
     * Format the fixture location, or 'N/A' when not set.
     *
     * @param object $match Fixture.
     *
     * @return string
     */
    private function format_location( object $match ): string {
        return ( isset( $match->location ) && '' !== $match->location )
            ? (string) $match->location
            : 'N/A';
    }

    /**
     * Resolve a team display name.
     *
     * @param mixed $team Team.
     *
     * @return string
     */
    private function resolve_team_name( mixed $team ): string {
        return is_object( $team ) && method_exists( $team, 'get_name' )
            ? $team->get_name()
            : $team->name ?? $team->title ?? '';
    }

    /**
     * Format the fixture score, or '-' when points are missing.
     *
     * @param object $match Fixture.
     *
     * @return string
     */
    private function format_score( object $match ): string {
        return ( isset( $match->home_points ) && isset( $match->away_points ) )
            ? sprintf( '%d-%d', (int) $match->home_points, (int) $match->away_points )
            : '-';
    }

    /**
     * Resolve winner/host highlight classes and tooltips for both teams.
     *
     * @param object $match Fixture.
     *
     * @return array{home_class: string, home_tip: string, away_class: string, away_tip: string}
     */
    private function resolve_team_highlights( object $match ): array {
        $highlights = array(
            'home_class' => '',
            'home_tip'   => '',
            'away_class' => '',
            'away_tip'   => '',
        );

        $winner_id = ! empty( $match->winner_id ) ? (int) $match->winner_id : null;
        $home_id   = $this->int_or_null( $match->home_team ?? null );
        $away_id   = $this->int_or_null( $match->away_team ?? null );

        if ( null !== $winner_id && null !== $home_id && $winner_id === $home_id ) {
            $highlights['home_class'] = 'winner';
            $highlights['home_tip']   = 'Match winner';
        } elseif ( null !== $winner_id && null !== $away_id && $winner_id === $away_id ) {
            $highlights['away_class'] = 'winner';
            $highlights['away_tip']   = 'Match winner';
        } elseif ( isset( $match->host ) ) {
            if ( 'home' === $match->host ) {
                $highlights['home_class'] = 'host';
                $highlights['home_tip']   = 'Home team';
            } elseif ( 'away' === $match->host ) {
                $highlights['away_class'] = 'host';
                $highlights['away_tip']   = 'Home team';
            }
        }

        return $highlights;
    }

    /**
     * Cast a numeric value to int, or return null when not numeric (including null).
     *
     * @param mixed $value Value.
     *
     * @return int|null
     */
    private function int_or_null( mixed $value ): ?int {
        return is_numeric( $value ) ? (int) $value : null;
    }

    /**
     * Build the admin link to the match for a tournament, cup or league.
     *
     * @param object      $match          Fixture.
     * @param object      $competition    Competition.
     * @param object      $fixture_league League.
     * @param object|null $tournament     Tournament.
     * @param string      $season         Fallback season.
     *
     * @return string
     */
    private function build_match_link( object $match, object $competition, object $fixture_league, ?object $tournament, string $season ): string {
        $match_id     = (string) ( $match->id ?? '' );
        $match_season = (string) ( $match->season ?? $season );
        $match_final  = (string) ( $match->final ?? '' );
        $league_id    = (string) ( $fixture_league->id ?? '' );

        if ( ! empty( $competition->is_tournament ) ) {
            return $this->url_resolver->get_url(
                'tournaments',
                'fixture',
                array(
                    'tournament' => (string) ( $tournament->id ?? '' ),
                    'league'     => $league_id,
                    'edit'       => $match_id,
                    'season'     => $match_season,
                    'final'      => $match_final,
                )
            );
        }
        if ( ! empty( $competition->is_cup ) ) {
            return $this->url_resolver->get_url(
                'cups',
                'match',
                array(
                    'competition_id' => (string) ( $competition->id ?? '' ),
                    'league'         => $league_id,
                    'edit'           => $match_id,
                    'season'         => $match_season,
                    'final'          => $match_final,
                )
            );
        }

        return $this->url_resolver->get_url(
            'leagues',
            'match',
            array(
                'league_id' => $league_id,
                'edit'      => $match_id,
                'season'    => $match_season,
            )
        );
    }
}
