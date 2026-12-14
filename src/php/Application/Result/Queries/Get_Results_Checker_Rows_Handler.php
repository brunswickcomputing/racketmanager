<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Result\Queries;

use Racketmanager\Application\Result\DTO\Results_Checker_Row;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Result\Results_Checker;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;

/**
 * Loads the records referred to by results checker entries.
 */
final readonly class Get_Results_Checker_Rows_Handler {
    /**
     * @param Fixture_Repository_Interface     $fixture_repository Fixture repository.
     * @param Player_Repository_Interface      $player_repository  Player repository.
     * @param Team_Repository_Interface        $team_repository    Team repository.
     * @param League_Repository_Interface      $league_repository  League repository.
     * @param Fixture_Detail_Service_Interface $fixture_detail_service Fixture detail service.
     */
    public function __construct(
        private Fixture_Repository_Interface $fixture_repository,
        private Player_Repository_Interface $player_repository,
        private Team_Repository_Interface $team_repository,
        private League_Repository_Interface $league_repository,
        private Fixture_Detail_Service_Interface $fixture_detail_service
    ) {
    }

    /**
     * Build rows.
     *
     * @param Results_Checker[] $checkers Entries.
     *
     * @return Results_Checker_Row[]
     */
    public function handle( array $checkers ): array {
        return array_map( fn( Results_Checker $checker ): Results_Checker_Row => $this->row( $checker ), array_values( $checkers ) );
    }

    /**
     * Build one row.
     *
     * @param Results_Checker $checker Entry.
     *
     * @return Results_Checker_Row
     */
    private function row( Results_Checker $checker ): Results_Checker_Row {
        $match  = $this->fixture_repository->find_by_id( $checker->match_id );
        $player = $checker->player_id ? $this->player_repository->find( $checker->player_id ) : null;
        $team   = $this->team_repository->find_by_id( $checker->team_id );

        return new Results_Checker_Row( $checker, $match->date ?? null, $this->match_link( $match ), $this->match_title( $match ), $player, $team );
    }

    /**
     * Link to the result page of a fixture.
     *
     * @param Fixture|null $match Fixture.
     */
    private function match_link( ?Fixture $match ): string {
        if ( ! $match ) {
            return '';
        }
        $details = $this->fixture_detail_service->get_fixture_with_details( $match );

        return ( $details ? $details->link : ( $match->link ?? '' ) ) . 'result/';
    }

    /**
     * Title of a fixture.
     *
     * @param Fixture|null $match Fixture.
     */
    private function match_title( ?Fixture $match ): string {
        if ( ! $match instanceof Fixture ) {
            return '';
        }
        if ( ! empty( $match->fixture_title ) ) {
            return $match->fixture_title;
        }
        $league = ! empty( $match->league_id ) ? $this->league_repository->find_by_id( $match->league_id ) : null;
        if ( ! $league instanceof League ) {
            return '';
        }
        $season = $match->season ?? '';
        $home   = $this->fixture_detail_service->get_team_name_or_placeholder( $match->home_team, $season, $league, $match->final );
        $away   = $this->fixture_detail_service->get_team_name_or_placeholder( $match->away_team, $season, $league, $match->final );

        return ( $home && $away ) ? sprintf( '%s vs %s', $home, $away ) : '';
    }
}
