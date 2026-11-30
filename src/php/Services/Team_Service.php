<?php
declare( strict_types=1 );
/**
 * Team_Service class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Services
 */

namespace Racketmanager\Services;

use Racketmanager\Application\Club\Club_Message_Lookup;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Competition\Competition_Message_Lookup;
use Racketmanager\Application\Team\Team_Message_Lookup;
use Racketmanager\Application\Tournament\Tournament_Message_Lookup;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\DTO\Team\Team_Fixture_Settings_DTO;
use Racketmanager\Domain\Fixture\Fixture_Team_Resolver_Interface;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Team\Team_Factory;
use Racketmanager\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Exceptions\Team_Not_Found_Exception;
use Racketmanager\Repositories\Club_Repository;
use Racketmanager\Repositories\Event_Repository;
use Racketmanager\Repositories\Interfaces\Fixture_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Team_Repository_Interface;
use Racketmanager\Application\Common\Event_Type_Lookup;
use Racketmanager\Application\Common\Match_Day_Lookup;
use Racketmanager\Domain\Competition\Final_Round_Lookup;
use WP_Error;

/**
 * Class to implement the Team Management Service
 */
class Team_Service implements Fixture_Team_Resolver_Interface, Team_Service_Interface {
    private Team_Repository_Interface $team_repository;
    private Club_Repository $club_repository;
    private Event_Repository $event_repository;
    private Event_Query_Service $event_query_service;
    private Player_Service $player_service;
    private Fixture_Repository_Interface $fixture_repository;

    /**
     * Constructor
     *
     */
    public function __construct(
        Team_Repository_Interface $team_repository,
        Club_Repository $club_repository,
        Event_Repository $event_repository,
        Player_Service $player_service,
        Fixture_Repository_Interface $fixture_repository,
        Event_Query_Service $event_query_service
    ) {
        $this->team_repository    = $team_repository;
        $this->club_repository    = $club_repository;
        $this->event_repository   = $event_repository;
        $this->player_service     = $player_service;
        $this->fixture_repository = $fixture_repository;
        $this->event_query_service = $event_query_service;
    }

    /**
     * Get Team ID for a given title/name
     *
     * @param string $title
     *
     * @return int|null
     */
    public function get_team_id( string $title ): ?int {
        return $this->team_repository->find_id_by_name( $title );
    }

    /**
     * Get teams for a club
     *
     * @param int|null $club_id
     * @param string|null $type
     *
     * @return array
     */
    public function get_teams_for_club( ?int $club_id, ?string $type = null ): array {
        if ( ! $this->club_repository->find_by_id( $club_id ) ) {
            throw new Club_Not_Found_Exception( Club_Message_Lookup::club_not_found( $club_id ) );
        }

        return $this->team_repository->find_by_club( $club_id, $type );
    }

    /**
     * Get player teams
     *
     * @param string|null $type
     *
     * @return array
     */
    public function get_player_teams( ?string $type ): array {
        $team_types = Event_Type_Lookup::all();
        if ( empty( $team_types[ $type ] ) ) {
            throw new Invalid_Argument_Exception( __( 'Team type not found', 'racketmanager' ) );
        }
        return $this->team_repository->find_for_players( $type );
    }

    /**
     * Get team details
     *
     * @param int|string|null $team_id
     *
     * @return Team_Details_DTO
     */
    public function get_team_details( int|string|null $team_id ): Team_Details_DTO {
        if ( ! $team_id ) {
            throw new Invalid_Argument_Exception( esc_html( Team_Message_Lookup::invalid_team_id() ) );
        }
        $team = $this->team_repository->find_by_id( $team_id );
        if ( ! $team ) {
            throw new Team_Not_Found_Exception( esc_html( Team_Message_Lookup::team_not_found( (string) $team_id ) ) );
        }

        if ( - 1 === (int) $team->get_id() ) {
            return new Team_Details_DTO( $team, null, null );
        }

        $club = $this->club_repository->find_by_id( $team->get_club_id() );
        if ( ! $club ) {
            throw new Club_Not_Found_Exception( esc_html( Team_Message_Lookup::club_not_found( $team->get_club_id() ) ) );
        }
        $match_secretary = $this->player_service->get_match_secretary_details( $club->get_id() );

        return new Team_Details_DTO( $team, $club, $match_secretary );
    }

    /**
     * Get the latest team fixture settings for an event
     *
     * @param int|null $team_id
     * @param int|null $event_id
     *
     * @return Team_Fixture_Settings_DTO
     */
    public function get_latest_team_details_for_event( ?int $team_id, ?int $event_id = null ): Team_Fixture_Settings_DTO {
        $team = $this->team_repository->find_by_id( $team_id );
        if ( ! $team ) {
            throw new Team_Not_Found_Exception( esc_html( Team_Message_Lookup::team_not_found( $team->$team_id ) ) );
        }
        $event = $this->event_repository->find_by_id( $event_id );
        if ( ! $event ) {
            throw new Event_Not_Found_Exception( esc_html( Tournament_Message_Lookup::event_not_found( $team->$event_id ) ) );
        }
        $team_info = $this->team_repository->find_team_settings_for_event( $team_id, $event_id );
        if ( ! $team_info ) {
            throw new Team_Not_Found_Exception( esc_html( Team_Message_Lookup::team_not_found( $team->$team_id ) ) );
        }

        return $team_info;
    }

    public function amend_team_for_club( ?string $team_id, ?int $club_id, ?string $type ): bool|WP_Error {
        try {
            $club = $this->club_repository->find_by_id( $club_id );
            $team = $this->get_team_by_id( $team_id );
        } catch ( Club_Not_Found_Exception $e ) {
            throw new Club_Not_Found_Exception( $e->getMessage() );
        } catch ( Team_Not_Found_Exception $e ) {
            throw new Team_Not_Found_Exception( $e->getMessage() );
        }
        $type_name = match ( substr( $type, 0, 1 ) ) {
            'B' => __( 'Boys', 'racketmanager' ),
            'G' => __( 'Girls', 'racketmanager' ),
            'W' => __( 'Ladies', 'racketmanager' ),
            'M' => __( 'Mens', 'racketmanager' ),
            'X' => __( 'Mixed', 'racketmanager' ),
            default => null,
        };
        if ( empty( $type_name ) ) {
            throw new Invalid_Argument_Exception( esc_html( Team_Message_Lookup::invalid_team_type() ) );
        }
        $name_parts = explode( ' ', $team->get_name() );
        if ( $type === $team->get_type() ) {
            $sequence_number = end( $name_parts );
        } else {
            $sequence_number = $this->team_repository->find_next_sequence_number( $club->get_shortcode(), $type_name );
        }
        $name = $club->get_shortcode() . ' ' . $type_name . ' ' . $sequence_number;
        $team->set_name( $name );
        $team->set_type( $type );
        $team->set_club_id( $club_id );
        $team->set_stadium( $club->get_shortcode() );

        return $this->team_repository->save( $team );
    }

    /**
     * Get a team by id
     *
     * @param string|int|null $team_id
     *
     * @return Team
     */
    public function get_team_by_id( null|string|int $team_id ): Team {
        $team = $this->team_repository->find_by_id( $team_id );
        if ( ! $team ) {
            throw new Team_Not_Found_Exception( esc_html( Team_Message_Lookup::team_not_found( (string) $team_id ) ) );
        }

        return $team;
    }

    /**
     * Delete a team, cascading to its fixtures in a transaction.
     *
     * @param int|string|null $team_id
     * @return bool
     */
    public function delete_team( int|string|null $team_id ): bool {
        if ( ! $team_id ) {
            return false;
        }
        return $this->team_repository->delete_with_fixtures( (int) $team_id, $this->fixture_repository );
    }

    /**
     * Update team settings and captain contact details for an event.
     *
     * @param int $team_id
     * @param int $event_id
     * @param int $captain
     * @param string $contactno
     * @param string $contactemail
     * @param int|null $matchday
     * @param string|null $matchtime
     * @return false|string|null
     */
    public function update_team_event(
        int $team_id,
        int $event_id,
        int $captain,
        string $contactno,
        string $contactemail,
        ?int $matchday = null,
        ?string $matchtime = null
    ): false|string|null {
        $event = $this->event_repository->find_by_id( $event_id );
        if ( ! $event ) {
            throw new Event_Not_Found_Exception( esc_html( Competition_Message_Lookup::event_not_found( $event_id ) ) );
        }

        $match_day = is_null( $matchday ) ? '' : Match_Day_Lookup::label( (string) $matchday );
        $current   = $this->event_query_service->get_team_info( $event, $team_id );
        $updates   = false;
        $msg       = null;

        if ( $current && ( (int) $current->captain_id !== $captain || (string) $current->match_day !== $match_day || (string) $current->match_time !== (string) $matchtime ) ) {
            if ( $captain && ( ( ! empty( $event->competition->is_team_entry ) && $match_day && $matchtime ) || ! empty( $event->competition->is_player_entry ) ) ) {
                $saved = $this->team_repository->update_event_settings( $team_id, $event_id, (string) $event->get_season(), (string) $captain, $match_day, $matchtime );
                if ( $saved ) {
                    $updates = true;
                } else {
                    $msg = __( 'Team update error', 'racketmanager' );
                }
            } else {
                $msg = __( 'Team details missing', 'racketmanager' );
            }
        }

        if ( $current && ( (string) $current->contactno !== $contactno || (string) $current->contactemail !== $contactemail ) ) {
            try {
                $player = $this->player_service->get_player( $captain );
                $contact_updates = $this->player_service->update_contact_details( $captain, $contactno, $contactemail );
                if ( ! $contact_updates ) {
                    $msg = __( 'Error updating team contact', 'racketmanager' );
                } else {
                    $updates = true;
                }
            } catch ( Player_Not_Found_Exception ) {
                $msg = __( 'Player not found', 'racketmanager' );
            }
        }

        if ( $updates ) {
            $msg = __( 'Team updated', 'racketmanager' );
        } elseif ( empty( $msg ) ) {
            $msg = __( 'No updates', 'racketmanager' );
        }

        return $msg;
    }

    /**
     * Get club teams for a given league type.
     *
     * @param string $league_type
     * @return array<int,object>
     */
    public function get_club_teams( string $league_type ): array {
        $teams = array();

        $clubs = $this->club_repository->find_all(
            array(
                'type' => 'affiliated',
            )
        );

        if ( is_array( $clubs ) ) {
            foreach ( $clubs as $club_id ) {
                $club_obj = $this->club_repository->find_by_id( $club_id );
                if ( ! $club_obj ) {
                    continue;
                }

                $club_teams = $this->team_repository->find_by_club( $club_obj->get_id(), $league_type );
                if ( $club_teams ) {
                    foreach ( $club_teams as $team ) {
                        $teams[] = $team;
                    }
                }
            }
        }

        return $teams;
    }

    public function derive_team_details( string $team_ref ): null|Team_Details_DTO {
        $team  = explode( '_', $team_ref );
        if ( empty( $team ) ) {
            return null;
        }
        if ( count( $team ) === 2 ) {
            $team_name = sprintf( __( 'Team rank %s', 'racketmanager' ), $team[0] );
        } else {
            $final = $team[1] ?? null;
            if ( empty( $final ) ) {
                // Handle case like 1_semi-final_1 where 1 means Winner, 2 means Loser
                // Or cases where it's not a round key but just something else
                return null;
            }

            $type = match ( $team[0] ) {
                '1' => __( 'Winner', 'racketmanager' ),
                '2' => __( 'Loser', 'racketmanager' ),
                default => null
            };
            $round_name = Final_Round_Lookup::name( $final, '__' ) ?: '';
            $match_num  = $team[2] ?? '';

            /* translators: %1$s: type (Winner/Loser), %2$s: round name, %3$s: match number */
            $team_name = sprintf( __( '%1$s %2$s %3$s', 'racketmanager' ), $type, $round_name, $match_num );
        }
        $new_team = Team_Factory::from_array(
            array(
                'title'    => $team_name,
                'team_ref' => $team_ref,
            )
        );
        return new Team_Details_DTO( $new_team, null, null );
    }

}
