<?php
declare( strict_types=1 );

namespace Racketmanager\Services;

use Exception;
use Racketmanager\Infrastructure\Wordpress\Messages\Club_Message_Lookup;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Messages\Competition_Message_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Team_Message_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Tournament_Message_Lookup;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\DTO\Team\Team_Fixture_Settings_DTO;
use Racketmanager\Domain\Fixture\Fixture_Team_Resolver_Interface;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Team\Team_Factory;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Team\Exceptions\Team_Not_Found_Exception;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Messages\Event_Type_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Day_Lookup;
use Racketmanager\Domain\Competition\Final_Round_Lookup;

/**
 * Service responsible for team-related application operations.
 *
 * Coordinates team repository access with club, event, player, and fixture services
 * to retrieve, validate, amend, delete, and update team data. Provides domain-level
 * handling for team lookup, club membership, player team lists, event fixture settings,
 * captain contact details, and fixture-aware team deletion.
 *
 * @package Racketmanager\Services
 */
class Team_Service implements Fixture_Team_Resolver_Interface, Team_Service_Interface {
    private Team_Repository_Interface $team_repository;
    private Club_Repository_Interface $club_repository;
    private Event_Repository_Interface $event_repository;
    private Event_Query_Service $event_query_service;
    private Player_Service $player_service;
    private Fixture_Repository_Interface $fixture_repository;

    /**
     * Initialises the service with required repositories and services.
     *
     * @param Team_Repository_Interface    $team_repository Team repository.
     * @param Club_Repository_Interface    $club_repository Club repository.
     * @param Event_Repository_Interface   $event_repository Event repository.
     * @param Player_Service               $player_service Player service.
     * @param Fixture_Repository_Interface $fixture_repository Fixture repository.
     * @param Event_Query_Service          $event_query_service Event query service.
     *
     * @return void
     */
    public function __construct(
        Team_Repository_Interface $team_repository,
        Club_Repository_Interface $club_repository,
        Event_Repository_Interface $event_repository,
        Player_Service $player_service,
        Fixture_Repository_Interface $fixture_repository,
        Event_Query_Service $event_query_service
    ) {
        $this->team_repository     = $team_repository;
        $this->club_repository     = $club_repository;
        $this->event_repository    = $event_repository;
        $this->player_service      = $player_service;
        $this->fixture_repository  = $fixture_repository;
        $this->event_query_service = $event_query_service;
    }

    /**
     * Get a team id by title.
     *
     * @param string $title Team name.
     *
     * @return int|null
     */
    public function get_team_id( string $title ): ?int {
        return $this->team_repository->find_id_by_name( $title );
    }

    /**
     * Get teams for a club
     *
     * @param int|null    $club_id Club id.
     * @param string|null $type Type of team.
     *
     * @return array
     * @throws Club_Not_Found_Exception If no club is found for the given identifier.
     */
    public function get_teams_for_club( ?int $club_id, ?string $type = null ): array {
        if ( ! $this->club_repository->find_by_id( $club_id ) ) {
            throw new Club_Not_Found_Exception( esc_html( Club_Message_Lookup::club_not_found( $club_id ) ) );
        }

        return $this->team_repository->find_by_club( $club_id, $type );
    }

    /**
     * Get player teams
     *
     * @param string|null $type Team type.
     *
     * @return array
     * @throws Invalid_Argument_Exception If team type is not found.
     */
    public function get_player_teams( ?string $type ): array {
        $team_types = Event_Type_Lookup::all();
        if ( empty( $team_types[ $type ] ) ) {
            throw new Invalid_Argument_Exception( esc_html__( 'Team type not found', 'racketmanager' ) );
        }
        return $this->team_repository->find_for_players( $type );
    }

    /**
     * Get team details
     *
     * @param int|string|null $team_id Team id.
     *
     * @return Team_Details_DTO
     * @throws Team_Not_Found_Exception If team is not found.
     * @throws Club_Not_Found_Exception If club is not found.
     * @throws Invalid_Argument_Exception If team id is invalid.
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
     * @param int|null $team_id Team id.
     * @param int|null $event_id Event id.
     *
     * @return Team_Fixture_Settings_DTO
     * @throws Team_Not_Found_Exception If team is not found.
     * @throws Event_Not_Found_Exception If event is not found.
     */
    public function get_latest_team_details_for_event( ?int $team_id, ?int $event_id = null ): Team_Fixture_Settings_DTO {
        $team = $this->team_repository->find_by_id( $team_id );
        if ( ! $team ) {
            throw new Team_Not_Found_Exception( esc_html( Team_Message_Lookup::team_not_found( $team_id ) ) );
        }
        $event = $this->event_repository->find_by_id( $event_id );
        if ( ! $event ) {
            throw new Event_Not_Found_Exception( esc_html( Tournament_Message_Lookup::event_not_found( $event_id ) ) );
        }
        $team_info = $this->team_repository->find_team_settings_for_event( $team_id, $event_id );
        if ( ! $team_info ) {
            throw new Team_Not_Found_Exception( esc_html( Team_Message_Lookup::team_not_found( $team_id ) ) );
        }

        return $team_info;
    }

    /**
     * Amend a team for a club.
     *
     * @param string|null $team_id Team identifier.
     * @param int|null    $club_id Club identifier.
     * @param string|null $type Team type.
     *
     * @return bool
     * @throws Club_Not_Found_Exception If club is not found.
     * @throws Team_Not_Found_Exception If team is not found.
     * @throws Invalid_Argument_Exception If team id is invalid.
     */
    public function amend_team_for_club( ?string $team_id, ?int $club_id, ?string $type ): bool {
        try {
            $club = $this->club_repository->find_by_id( $club_id );
            $team = $this->get_team_by_id( $team_id );
        } catch ( Club_Not_Found_Exception $e ) {
            throw new Club_Not_Found_Exception( esc_html( $e->getMessage() ) );
        } catch ( Team_Not_Found_Exception $e ) {
            throw new Team_Not_Found_Exception( esc_html( $e->getMessage() ) );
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
     * Retrieves a team by its identifier.
     *
     * @param null|string|int $team_id Team identifier.
     *
     * @return Team The matching team.
     * @throws Team_Not_Found_Exception If no team is found for the given identifier.
     */
    public function get_team_by_id( null|string|int $team_id ): Team {
        $team = $this->team_repository->find_by_id( $team_id );
        if ( ! $team ) {
            throw new Team_Not_Found_Exception( esc_html( Team_Message_Lookup::team_not_found( (string) $team_id ) ) );
        }

        return $team;
    }

    /**
     * Deletes a team and its associated fixtures.
     *
     * @param int|string|null $team_id Team identifier.
     *
     * @return bool True if the team was deleted, false if no identifier was provided or deletion failed.
     */
    public function delete_team( int|string|null $team_id ): bool {
        if ( ! $team_id ) {
            return false;
        }
        return $this->team_repository->delete_with_fixtures( (int) $team_id, $this->fixture_repository );
    }

    /**
     * Updates a team's event settings and captain contact details.
     *
     * @param int         $team_id Team identifier.
     * @param int         $event_id Event identifier.
     * @param int         $captain Captain player identifier.
     * @param string      $contactno Captain contact number.
     * @param string      $contactemail Captain contact email address.
     * @param int|null    $matchday Match day identifier.
     * @param string|null $matchtime Match time.
     *
     * @return false|string|null Update status message, or null/false if no message is available.
     * @throws Event_Not_Found_Exception | Exception If no event is found for the given identifier.
     */
    /**
     * Updates a team's event settings and captain contact details.
     *
     * @param int         $team_id Team identifier.
     * @param int         $event_id Event identifier.
     * @param int         $captain Captain player identifier.
     * @param string      $contactno Captain contact number.
     * @param string      $contactemail Captain contact email address.
     * @param int|null    $matchday Match day identifier.
     * @param string|null $matchtime Match time.
     *
     * @return false|string|null Update status message, or null/false if no message is available.
     * @throws Event_Not_Found_Exception | Exception If no event is found for the given identifier.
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
        if ( ! $current ) {
            return __( 'No updates', 'racketmanager' );
        }

        [ $settings_updated, $settings_msg ] = $this->update_event_settings(
            $event,
            $team_id,
            $event_id,
            $current,
            $captain,
            $match_day,
            $matchtime
        );

        [ $contact_updated, $contact_msg ] = $this->update_captain_contacts(
            $current,
            $captain,
            $contactno,
            $contactemail
        );

        if ( $settings_updated || $contact_updated ) {
            return __( 'Team updated', 'racketmanager' );
        }

        return $settings_msg ?? $contact_msg ?? __( 'No updates', 'racketmanager' );
    }

    /**
     * Updates event settings for a team if values have changed.
     *
     * @param Event       $event Current event instance.
     * @param int         $team_id Team identifier.
     * @param int         $event_id Event identifier.
     * @param object      $current Current team event info.
     * @param int         $captain Captain identifier.
     * @param string      $match_day Match day label.
     * @param string|null $matchtime Match time.
     *
     * @return array{0: bool, 1: ?string} Array containing updated flag and optional message.
     */
    private function update_event_settings(
        Event $event,
        int $team_id,
        int $event_id,
        object $current,
        int $captain,
        string $match_day,
        ?string $matchtime
    ): array {
        $has_changed = (int) $current->captain_id !== $captain
                       || (string) $current->match_day !== $match_day
                       || (string) $current->match_time !== (string) $matchtime;

        if ( ! $has_changed ) {
            return [ false, null ];
        }

        $is_team_valid   = ! empty( $event->competition->is_team_entry ) && $match_day && $matchtime;
        $is_player_valid = ! empty( $event->competition->is_player_entry );

        if ( ! $captain || ( ! $is_team_valid && ! $is_player_valid ) ) {
            return [ false, __( 'Team details missing', 'racketmanager' ) ];
        }

        $saved = $this->team_repository->update_event_settings(
            $team_id,
            $event_id,
            (string) $event->get_season(),
            (string) $captain,
            $match_day,
            $matchtime
        );

        if ( ! $saved ) {
            $response = [ false, __( 'Team update error', 'racketmanager' ) ];
        } else {
            $response = [ true, null ];
        }

        return $response;
    }

    /**
     * Updates the captain contact details when they differ from the current values.
     *
     * @param object $current Current team contact data.
     * @param int    $captain Captain player identifier.
     * @param string $contactno Updated contact number.
     * @param string $contactemail Updated contact email address.
     *
     * @return array{0: bool, 1: null|string} Update result status and optional error message.
     * @throws Player_Not_Found_Exception|Exception If the captain player cannot be found during contact validation.
     */
    private function update_captain_contacts(
        object $current,
        int $captain,
        string $contactno,
        string $contactemail
    ): array {
        $has_changed = (string) $current->contactno !== $contactno
                       || (string) $current->contactemail !== $contactemail;

        if ( ! $has_changed ) {
            return [ false, null ];
        }

        try {
            $this->player_service->get_player( $captain );
            $contact_updates = $this->player_service->update_contact_details( $captain, $contactno, $contactemail );

            if ( ! $contact_updates ) {
                $response = [ false, __( 'Error updating team contact', 'racketmanager' ) ];
            } else {
                $response = [ true, null ];
            }
        } catch ( Exception ) {
            $response = [ false, __( 'Player not found', 'racketmanager' ) ];
        }

        return $response;
    }

    /**
     * Retrieves teams for all affiliated clubs in the specified league type.
     *
     * @param string $league_type League type used to filter club teams.
     *
     * @return array List of teams associated with affiliated clubs for the given league type.
     */
    public function get_club_teams( string $league_type ): array {
        $teams = array();

        $clubs = $this->club_repository->find_all(
            array(
                'type' => 'affiliated',
            )
        );

        if ( is_array( $clubs ) ) {
            foreach ( $clubs as $club ) {
                $club_teams = $this->team_repository->find_by_club( $club->get_id(), $league_type );
                if ( $club_teams ) {
                    foreach ( $club_teams as $team ) {
                        $teams[] = $team;
                    }
                }
            }
        }

        return $teams;
    }

    /**
     * Derives team details from a team reference string.
     *
     * @param string $team_ref Team reference used to determine the team title and reference.
     *
     * @return null|Team_Details_DTO Derived team details, or null if the reference cannot be resolved.
     */
    public function derive_team_details( string $team_ref ): null|Team_Details_DTO {
        $team = explode( '_', $team_ref );
        if ( empty( $team ) ) {
            return null;
        }
        if ( count( $team ) === 2 ) {
            // Translators: %s: Team rank number.
            $team_name = sprintf( __( 'Team rank %s', 'racketmanager' ), $team[0] );
        } else {
            $final = $team[1] ?? null;
            if ( empty( $final ) ) {
                // Handle case like 1_semi-final_1 where 1 means Winner, 2 means Loser
                // Or cases where it's not a round key but just something else.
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
