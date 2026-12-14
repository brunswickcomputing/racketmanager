<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Fixture;

use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Services\Tournament_Service;

/**
 * Service to encapsulate fixture link generation logic.
 */
class Fixture_Link_Service implements Fixture_Link_Service_Interface {
    private const string MATCH_URL_PATH = '/match/';
    private const string LEAGUE_URL_PATH = '/league/';
    private const string TOURNAMENT_URL_PATH = '/tournament/';

    private Tournament_Service $tournament_service;

    /**
     * Fixture_Link_Service constructor.
     */
    public function __construct() {
    }

    /**
     * Set the tournament service.
     */
    public function set_tournament_service( Tournament_Service $tournament_service ): void {
        $this->tournament_service = $tournament_service;
    }

    /**
     * Get the fixture link for a fixture.
     */
    public function get_fixture_link( Fixture $fixture, object $league, ?object $home_team, ?object $away_team ): string {
        $type = method_exists( $league, 'get_competition_type' ) ? $league->get_competition_type() : ( $league->competition_type ?? 'league' );

        if ( 'tournament' === $type ) {
            return $this->get_tournament_link( $fixture, $league );
        }

        return $this->resolve_fixture_link( $fixture, $league, $home_team, $away_team );
    }

    /**
     * Get the tournament link for a fixture.
     */
    public function get_tournament_link( Fixture $fixture, object $league ): string {
        $event_id        = method_exists( $league, 'get_event_id' ) ? $league->get_event_id() : ( $league->event_id ?? 0 );
        $tournament_code = $event_id . ',' . $fixture->get_season();
        $league_name     = method_exists( $league, 'get_name' ) ? $league->get_name() : ( $league->name ?? $league->title ?? '' );

        try {
            if ( ! isset( $this->tournament_service ) ) {
                return home_url( self::LEAGUE_URL_PATH . Seo_Slug::encode( $league_name ) . self::MATCH_URL_PATH . $fixture->get_id() . '/' );
            }

            $tournament     = $this->tournament_service->get_tournament( $tournament_code, 'shortcode' );
            $home_team_name = $fixture->get_custom()['home_team_name'] ?? '';
            $away_team_name = $fixture->get_custom()['away_team_name'] ?? '';

            if ( ! empty( $home_team_name ) && ! empty( $away_team_name ) ) {
                return home_url( self::TOURNAMENT_URL_PATH . Seo_Slug::encode( $tournament->name ) . self::MATCH_URL_PATH . Seo_Slug::encode( $league_name ) . '/' . Seo_Slug::encode( $home_team_name ) . '-vs-' . Seo_Slug::encode( $away_team_name ) . '/' . $fixture->get_id() . '/' );
            }
        } catch ( Tournament_Not_Found_Exception ) {
            // Fallback to league link if tournament not found
        }

        return home_url( self::LEAGUE_URL_PATH . Seo_Slug::encode( $league_name ) . self::MATCH_URL_PATH . $fixture->get_id() . '/' );
    }

    /**
     * Resolve fixture link for a fixture.
     */
    public function resolve_fixture_link( Fixture $fixture, object $league, ?object $home_team, ?object $away_team ): string {
        $type = method_exists( $league, 'get_competition_type' ) ? $league->get_competition_type() : ( $league->competition_type ?? 'league' );

        if ( 'box' === $type ) {
            $league_name = method_exists( $league, 'get_name' ) ? $league->get_name() : ( $league->name ?? $league->title ?? '' );
            $url = home_url( self::LEAGUE_URL_PATH );
            $url .= Seo_Slug::encode( $league_name ) . self::MATCH_URL_PATH . $fixture->get_id() . '/';

            return $url;
        }

        return $this->generate_standard_fixture_link( $fixture, $league, $home_team, $away_team );
    }

    /**
     * Generate a standard fixture link for a fixture.
     */
    public function generate_standard_fixture_link( Fixture $fixture, object $league, ?object $home_team, ?object $away_team ): string {
        if ( ! empty( $league->is_championship ) ) {
            $match_ref = $fixture->get_final();
        } else {
            $match_ref = 'day' . $fixture->get_match_day();
        }

        $home_team_name = $home_team && isset( $home_team->team ) && method_exists( $home_team->team, 'get_name' )
            ? $home_team->team->get_name()
            : ( $home_team->name ?? $home_team->title ?? '' );
        $away_team_name = $away_team && isset( $away_team->team ) && method_exists( $away_team->team, 'get_name' )
            ? $away_team->team->get_name()
            : ( $away_team->name ?? $away_team->title ?? '' );

        $league_name = method_exists( $league, 'get_name' ) ? $league->get_name() : ( $league->name ?? $league->title ?? '' );

        if ( ! empty( $home_team_name ) && ! empty( $away_team_name ) && ! empty( $league_name ) ) {
            $url = home_url( self::MATCH_URL_PATH . Seo_Slug::encode( $league_name ) . '/' . $fixture->get_season() . '/' . $match_ref . '/' . Seo_Slug::encode( $home_team_name ) . '-vs-' . Seo_Slug::encode( $away_team_name ) . '/' );
        } else {
            return '';
        }

        if ( $fixture->get_leg() ) {
            $url .= 'leg-' . $fixture->get_leg() . '/';
        }

        return $url;
    }
}
