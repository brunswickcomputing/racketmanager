<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Tournament\DTOs\Tournament_Matches_Result;
use Racketmanager\Application\Tournament\Ports\Tournament_Fixture_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;

/**
 * Get Tournament Matches Handler.
 */
class Get_Tournament_Matches_Handler {
    /**
     * Construct.
     *
     * @param Tournament_Fixture_Query_Interface $tournament_fixture Tournament fixture.
     * @param Tournament_Lookup_Interface        $tournament_lookup Tournament lookup.
     */
    public function __construct(
        private readonly Tournament_Fixture_Query_Interface $tournament_fixture,
        private readonly Tournament_Lookup_Interface $tournament_lookup
    ) {}

    /**
     * Handle.
     *
     * @param Get_Tournament_Matches_Query $query Query.
     *
     * @return Tournament_Matches_Result
     */
    public function handle( Get_Tournament_Matches_Query $query ): Tournament_Matches_Result {
        if ( ! $query->tournament_id ) {
            return Tournament_Matches_Result::error( Query_Error::TOURNAMENT_NOT_FOUND->value );
        }

        try {
            $tournament = $this->tournament_lookup->get_tournament( $query->tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            return Tournament_Matches_Result::error( $e->getMessage() );
        }

        $fixture_dates = $this->tournament_fixture->get_fixture_dates_for_tournament( $tournament );
        $fixture_date  = $query->match_date;

        if ( empty( $fixture_date ) && ! empty( $fixture_dates ) ) {
            $fixture_date = end( $fixture_dates );
        }

        $tournament_fixtures = $this->tournament_fixture->get_fixtures_by_date_for_tournament( $tournament, $fixture_date );

        return new Tournament_Matches_Result(
            tournament: $tournament,
            fixture_dates: $fixture_dates,
            fixture_date: $fixture_date ?: null,
            tournament_fixtures: $tournament_fixtures,
            tab: 'matches',
            template: $query->template
        );
    }
}
