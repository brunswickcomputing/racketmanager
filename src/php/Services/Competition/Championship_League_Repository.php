<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Competition;

use Closure;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Tournament\Championship_Settings;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Services\Championship_Factory;

/** Read-side championship composition; persistence remains in the wrapped repository. */
final class Championship_League_Repository implements League_Repository_Interface {
    public function __construct(
        private readonly League_Repository_Interface $repository,
        private readonly ?Closure $league_query_service_resolver = null
    ) {}

    private function compose( ?League $league ): ?League {
        if ( null !== $league && 'championship' === ( $league->mode ?? '' ) && null === $league->championship ) {
            $settings = Championship_Settings::from_array( isset( $league->settings ) ? (array) $league->settings : array() );
            $factory  = new Championship_Factory( $this, $this->league_query_service_resolver );
            $league->set_championship( $factory->create( $league, $settings ) );
        }
        return $league;
    }

    public function find_by_id( $id ): ?League { return $this->compose( $this->repository->find_by_id( $id ) ); }
    public function find_by_name( string $name ): ?League { return $this->compose( $this->repository->find_by_name( $name ) ); }
    public function find_by_title( string $title ): ?League { return $this->compose( $this->repository->find_by_title( $title ) ); }
    public function find_all( array $args = array() ): array {
        return array_map( fn( League $league ): League => $this->compose( $league ), $this->repository->find_all( $args ) );
    }

    public function save( object $entity ): bool|int { return $this->repository->save( $entity ); }
    public function delete( int $id ): bool { return $this->repository->delete( $id ); }
    public function find_next_sequence_number( string $event_name ): int { return $this->repository->find_next_sequence_number( $event_name ); }
    public function get_by_event_id( ?int $event_id, ?int $season = null ): array { return $this->repository->get_by_event_id( $event_id, $season ); }
    public function get_lowest_league_id_by_event( int $event_id ): ?int { return $this->repository->get_lowest_league_id_by_event( $event_id ); }
    public function update_title_and_sequence( int $id, string $title, ?string $sequence = null ): bool { return $this->repository->update_title_and_sequence( $id, $title, $sequence ); }
    public function delete_league_teams( int $league_id ): bool { return $this->repository->delete_league_teams( $league_id ); }
    public function delete_team( int $league_id, int $team_id, string $season ): bool { return $this->repository->delete_team( $league_id, $team_id, $season ); }
    public function withdraw_team( int $league_id, int $team_id, string $season ): bool { return $this->repository->withdraw_team( $league_id, $team_id, $season ); }
    public function get_match_day( int $league_id, string $season, string $type ): ?int { return $this->repository->get_match_day( $league_id, $season, $type ); }
    public function query_league_teams( int $league_id, array $args, bool $count = false ): array|int { return $this->repository->query_league_teams( $league_id, $args, $count ); }
    public function add_team_to_league( int $league_id, int $team_id, string $season, ?string $rank = null, ?string $status = null, int $profile = 1 ): bool|int { return $this->repository->add_team_to_league( $league_id, $team_id, $season, $rank, $status, $profile ); }
    public function get_team_details( int $league_id, int $team_id, string $season ): ?object { return $this->repository->get_team_details( $league_id, $team_id, $season ); }
    public function get_rank( int $league_id, string $season, int $team_id ): ?int { return $this->repository->get_rank( $league_id, $season, $team_id ); }
    public function get_status( int $league_id, string $season, int $team_id ): ?string { return $this->repository->get_status( $league_id, $season, $team_id ); }
    public function update_standings_manually( int $league_id, string $season, int $team_id, array $points, array $matches ): bool { return $this->repository->update_standings_manually( $league_id, $season, $team_id, $points, $matches ); }
    public function update_team_standings( int $league_id, string $season, int $team_id, array $data ): bool { return $this->repository->update_team_standings( $league_id, $season, $team_id, $data ); }
    public function query_players( int $league_id, array $args, bool $count = false ): array|int { return $this->repository->query_players( $league_id, $args, $count ); }
    public function get_player_team( int $league_id, array $args ): ?object { return $this->repository->get_player_team( $league_id, $args ); }
    public function update_seasons( int $league_id, array $seasons ): bool { return $this->repository->update_seasons( $league_id, $seasons ); }
    public function query_matches( int $league_id, array $query_args, bool $count = false ): array|int { return $this->repository->query_matches( $league_id, $query_args, $count ); }
    public function find_names(): array { return $this->repository->find_names(); }
    public function get_league_standings( array $args = array() ): array { return $this->repository->get_league_standings( $args ); }
}
