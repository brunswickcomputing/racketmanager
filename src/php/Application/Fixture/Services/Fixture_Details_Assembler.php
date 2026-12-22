<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Services;

use Racketmanager\Application\Fixture\DTOs\Fixture_Details_DTO;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Enums\Club_Role;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;

/**
 * Assembles and enriches fixture detail data for presentation.
 *
 * Coordinates repository and service dependencies to populate a fixture details
 * data transfer object with related league, event, competition, team, rubber,
 * approver, captain, permission, link, status, and club player information.
 *
 * This class is responsible for gathering the additional domain data required
 * to display or manage a fixture, while leaving persistence and business-rule
 * evaluation to the injected repositories and services.
 */
class Fixture_Details_Assembler {
    private League_Repository_Interface $league_repository;
    private Event_Repository_Interface $event_repository;
    private Competition_Repository_Interface $competition_repository;
    private Team_Repository_Interface $team_repository;
    private Club_Repository_Interface $club_repository;
    private Rubber_Repository_Interface $rubber_repository;
    private League_Team_Repository_Interface $league_team_repository;
    private Player_Repository_Interface $player_repository;
    private Fixture_Link_Service_Interface $link_service;
    private Fixture_Permission_Service_Interface $permission_service;
    private Club_Role_Repository_Interface $club_role_repository;

    /**
     * Initialises the service with required repositories and fixture services.
     *
     * @param League_Repository_Interface          $league_repository League repository dependency.
     * @param Event_Repository_Interface           $event_repository Event repository dependency.
     * @param Competition_Repository_Interface     $competition_repository Competition repository dependency.
     * @param Team_Repository_Interface            $team_repository Team repository dependency.
     * @param Club_Repository_Interface            $club_repository Club repository dependency.
     * @param Rubber_Repository_Interface          $rubber_repository Rubber repository dependency.
     * @param League_Team_Repository_Interface     $league_team_repository League team repository dependency.
     * @param Player_Repository_Interface          $player_repository Player repository dependency.
     * @param Fixture_Link_Service_Interface       $link_service Fixture link service dependency.
     * @param Fixture_Permission_Service_Interface $permission_service Fixture permission service dependency.
     * @param Club_Role_Repository_Interface       $club_role_repository Club role repository dependency.
     *
     * @return void
     */
    public function __construct(
        League_Repository_Interface $league_repository,
        Event_Repository_Interface $event_repository,
        Competition_Repository_Interface $competition_repository,
        Team_Repository_Interface $team_repository,
        Club_Repository_Interface $club_repository,
        Rubber_Repository_Interface $rubber_repository,
        League_Team_Repository_Interface $league_team_repository,
        Player_Repository_Interface $player_repository,
        Fixture_Link_Service_Interface $link_service,
        Fixture_Permission_Service_Interface $permission_service,
        Club_Role_Repository_Interface $club_role_repository
    ) {
        $this->league_repository      = $league_repository;
        $this->event_repository       = $event_repository;
        $this->competition_repository = $competition_repository;
        $this->team_repository        = $team_repository;
        $this->club_repository        = $club_repository;
        $this->rubber_repository      = $rubber_repository;
        $this->league_team_repository = $league_team_repository;
        $this->player_repository      = $player_repository;
        $this->link_service           = $link_service;
        $this->permission_service     = $permission_service;
        $this->club_role_repository   = $club_role_repository;
    }

    /**
     * Enriches a fixture details data transfer object with related fixture context, teams, links, rubbers, approver names, permissions, captain details, status flags, and club player data.
     *
     * @param Fixture_Details_DTO $dto Fixture details data transfer object containing the fixture to enrich.
     *
     * @return Fixture_Details_DTO Enriched fixture details data transfer object.
     */
    public function enrich( Fixture_Details_DTO $dto ): Fixture_Details_DTO {
        $fixture = $dto->fixture;

        // Populate league, event, competition.
        if ( $fixture->get_league_id() ) {
            $dto->league = $this->league_repository->find_by_id( $fixture->get_league_id() );
            if ( $dto->league ) {
                $dto->event = $this->event_repository->find_by_id( $dto->league->get_event_id() );
                if ( $dto->event ) {
                    $dto->competition = $this->competition_repository->find_by_id( $dto->event->get_competition_id() );
                }
            }
        }

        // Load team details.
        $dto->home_team = $this->get_team_details( (int) $fixture->get_home_team(), (int) $fixture->get_league_id(), $fixture->get_season() );
        $dto->away_team = $this->get_team_details( (int) $fixture->get_away_team(), (int) $fixture->get_league_id(), $fixture->get_season() );

        // Set Title.
        if ( $dto->home_team && $dto->away_team ) {
            $dto->fixture_title = sprintf( '%s vs %s', $dto->home_team->team->get_name(), $dto->away_team->team->get_name() );
        }

        // Set Link.
        if ( $dto->league ) {
            $dto->fixture_link = $this->link_service->get_fixture_link(
                $fixture,
                $dto->league,
                $dto->home_team,
                $dto->away_team
            );
            $dto->link         = $dto->fixture_link;
            if ( ! empty( $fixture->get_leg() ) ) {
                $dto->tie_link = $this->link_service->get_tie_link( $fixture, $dto->league, $dto->home_team, $dto->away_team );
            }
        }

        // Load Rubbers.
        $dto->rubbers = $this->rubber_repository->find_by_fixture_id( $fixture->get_id() );

        // Resolve Approver names.
        $home_approver_id = $fixture->get_home_approver();
        if ( $home_approver_id ) {
            $player                  = $this->player_repository->find( $home_approver_id );
            $dto->home_approver_name = $player?->get_fullname();
        }

        $away_approver_id = $fixture->get_away_approver();
        if ( $away_approver_id ) {
            $player                  = $this->player_repository->find( $away_approver_id );
            $dto->away_approver_name = $player?->get_fullname();
        }

        // Add permissions.
        $dto->is_update_allowed = $this->permission_service->is_update_allowed( $fixture );

        // Load Captain details.
        $this->enrich_captain_details( $dto );

        // Status flags.
        $dto->enriched_data['is_knockout'] = ! empty( $fixture->get_final() );

        // Club players for result entry.
        $this->enrich_club_players( $dto );

        return $dto;
    }

    /**
     * Populates club player lists for the home and away fixture teams, filtered by event type and gender, and ensures players already assigned to rubbers are included.
     *
     * @param Fixture_Details_DTO $dto Fixture details data transfer object containing the fixture, event, rubbers, and club player collections to enrich.
     *
     * @return void
     */
    private function enrich_club_players( Fixture_Details_DTO $dto ): void {
        if ( ! $dto->event ) {
            return;
        }

        $fixture   = $dto->fixture;
        $opponents = [ 'home', 'away' ];
        $event     = $dto->event;
        $type      = $event instanceof Event ? $event->get_type() : ( $event->type ?? '' );
        $genders   = $this->resolve_required_genders( $type );

        foreach ( $opponents as $opponent ) {
            $dto->club_players[ $opponent ] = [
                'm' => [],
                'f' => [],
            ];

            $team_id = 'home' === $opponent ? (int) $fixture->get_home_team() : (int) $fixture->get_away_team();
            $club_id = $this->get_team_club_id( $team_id );
            if ( null === $club_id ) {
                continue;
            }

            foreach ( $genders as $gender ) {
                $dto->club_players[ $opponent ][ $gender ] = $this->get_club_players_by_gender( $club_id, $gender );
            }
        }

        $this->append_rubber_assigned_players( $dto, $opponents );
    }

    /**
     * Resolves the required player genders based on the event type.
     *
     * @param string $type Event type code.
     *
     * @return string[] List of gender codes ('m', 'f', or both).
     */
    private function resolve_required_genders( string $type ): array {
        return match ( $type ) {
            'BD', 'MD', 'MS', 'BS' => [ 'm' ],
            'GD', 'WD', 'WS', 'GS' => [ 'f' ],
            default                => [ 'm', 'f' ],
        };
    }

    /**
     * Resolves the club ID associated with a team ID.
     *
     * @param int $team_id Team ID.
     *
     * @return int|null Club ID or null if not found.
     */
    private function get_team_club_id( int $team_id ): ?int {
        if ( 0 === $team_id ) {
            return null;
        }

        $team = $this->team_repository->find_by_id( $team_id );
        if ( ! $team || ! $team->get_club_id() ) {
            return null;
        }

        return (int) $team->get_club_id();
    }

    /**
     * Retrieves and maps active club players for a specific gender.
     *
     * @param int    $club_id Club ID.
     * @param string $gender Gender code ('m' or 'f').
     *
     * @return array List of Player objects.
     */
    private function get_club_players_by_gender( int $club_id, string $gender ): array {
        $players_details = $this->player_repository->find_club_players_with_details( $club_id, null, $gender, 'active' );

        return array_values(
            array_filter(
                array_map(
                    function ( $p_obj ) {
                        $player = $this->player_repository->find( $p_obj->user_id );
                        $player?->set_id( $p_obj->registration_id );
                        return $player;
                    },
                    $players_details
                )
            )
        );
    }

    /**
     * Ensures players already assigned to rubbers are included in the club players list and re-sorts alphabetically.
     *
     * @param Fixture_Details_DTO $dto Fixture details DTO.
     * @param string[]            $opponents List of opponent sides ('home', 'away').
     *
     * @return void
     */
    private function append_rubber_assigned_players( Fixture_Details_DTO $dto, array $opponents ): void {
        if ( empty( $dto->rubbers ) ) {
            return;
        }

        foreach ( $dto->rubbers as $rubber ) {
            foreach ( $opponents as $opponent ) {
                $assigned_players = $rubber->players[ $opponent ] ?? [];
                foreach ( $assigned_players as $player_dto ) {
                    if ( $player_dto ) {
                        $this->append_single_assigned_player( $dto, $opponent, $player_dto );
                    }
                }
            }
        }

        $this->sort_club_players_alphabetically( $dto, $opponents );
    }

    /**
     * Appends an assigned rubber player to the club players list if not already present.
     *
     * @param Fixture_Details_DTO $dto Fixture details DTO.
     * @param string              $opponent Opponent side ('home', 'away').
     * @param object              $player_dto Player DTO from rubber.
     *
     * @return void
     */
    private function append_single_assigned_player( Fixture_Details_DTO $dto, string $opponent, object $player_dto ): void {
        $gender = strtolower( $player_dto->gender ?? 'm' );

        $dto->club_players[ $opponent ][ $gender ] ??= [];

        $reg_id = $player_dto->registration_id;
        foreach ( $dto->club_players[ $opponent ][ $gender ] as $existing_player ) {
            if ( $existing_player->get_id() === $reg_id ) {
                return;
            }
        }

        $player = $this->player_repository->find( $player_dto->user_id );
        if ( $player ) {
            $player->set_id( $reg_id );
            $dto->club_players[ $opponent ][ $gender ][] = $player;
        }
    }

    /**
     * Sorts club players alphabetically by full name for specified opponents.
     *
     * @param Fixture_Details_DTO $dto Fixture details DTO.
     * @param string[]            $opponents List of opponent sides.
     *
     * @return void
     */
    private function sort_club_players_alphabetically( Fixture_Details_DTO $dto, array $opponents ): void {
        foreach ( $opponents as $opponent ) {
            foreach ( [ 'm', 'f' ] as $gender ) {
                if ( ! empty( $dto->club_players[ $opponent ][ $gender ] ) ) {
                    usort(
                        $dto->club_players[ $opponent ][ $gender ],
                        fn( $a, $b ) => strcmp( $a->get_fullname(), $b->get_fullname() )
                    );
                }
            }
        }
    }

    /**
     * Enriches fixture details with home and away captain contact information.
     *
     * @param Fixture_Details_DTO $dto Fixture details data transfer object to update.
     *
     * @return void
     */
    private function enrich_captain_details( Fixture_Details_DTO $dto ): void {
        $fixture   = $dto->fixture;
        $league_id = (int) $fixture->get_league_id();
        $season    = $fixture->get_season();

        $opponents = [ 'home', 'away' ];
        foreach ( $opponents as $opponent ) {
            $team_id = 'home' === $opponent ? (int) $fixture->get_home_team() : (int) $fixture->get_away_team();
            if ( 0 === $team_id ) {
                continue;
            }

            $league_team = $this->league_team_repository->find_by_team_league_and_season( $team_id, $league_id, (int) $season );
            if ( $league_team ) {
                $captain_id = $league_team->get_captain();
                if ( $captain_id ) {
                    $player = $this->player_repository->find( $captain_id );
                    if ( 'home' === $opponent ) {
                        $dto->home_captain_name      = $player?->get_fullname();
                        $dto->home_captain_contactno = $player?->get_contactno() ?? null;
                        $dto->home_captain_email     = $player?->get_email() ?? null;
                    } else {
                        $dto->away_captain_name      = $player?->get_fullname();
                        $dto->away_captain_contactno = $player?->get_contactno() ?? null;
                        $dto->away_captain_email     = $player?->get_email() ?? null;
                    }
                }
            }
        }
    }

    /**
     * Retrieves team details for a league season, including club, match secretary, and withdrawal status.
     *
     * @param int    $team_id Team identifier.
     * @param int    $league_id League identifier.
     * @param string $season Season value used to locate the league team record.
     *
     * @return Team_Details_DTO|null Team details DTO, or null when the team identifier is empty or the team cannot be found.
     */
    private function get_team_details( int $team_id, int $league_id, string $season ): ?Team_Details_DTO {
        if ( 0 === $team_id ) {
            return null;
        }

        $team = $this->team_repository->find_by_id( $team_id );
        if ( ! $team ) {
            return null;
        }

        $club        = $this->club_repository->find_by_id( $team->get_club_id() );
        $league_team = $this->league_team_repository->find_by_team_league_and_season( $team_id, $league_id, (int) $season );

        $match_secretary = null;
        if ( $club ) {
            $roles = $this->club_role_repository->search(
                array(
                    'club' => $club->get_id(),
                    'role' => Club_Role::MATCH_SECRETARY->value,
                )
            );
            foreach ( $roles as $role ) {
                if ( $role->get_user_id() ) {
                    $match_secretary = $this->player_repository->find( $role->get_user_id() );
                    break;
                }
            }
        }

        return new Team_Details_DTO(
            $team,
            $club,
            $match_secretary,
            $league_team && $league_team->get_status() === 'withdrawn'
        );
    }
}
