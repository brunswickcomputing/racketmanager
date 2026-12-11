<?php
/**
 * Fixture_Relation_Loader class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Services
 */

declare( strict_types=1 );

namespace Racketmanager\Services\Fixture;

use Racketmanager\Application\Fixture\Ports\Fixture_Relation_Loader_Interface;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Team_Resolver_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use stdClass;
use Throwable;

/**
 * Loads the relations (league and home/away team read data) of a Fixture aggregate.
 *
 * The Fixture entity is a plain aggregate. Relation loading lives here so that the
 * entity carries no repository or service collaborators.
 */
readonly class Fixture_Relation_Loader implements Fixture_Relation_Loader_Interface {
    /**
     * Create the loader with optional league repository and team resolver dependencies.
     *
     * @param League_Repository_Interface|null     $league_repository Repository used to resolve league data.
     * @param Fixture_Team_Resolver_Interface|null $team_resolver Resolver used to attach fixture team data.
     *
     * @return void
     */
    public function __construct(
        private ?League_Repository_Interface $league_repository = null,
        private ?Fixture_Team_Resolver_Interface $team_resolver = null
    ) {
    }

    /**
     * Hydrates the fixture with its league and team data.
     *
     * This method mutates and returns the same {@see Fixture} instance after loading
     * the related league and teams.
     *
     * @param Fixture $fixture The fixture to hydrate.
     *
     * @return Fixture The hydrated fixture.
     *
     * @throws Throwable If loading the league or teams fails.
     */
    public function load( Fixture $fixture ): Fixture {
        $this->load_league( $fixture );
        $this->load_teams( $fixture );

        return $fixture;
    }

    /**
     * Loads the fixture's league from the repository when it is missing.
     *
     * Mutates the given fixture by assigning the resolved league when a league ID is available,
     * and silently ignores repository lookup failures.
     *
     * @param Fixture $fixture Fixture to enrich with its league.
     *
     * @return Fixture The same fixture instance.
     */
    public function load_league( Fixture $fixture ): Fixture {
        if ( null !== $fixture->get_league() || ! $fixture->get_league_id() || ! $this->league_repository ) {
            return $fixture;
        }
        $league = $this->league_repository->find_by_id( $fixture->get_league_id() );
        if ( is_object( $league ) ) {
            $fixture->set_league( $league );
        }

        return $fixture;
    }

    /**
     * Hydrates the fixture with resolved home and away team data.
     *
     * This method mutates and returns the same {@see Fixture} instance, and skips hydration
     * when no team resolver is configured or teams have already been loaded.
     *
     * @param Fixture $fixture The fixture whose teams should be loaded.
     *
     * @return Fixture The fixture with loaded teams, or the unchanged fixture when loading is skipped.
     *
     * @throws Throwable If resolving team details or building team instances fails.
     */
    public function load_teams( Fixture $fixture ): Fixture {
        if ( ! $this->team_resolver || ! empty( $fixture->get_loaded_teams() ) ) {
            return $fixture;
        }
        $home_ref = $fixture->get_home_team();
        $away_ref = $fixture->get_away_team();

        $fixture->set_teams(
            array(
                'home' => $this->build_team( $home_ref, $this->resolve_details( $home_ref ) ),
                'away' => $this->build_team( $away_ref, $this->resolve_details( $away_ref ) ),
            )
        );

        return $fixture;
    }

    /**
     * Resolves team details from a numeric team ID or team reference string.
     *
     * Empty references and resolver failures are treated as unresolved teams and return null.
     *
     * @param int|string|null $team_ref The team ID or reference string to resolve.
     *
     * @return Team_Details_DTO|null The resolved team details, or null when unavailable.
     */
    private function resolve_details( int|string|null $team_ref ): ?Team_Details_DTO {
        if ( empty( $team_ref ) ) {
            return null;
        }
        try {
            return is_numeric( $team_ref )
                ? $this->team_resolver->get_team_details( (int) $team_ref )
                : $this->team_resolver->derive_team_details( (string) $team_ref );
        } catch ( Throwable ) {
            return null;
        }
    }

    /**
     * Builds a presentation object for a team reference and optional team details.
     *
     * The team reference "-1" is treated as a bye, missing team names fall back to
     * "Unknown", and the team type falls back to "T" for numeric references or "P"
     * otherwise.
     *
     * @param int|string|null       $team_ref The team identifier or reference to expose on the returned object.
     * @param Team_Details_DTO|null $details Optional team, club, player, captain, match, and withdrawal details.
     *
     * @return stdClass The constructed team presentation object.
     *
     * @throws Throwable If translation or a team or club accessor fails.
     */
    private function build_team( int|string|null $team_ref, ?Team_Details_DTO $details ): object {
        $team = $details?->team;
        $club = $details?->club;
        if ( '-1' === (string) $team_ref ) {
            $name = __( 'Bye', 'racketmanager' );
        } else {
            $name = (string) $team?->get_name();
            $name = '' !== $name ? $name : __( 'Unknown', 'racketmanager' );
        }

        $obj        = new stdClass();
        $obj->id    = $team_ref;
        $obj->title = $name;
        $obj->name  = $name;
        if ( is_numeric( $team_ref ) ) {
            $obj->team_type = $team && method_exists( $team, 'get_team_type' ) ? $team->get_team_type() : ( 'T' );
        } else {
            $obj->team_type = $team && method_exists( $team, 'get_team_type' ) ? $team->get_team_type() : ( 'P' );
        }
        $obj->club            = new stdClass();
        $obj->club->id        = $club?->get_id();
        $obj->club->shortcode = $club && method_exists( $club, 'get_shortcode' ) ? $club->get_shortcode() : '';
        $obj->players         = $details->players ?? array();
        $obj->player          = $obj->players;
        $obj->captain         = $details->captain ?? '';
        $obj->contactemail    = $details->captain_email ?? '';
        $obj->contactno       = $details->captain_tel ?? '';
        $obj->match_day       = $details->match_day ?? '';
        $obj->match_time      = $details->match_time ?? '';
        $obj->is_withdrawn    = $details->is_withdrawn ?? false;

        return $obj;
    }
}
