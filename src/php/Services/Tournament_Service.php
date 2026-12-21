<?php
declare( strict_types=1 );

namespace Racketmanager\Services;

use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use ArrayAccess;
use DateMalformedStringException;
use LogicException;
use Racketmanager\Infrastructure\Wordpress\Messages\Competition_Message_Lookup;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Draw_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Event_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Finder_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Fixture_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Overview_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Player_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Scheduled_Tasks_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Plan_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Setup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Listing_Interface;
use Racketmanager\Infrastructure\Wordpress\Messages\Tournament_Message_Lookup;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Application\Tournament\DTO\Tournament_Draw_Data_DTO;
use Racketmanager\Domain\Finance\Charge;
use Racketmanager\Domain\Finance\Charge_Factory;
use Racketmanager\Domain\Scoring\Set_Score;
use Racketmanager\Domain\Shared\Date_Util;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Application\Tournament\DTO\Championship_Rounds_Request_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Details_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Event_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Event_Entry_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Overview_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Player_Event_Details_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Finals_Config_Request_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Finals_Request_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Information_Request_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Player_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Request_DTO;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Player_Index_Util;
use Racketmanager\Domain\Tournament\Seed_Rules;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Entry_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Updated_Exception;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Wp_Scheduler;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Date_Format_Violation;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Schedule_Violation;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Application\Competition\Validators\Plan_Input_Validator;
use Racketmanager\Application\Tournament\Validators\Tournament_Input_Validator;
use stdClass;

/**
 * Coordinates tournament operations across repositories and domain services.
 *
 * Provides access to tournaments, tournament details, player-specific tournament lists,
 * entry-event validation, and related competition, club, league, fixture, finance, and
 * notification workflows.
 *
 * The service resolves tournament data from persistence, enriches tournament records
 * with competition and venue information, validates event availability for entries,
 * and raises domain-specific exceptions when required tournament, competition, club,
 * or league dependencies cannot be found.
 */
class Tournament_Service implements Tournament_Lookup_Interface, Tournament_Finder_Interface, Tournament_Overview_Query_Interface, Tournament_Event_Query_Interface, Tournament_Draw_Query_Interface, Tournament_Player_Query_Interface, Tournament_Fixture_Query_Interface, Tournament_Scheduled_Tasks_Interface, Tournament_Plan_Interface, Tournament_Setup_Interface, Tournament_Listing_Interface {
    private View_Renderer_Interface $view_renderer;
    private Tournament_Repository_Interface $tournament_repository;
    private Clock_Interface $clock;
    private Charge_Repository_Interface $charge_repository;
    private Event_Repository_Interface $event_repository;
    private Fixture_Service $fixture_service;
    private League_Team_Repository_Interface $league_team_repository;
    private Tournament_Entry_Repository_Interface $tournament_entry_repository;
    private Competition_Service $competition_service;
    private Player_Service $player_service;
    private Player_Stats_Service $player_stats_service;
    private Club_Query_Service_Interface $club_service;
    private Finance_Service $finance_service;
    private League_Service $league_service;
    private Mailer_Interface $mailer;
    private ?League_Repository_Interface $league_repository;
    private Option_Service $option_service;

    /**
     * Initialise the tournament service with required repositories and services.
     *
     * @param View_Renderer_Interface               $view_renderer View renderer.
     * @param Tournament_Repository_Interface       $tournament_repository Tournament repository.
     * @param Charge_Repository_Interface           $charge_repository Charge repository.
     * @param Event_Repository_Interface            $event_repository Event repository.
     * @param Fixture_Service                       $fixture_service Fixture service.
     * @param League_Team_Repository_Interface      $league_team_repository League team repository.
     * @param Tournament_Entry_Repository_Interface $tournament_entry_repository Tournament entry repository.
     * @param Competition_Service                   $competition_service Competition service.
     * @param Player_Service                        $player_service Player service.
     * @param Player_Stats_Service                  $player_stats_service Player stats service.
     * @param Club_Query_Service_Interface          $club_service Club service.
     * @param Finance_Service                       $finance_service Finance service.
     * @param League_Service                        $league_service League service.
     * @param Mailer_Interface                      $mailer Mailer Interface.
     * @param Option_Service                        $option_service Option service.
     * @param Clock_Interface                       $clock Clock port.
     * @param League_Repository_Interface|null      $league_repository League repository.
     *
     * @return void
     */
    public function __construct(
        View_Renderer_Interface $view_renderer,
        Tournament_Repository_Interface $tournament_repository,
        Charge_Repository_Interface $charge_repository,
        Event_Repository_Interface $event_repository,
        Fixture_Service $fixture_service,
        League_Team_Repository_Interface $league_team_repository,
        Tournament_Entry_Repository_Interface $tournament_entry_repository,
        Competition_Service $competition_service,
        Player_Service $player_service,
        Player_Stats_Service $player_stats_service,
        Club_Query_Service_Interface $club_service,
        Finance_Service $finance_service,
        League_Service $league_service,
        Mailer_Interface $mailer,
        Option_Service $option_service,
        Clock_Interface $clock,
        ?League_Repository_Interface $league_repository = null
    ) {
        $this->view_renderer               = $view_renderer;
        $this->tournament_repository       = $tournament_repository;
        $this->charge_repository           = $charge_repository;
        $this->event_repository            = $event_repository;
        $this->fixture_service             = $fixture_service;
        $this->league_team_repository      = $league_team_repository;
        $this->tournament_entry_repository = $tournament_entry_repository;
        $this->competition_service         = $competition_service;
        $this->player_service              = $player_service;
        $this->player_stats_service        = $player_stats_service;
        $this->club_service                = $club_service;
        $this->finance_service             = $finance_service;
        $this->league_service              = $league_service;
        $this->mailer                      = $mailer;
        $this->option_service              = $option_service;
        $this->clock                       = $clock;
        $this->league_repository           = $league_repository;
    }

    /**
     * Get the league repository used to load league draws.
     *
     * @return League_Repository_Interface
     *
     * @throws LogicException When the league repository has not been configured.
     */
    private function league_repository(): League_Repository_Interface {
        if ( null === $this->league_repository ) {
            throw new LogicException( 'Tournament_Service requires a League_Repository_Interface to load league draws.' );
        }
        return $this->league_repository;
    }

    /**
     * Retrieves tournaments matching the given criteria.
     *
     * @param array $criteria Criteria used to filter tournaments.
     *
     * @return array List of tournaments matching the criteria.
     */
    public function get_tournaments( array $criteria = array() ): array {
        return $this->tournament_repository->find_by( $criteria );
    }

    /**
     * Retrieves tournaments associated with the given player.
     *
     * @param int|null $player_id Player identifier used to find related tournaments.
     *
     * @return array List of tournaments associated with the player.
     */
    public function get_tournaments_for_player( ?int $player_id ): array {
        return $this->tournament_repository->find_by_player( $player_id );
    }

    /**
     * Retrieves tournaments matching the given criteria with their related competition and club details.
     *
     * @param array $criteria Criteria used to filter tournaments.
     *
     * @return Tournament_Details_DTO[] List of detailed tournament data.
     * @throws Competition_Not_Found_Exception If a related competition or club cannot be found.
     */
    public function get_tournaments_with_details( array $criteria = array() ): array {
        $tournaments = $this->tournament_repository->find_by( $criteria );
        foreach ( $tournaments as $i => $tournament ) {
            try {
                $competition = $this->competition_service->get_by_id( $tournament->get_competition_id() );
                $venue       = $tournament->get_venue();
                $club        = $this->club_service->get_club( $venue );
            } catch ( Competition_Not_Found_Exception | Club_Not_Found_Exception $e ) {
                throw new Competition_Not_Found_Exception( esc_html( $e->getMessage() ) );
            }
            $tournaments[ $i ] = new Tournament_Details_DTO( $tournament, $competition, $club );
        }

        return $tournaments;
    }

    /**
     * Retrieves tournament details for the tournament matching the given name.
     *
     * @param string|null $name Tournament name to search for.
     *
     * @return Tournament_Details_DTO|null Detailed tournament data, or null if details are unavailable.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given name is found.
     */
    public function get_tournament_with_details_by_name( ?string $name ): ?Tournament_Details_DTO {
        try {
            $tournament = $this->get_tournament_by_name( $name );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }

        return $this->get_tournament_details( $tournament );
    }

    /**
     * Identify submitted event identifiers that are not open for entry in a tournament.
     *
     * Raw identifiers are resolved once against the tournament competition's events (scope and season
     * checks included) before the tournament allowlist is applied. Unresolvable identifiers are rejected.
     *
     * @param Tournament $tournament Tournament.
     * @param array      $event_identifiers Submitted event IDs or slugs.
     * @return array The identifiers that are not allowed, in submitted order.
     */
    public function get_unavailable_entry_events( Tournament $tournament, array $event_identifiers ): array {
        if ( empty( $event_identifiers ) ) {
            return array();
        }
        $competition = $tournament->get_competition_object();
        if ( ! $competition ) {
            return array_values( $event_identifiers );
        }
        $events      = $this->competition_service->get_competition_events( $competition );
        $unavailable = array();
        foreach ( $event_identifiers as $identifier ) {
            if ( ! $tournament->is_event_allowed( $identifier, true, $events ) ) {
                $unavailable[] = $identifier;
            }
        }

        return $unavailable;
    }

    /**
     * Retrieves the tournament matching the given name.
     *
     * @param string|null $name Tournament name to search for.
     *
     * @return Tournament|null Matching tournament, or null if no tournament is found.
     */
    public function get_tournament_by_name( ?string $name ): ?Tournament {
        return $this->get_tournament( $name, 'name' );
    }

    /**
     * Retrieves a tournament matching the given identifier and search field.
     *
     * @param int|string|null $tournament_id Tournament identifier or value to search for.
     * @param string          $search_term Field or search type used to locate the tournament.
     *
     * @return Tournament|null Matching tournament instance.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given identifier is found.
     */
    public function get_tournament( null|string|int $tournament_id, string $search_term = 'id' ): ?Tournament {
        $tournament = $this->tournament_repository->find_by_id( $tournament_id, $search_term );
        if ( ! $tournament ) {
            throw new Tournament_Not_Found_Exception( esc_html( Tournament_Message_Lookup::tournament_not_found( $tournament_id ) ) );
        }

        return $tournament;
    }

    /**
     * Builds detailed tournament data by loading the related competition and club information.
     *
     * @param Tournament $tournament Tournament entity for which details should be created.
     *
     * @return Tournament_Details_DTO Detailed tournament data containing tournament, competition, and club information.
     * @throws Competition_Not_Found_Exception If the related competition or club cannot be found.
     */
    private function get_tournament_details( Tournament $tournament ): Tournament_Details_DTO {
        try {
            $competition = $this->competition_service->get_by_id( $tournament->get_competition_id() );
            $venue       = $tournament->get_venue();
            $club        = $this->club_service->get_club( $venue );
        } catch ( Competition_Not_Found_Exception | Club_Not_Found_Exception $e ) {
            throw new Competition_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }

        return new Tournament_Details_DTO( $tournament, $competition, $club );
    }

    /**
     * Retrieves the active tournament, optionally filtered by age group.
     *
     * @param string|null $age_group Age group used to filter the active tournament, or null to search without an age group filter.
     *
     * @return Tournament|null Active tournament if found, or null if no active tournament is available.
     */
    public function get_active_tournament( ?string $age_group = null ): ?Tournament {
        return $this->tournament_repository->find_active( $age_group );
    }

    /**
     * Retrieves detailed tournament data for the tournament matching the given ID.
     *
     * @param int|string|null $tournament_id Tournament ID to search for.
     *
     * @return Tournament_Details_DTO|null Detailed tournament data, or null if details are unavailable.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     */
    public function get_tournament_with_details( int|string|null $tournament_id ): ?Tournament_Details_DTO {
        $tournament = $this->tournament_repository->find_by_id( $tournament_id );
        if ( ! $tournament ) {
            throw new Tournament_Not_Found_Exception( esc_html( Tournament_Message_Lookup::tournament_not_found( $tournament_id ) ) );
        }

        return $this->get_tournament_details( $tournament );
    }

    /**
     * Retrieves overview data for the tournament with the given ID.
     *
     * @param int $tournament_id Tournament ID to retrieve overview data for.
     *
     * @return Tournament_Overview_DTO|null Tournament overview data.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     */
    public function get_tournament_overview( int $tournament_id ): ?Tournament_Overview_DTO {
        $tournament = $this->tournament_repository->find_tournament_overview( $tournament_id );
        if ( ! $tournament ) {
            throw new Tournament_Not_Found_Exception( esc_html( Tournament_Message_Lookup::tournament_not_found( $tournament_id ) ) );
        }
        $tournament->num_events = 0;
        if ( ! empty( $tournament->competition_id ) && '' !== $tournament->season ) {
            try {
                $competition            = $this->competition_service->get_by_id( $tournament->competition_id );
                $tournament->num_events = count( $this->competition_service->get_frontend_events( $competition, $tournament->season ) );
            } catch ( Competition_Not_Found_Exception ) {
                $tournament->num_events = 0;
            }
        }

        return $tournament;
    }

    /**
     * Retrieves events with details for the specified tournament.
     *
     * Calculates and assigns the draw size for each event based on the number of teams.
     *
     * @param int|null $tournament_id Tournament ID used to retrieve related events.
     *
     * @return array Events with detailed data and calculated draw sizes.
     */
    public function get_events_with_details_for_tournament( ?int $tournament_id ): array {
        $events = $this->tournament_repository->find_events_by_tournament_with_details( $tournament_id );
        foreach ( $events as $i => $event ) {
            $event->draw_size = pow( 2, ceil( log( (float) $event->num_teams, 2 ) ) );
            $events[ $i ]     = $event;
        }

        return $events;
    }

    /**
     * Retrieves a tournament and its associated fees by tournament ID.
     *
     * @param int|null $tournament_id Tournament ID to retrieve.
     *
     * @return array Array containing the tournament data and associated fees.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     */
    public function get_tournament_and_fees( ?int $tournament_id ): array {
        $tournament = $this->tournament_repository->find_by_id( $tournament_id );
        if ( ! $tournament ) {
            throw new Tournament_Not_Found_Exception( esc_html( Tournament_Message_Lookup::tournament_not_found( $tournament_id ) ) );
        }
        $fees = $this->get_fees( $tournament_id );

        return array(
            'tournament' => $tournament,
            'fees'       => $fees,
        );
    }

    /**
     * Retrieves aggregated competition and event fees for the specified tournament.
     *
     * @param int|null $tournament_id Tournament ID used to locate the related competition and season fees.
     *
     * @return stdClass Fee data containing aggregated competition fee, event fee, fee ID, and fee status.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     */
    public function get_fees( ?int $tournament_id ): stdClass {
        $tournament = $this->tournament_repository->find_by_id( $tournament_id );
        if ( ! $tournament ) {
            throw new Tournament_Not_Found_Exception( esc_html( Tournament_Message_Lookup::tournament_not_found( $tournament_id ) ) );
        }
        $args                = array();
        $args['competition'] = $tournament->competition_id;
        $args['season']      = $tournament->season;
        $charges             = $this->finance_service->get_charges_by_criteria( $args );
        $competition_fee     = null;
        $event_fee           = null;
        $fee_id              = null;
        $fee_status          = null;
        if ( $charges ) {
            $competition_fee = 0;
            $event_fee       = 0;
            foreach ( $charges as $charge ) {
                $competition_fee += $charge->fee_competition;
                $event_fee       += $charge->fee_event;
                $fee_id           = $charge->id;
                $fee_status       = $charge->status;
            }
        }
        $fees              = new stdClass();
        $fees->competition = $competition_fee;
        $fees->event       = $event_fee;
        $fees->id          = $fee_id;
        $fees->status      = $fee_status;

        return $fees;
    }

    /**
     * Creates a new tournament and persists it using the provided request data.
     *
     * @param Tournament_Request_DTO $tournament_request Data used to create the tournament.
     *
     * @return Tournament|int Created tournament instance or created tournament identifier.
     * @throws DateMalformedStringException Invalid date format.
     * @throws Validation_Failed_Exception When validation or database persistence fails.
     */
    public function add_tournament( Tournament_Request_DTO $tournament_request ): Tournament|int {
        $tournament = new Tournament();
        if ( method_exists( $this->tournament_repository, 'wire_tournament_collaborators' ) ) {
            $this->tournament_repository->wire_tournament_collaborators( $tournament );
        }
        return $this->save_tournament( $tournament, $tournament_request );
    }

    /**
     * Validate and persist tournament updates with related fee, date, email, and rating scheduling changes.
     *
     * @param Tournament             $tournament Tournament to be updated.
     * @param Tournament_Request_DTO $tournament_request Tournament request data.
     *
     * @return Tournament Updated tournament.
     *
     * @throws Tournament_Not_Updated_Exception | DateMalformedStringException Invalid date format.
     * @throws Validation_Failed_Exception When validation or database persistence fails.
     */
    private function save_tournament( Tournament $tournament, Tournament_Request_DTO $tournament_request ): Tournament {
        $this->validate_tournament( $tournament_request );
        try {
            $tournament->update_from_request( $tournament_request->to_update_dto() );
        } catch ( Tournament_Schedule_Violation $e ) {
            $message = sprintf(
                // translators: %1$s is the date type, %2$s is the previous date type.
                __( '%1$s date must be after %2$s date', 'racketmanager' ),
                ucfirst( $e->type ),
                $e->previous_type
            );
            throw new Validation_Failed_Exception( array( $e->field => $message ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        } catch ( Tournament_Date_Format_Violation $e ) {
            $message = sprintf(
                // translators: %1$s is the date type.
                __( '%1$s date must be a valid date in Y-m-d format', 'racketmanager' ),
                ucfirst( $e->type )
            );
            throw new Validation_Failed_Exception( array( $e->field => $message ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $charge = $this->set_tournament_fees( $tournament_request );
        try {
            $updates = $this->save_tournament_and_fees( $tournament, $charge );
        } catch ( Database_Operation_Exception $e ) {
            throw new Validation_Failed_Exception( array( 'database_error' => $e->getMessage() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        if ( $updates ) {
            $tournament->set_tournament_info( $this->clock->now() );
            $this->set_competition_dates( $tournament_request );
            if ( ! $tournament->is_closed && ! $tournament->is_active ) {
                $this->schedule_tournament_emails( $tournament );
                $this->schedule_tournament_ratings( $tournament );
            }

            return $tournament;
        }
        throw new Tournament_Not_Updated_Exception( esc_html( Tournament_Message_Lookup::no_updates() ) );
    }

    /**
     * Validates tournament request data before processing.
     *
     * @param Tournament_Request_DTO $tournament Tournament request data to validate.
     *
     * @return void
     * @throws Validation_Failed_Exception When the request contains validation errors.
     */
    private function validate_tournament( Tournament_Request_DTO $tournament ): void {
        $validator = new Tournament_Input_Validator( competition_lookup: $this->competition_service, competition_event: $this->competition_service );
        $validator->name( $tournament->name )
                  ->competition( $tournament->competition_id )
                  ->season( $tournament->season )
                  ->venue( $tournament->venue )
                  ->grade( $tournament->grade )
                  ->num_entries( $tournament->num_entries )
                  ->entry_events( $tournament->entry_events, $tournament->competition_id, $tournament->season )
                  ->date( $tournament->date_open, 'open' )
                  ->date( $tournament->date_closing, 'closing' )
                  ->date( $tournament->date_withdrawal, 'withdrawal' )
                  ->date( $tournament->date_start, 'start' )
                  ->date( $tournament->date_end, 'end' );

        if ( $validator->has_errors() ) {
            throw $this->validation_exception( $validator->get_error_fields(), $validator->err_codes, true, $validator->err_context ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Codes and scalar context only.
        }
    }


    /**
     * Creates or updates the tournament charge fees for the requested competition and season.
     *
     * @param Tournament_Request_DTO $tournament_request Tournament request data containing competition, season, fee, and start date information.
     *
     * @return Charge Charge entity populated with the tournament fees and start date.
     */
    private function set_tournament_fees( Tournament_Request_DTO $tournament_request ): Charge {
        $competition_id = $tournament_request->competition_id;
        $season         = $tournament_request->season;
        $key            = $competition_id . '_' . $season;
        $charge         = $this->charge_repository->find_by_id( $key );
        if ( ! $charge ) {
            $charge = Charge_Factory::from_array(
                array(
                    'competition_id' => $competition_id,
                    'season'         => (string) $season,
                    'status'         => 'draft',
                )
            );
        }
        $charge->set_fee_competition( $tournament_request->fees->competition );
        $charge->set_fee_event( $tournament_request->fees->event );
        $charge->set_date( $tournament_request->date_start );

        return $charge;
    }

    /**
     * Saves the tournament and its associated charge data.
     *
     * @param Tournament $tournament Tournament entity to save.
     * @param Charge     $charge Charge entity associated with the tournament.
     *
     * @return bool True if either the tournament or charge was created or updated, false otherwise.
     * @throws Database_Operation_Exception If the tournament or charge could not be saved.
     */
    private function save_tournament_and_fees( Tournament $tournament, Charge $charge ): bool {
        $result = $this->tournament_repository->save_with_charge( $tournament, $charge, $this->charge_repository );
        if ( false === $result['tournament'] ) {
            throw new Database_Operation_Exception( esc_html( Tournament_Message_Lookup::tournament_failed_to_save() ) );
        }
        if ( false === $result['charge'] ) {
            throw new Database_Operation_Exception( esc_html( Tournament_Message_Lookup::charge_failed_to_save() ) );
        }

        return 0 !== $result['tournament'] || 0 !== $result['charge'];
    }

    /**
     * Sets the season dates and related competition metadata for a tournament competition.
     *
     * @param Tournament_Request_DTO $tournament_request Tournament request data containing season, date, and competition details.
     *
     * @return void
     */
    private function set_competition_dates( Tournament_Request_DTO $tournament_request ): void {
        $season                   = new stdClass();
        $season->name             = $tournament_request->season;
        $season->date_open        = $tournament_request->date_open;
        $season->date_closing     = $tournament_request->date_closing;
        $season->date_withdrawal  = $tournament_request->date_withdrawal;
        $season->date_start       = $tournament_request->date_start;
        $season->date_end         = $tournament_request->date_end;
        $season->competition_code = $tournament_request->competition_code;
        $season->grade            = $tournament_request->grade;
        $season->venue            = $tournament_request->venue;
        $this->competition_service->set_season_for_tournament_competition( $tournament_request->competition_id, $season );
    }

    /**
     * Schedules tournament notification emails for entry opening, entry reminders, and finalists.
     *
     * Clears any existing scheduled events for the tournament before scheduling new single events based on
     * the tournament open date, closing date, and end date.
     *
     * @param Tournament $tournament Tournament for which notification emails should be scheduled.
     *
     * @return void
     */
    private function schedule_tournament_emails( Tournament $tournament ): void {
        $schedule_args   = array();
        $schedule_args[] = $tournament->get_id();
        if ( ! empty( $tournament->get_open_date() ) ) {
            $schedule_name = 'rm_notify_tournament_entry_open';
            Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
            $schedule_start = Wp_Scheduler::get_schedule_date( $tournament->get_open_date() );
            $success        = wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
            if ( ! $success ) {
                error_log( __( 'Error scheduling tournament open emails', 'racketmanager' ) ); //phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }
        if ( ! empty( $tournament->get_closing_date() ) ) {
            $schedule_name = 'rm_notify_tournament_entry_reminder';
            Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
            $chase_date     = Date_Util::amend_date( $tournament->get_closing_date(), 7, '-' );
            $schedule_start = Wp_Scheduler::get_schedule_date( $chase_date );
            $success        = wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
            if ( ! $success ) {
                error_log( __( 'Error scheduling tournament reminder emails', 'racketmanager' ) ); //phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }
        if ( ! empty( $tournament->get_end_date() ) ) {
            $schedule_name = 'rm_notify_tournament_finalists';
            Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
            $finalists_date = Date_Util::amend_date( $tournament->get_end_date(), 5, '-' );
            $schedule_start = Wp_Scheduler::get_schedule_date( $finalists_date );
            $success        = wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
            if ( ! $success ) {
                error_log( __( 'Error scheduling tournament finalists emails', 'racketmanager' ) ); //phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }
    }

    /**
     * Schedules a single event to calculate ratings for the specified tournament.
     *
     * @param Tournament $tournament Tournament for which ratings calculation should be scheduled.
     *
     * @return void
     */
    private function schedule_tournament_ratings( Tournament $tournament ): void {
        $schedule_args   = array();
        $schedule_args[] = $tournament->get_id();
        $schedule_name   = 'rm_calculate_tournament_ratings';
        Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
        $date_schedule  = Date_Util::amend_date( $tournament->get_closing_date(), 1 );
        $schedule_start = Wp_Scheduler::get_schedule_date( $date_schedule );
        $success        = wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
        if ( ! $success ) {
            error_log( __( 'Error scheduling tournament ratings calculation', 'racketmanager' ) ); //phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    /**
     * Updates an existing tournament using the provided request data.
     *
     * @param Tournament_Request_DTO $tournament_request Tournament update data, including the tournament identifier.
     *
     * @return Tournament|int Updated tournament entity or saved tournament identifier.
     * @throws Tournament_Not_Found_Exception | DateMalformedStringException | Validation_Failed_Exception Not-found (unknown identifier), invalid date format, or validation/persistence failure respectively.
     */
    public function update_tournament( Tournament_Request_DTO $tournament_request ): Tournament|int {
        $tournament = $this->tournament_repository->find_by_id( $tournament_request->id );
        if ( ! $tournament ) {
            throw new Tournament_Not_Found_Exception( esc_html( Tournament_Message_Lookup::tournament_not_found( $tournament_request->id ) ) );
        }

        return $this->save_tournament( $tournament, $tournament_request );
    }

    /**
     * Removes the tournament matching the given ID and clears related season data, fees, scheduled events, and charges.
     *
     * @param int|null $tournament_id Tournament ID to remove.
     *
     * @return bool True if the tournament was deleted successfully, false otherwise.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     */
    public function remove_tournament( ?int $tournament_id ): bool {
        $tournament = $this->tournament_repository->find_by_id( $tournament_id );
        if ( ! $tournament ) {
            throw new Tournament_Not_Found_Exception( esc_html( Tournament_Message_Lookup::tournament_not_found( $tournament_id ) ) );
        }
        $this->competition_service->remove_season_for_competition( $tournament->competition_id, $tournament->season );
        $this->remove_tournament_fees( $tournament->competition_id, $tournament->season );
        $schedule_args = array( $tournament_id );
        $schedule_name = 'rm_calculate_tournament_ratings';
        Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
        $schedule_name = 'rm_notify_tournament_entry_open';
        Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
        $schedule_name = 'rm_notify_tournament_entry_reminder';
        Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
        $schedule_name = 'rm_notify_tournament_finalists';
        Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
        if ( isset( $this->charge ) ) {
            $this->charge->delete();
        }

        return $this->tournament_repository->delete( $tournament->get_id() );
    }

    /**
     * Removes multiple tournaments by their identifiers and returns the combined result messages.
     *
     * @param array $tournament_ids Tournament identifiers to remove.
     *
     * @return array Result data containing the combined message text and whether any removal error occurred.
     */
    public function bulk_remove_tournaments( array $tournament_ids ): array {
        $messages      = array();
        $message_error = false;

        foreach ( $tournament_ids as $tournament_id ) {
            try {
                $deleted    = $this->remove_tournament( $tournament_id );
                $messages[] = $deleted
                    ? Tournament_Message_Lookup::tournament_deleted( $tournament_id )
                    : Tournament_Message_Lookup::tournament_not_deleted( $tournament_id );
            } catch ( Tournament_Not_Found_Exception $e ) {
                $messages[]    = $e->getMessage();
                $message_error = true;
            }
        }

        return array(
            'message'      => implode( '<br>', $messages ),
            'message_type' => $message_error,
        );
    }

    /**
     * Removes the tournament fee associated with the given competition and season, if it exists.
     *
     * @param int|null    $competition_id Competition identifier used to locate the tournament fee.
     * @param string|null $season Season value used to locate the tournament fee.
     *
     * @return void
     */
    private function remove_tournament_fees( ?int $competition_id, ?string $season ): void {
        $key    = $competition_id . '_' . $season;
        $charge = $this->charge_repository->find_by_id( $key );
        if ( $charge ) {
            $this->charge_repository->delete( $charge->get_id() );
        }
    }

    /**
     * Retrieves the event entry details for a specific player in a given season.
     *
     * @param int $event_id Event identifier.
     * @param int $player_id Player identifier.
     * @param int $season Season to search within.
     *
     * @return Tournament_Player_Event_Details_DTO|null Player event entry details, or null if no matching entry is found.
     */
    public function get_player_entry_for_event( int $event_id, int $player_id, int $season ): ?Tournament_Player_Event_Details_DTO {
        return $this->tournament_repository->find_event_details_for_player( $player_id, $event_id, $season );
    }

    /**
     * Retrieves tournament event entry details for a player in the specified tournament.
     *
     * @param int|null $player_id Player identifier.
     * @param int|null $tournament_id Tournament identifier.
     *
     * @return array Event entry details for the player within the tournament.
     * @throws Player_Not_Found_Exception If the player identifier is empty or invalid.
     * @throws Tournament_Not_Found_Exception If the tournament identifier is empty or invalid.
     */
    public function get_tournament_event_entry_details_for_player( ?int $player_id, ?int $tournament_id ): array {
        if ( empty( $player_id ) ) {
            throw new Player_Not_Found_Exception( esc_html( Tournament_Message_Lookup::player_not_found( $player_id ) ) );
        }
        if ( empty( $tournament_id ) ) {
            throw new Tournament_Not_Found_Exception( esc_html( Tournament_Message_Lookup::tournament_not_found( $tournament_id ) ) );
        }

        return $this->tournament_repository->find_event_entry_details_for_player_in_tournament( $player_id, $tournament_id );
    }

    /**
     * Updates the information for the specified tournament.
     *
     * @param int|null                           $tournament_id Tournament identifier.
     * @param Tournament_Information_Request_DTO $tournament_information_request Tournament information data to apply.
     *
     * @return bool True on successful save, false on save failure.
     * @throws Tournament_Not_Found_Exception If the tournament is not found.
     */
    public function set_tournament_information( ?int $tournament_id, Tournament_Information_Request_DTO $tournament_information_request ): bool {
        $tournament = $this->get_tournament( $tournament_id );
        $tournament->set_information( $tournament_information_request );

        return $this->tournament_repository->save( $tournament );
    }

    /**
     * Sends finals day notification emails to all finalists for the specified tournament.
     *
     * @param int|null $tournament_id Tournament ID used to locate the tournament and its finalists.
     *
     * @return bool True if at least one finalist notification was sent, false if no messages were sent.
     * @throws Tournament_Not_Found_Exception If the tournament cannot be found.
     * @throws Invalid_Argument_Exception If the tournament secretary email address is not configured.
     */
    public function notify_finalists_for_tournament( ?int $tournament_id ): bool {
        try {
            $tournament = $this->get_tournament( $tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }
        $players               = $this->tournament_repository->find_finalists_for_tournament( $tournament->get_id() );
        $times                 = array();
        $tournament_start_time = strtotime( $tournament->get_start_time() );
        $fixture_length        = strtotime( $tournament->get_time_increment() );
        foreach ( $tournament->get_order_of_play() as $final_courts ) {
            $start_time = $tournament_start_time;
            foreach ( $final_courts['matches'] as $fixture_id ) {
                $fixture_time = gmdate( 'H:i', $start_time );
                if ( ! empty( $fixture_id ) && ! in_array( $fixture_time, $times, true ) ) {
                    $times[] = $fixture_time;
                }
                $start_time = $start_time + $fixture_length;
            }
        }
        sort( $times );
        $headers    = array();
        $action_url = $this->option_service->get_site_url() . '/tournament/' . Seo_Slug::encode( $tournament->name ) . '/order_of_play/';
        $from_email = $this->option_service->get_confirmation_email( 'tournament' );
        if ( ! $from_email ) {
            throw new Invalid_Argument_Exception( esc_html( Competition_Message_Lookup::secretary_email_not_found( 'tournament' ) ) );
        }
        $message_sent      = false;
        $headers[]         = RACKETMANAGER_FROM_EMAIL . 'Tournament Secretary <' . $from_email . '>';
        $headers[]         = RACKETMANAGER_CC_EMAIL . 'Tournament Secretary <' . $from_email . '>';
        $organisation_name = $this->option_service->get_site_name();
        $email_subject     = $this->option_service->get_site_name() . ' ' . ucwords( $tournament->name ) . ' ' . __( 'tournament finals day', 'racketmanager' );
        foreach ( $players as $player ) {
            $email_to      = $player->display_name . ' <' . $player->email . '>';
            $email_message = $this->view_renderer->render_to_string(
                'email/tournament-finalists',
                array(
                    'email_subject' => $email_subject,
                    'from_email'    => $from_email,
                    'action_url'    => $action_url,
                    'organisation'  => $organisation_name,
                    'tournament'    => $tournament,
                    'rounds'        => $times,
                    'addressee'     => $player->display_name,
                )
            );
            $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
            $message_sent = true;
        }

        return $message_sent;
    }

    /**
     * Retrieves detailed event data for a tournament event.
     *
     * @param Tournament      $tournament Tournament containing the event.
     * @param int|string|null $event_id Event identifier to look up.
     *
     * @return Tournament_Event_DTO|null Detailed event data, or null if details are unavailable.
     * @throws Event_Not_Found_Exception If the event cannot be found for the tournament.
     */
    public function get_event_details_for_tournament( Tournament $tournament, null|int|string $event_id ): ?Tournament_Event_DTO {
        $event = $this->tournament_repository->find_event_for_tournament( $tournament->get_id(), $event_id );
        if ( ! $event ) {
            throw new Event_Not_Found_Exception( esc_html( Tournament_Message_Lookup::event_not_found( $event_id ) ) );
        }

        $entries   = $this->get_event_entries_for_tournament( $tournament->get_id(), $event->get_id() );
        $num_seeds = Seed_Rules::seed_count_for_teams( count( $entries ) );

        return new Tournament_Event_DTO( $event->get_id(), $event->get_name(), $entries, $num_seeds );
    }

    /**
     * Retrieves event entries for a tournament event, including team and player details.
     *
     * @param int $tournament_id Tournament identifier.
     * @param int $event_id Event identifier.
     *
     * @return Tournament_Event_Entry_DTO[] List of event entry data transfer objects.
     */
    private function get_event_entries_for_tournament( int $tournament_id, int $event_id ): array {
        $event_entries = $this->tournament_repository->find_teams_for_tournament_event( $tournament_id, $event_id );

        return array_map(
            function ( $entry ) {
                $players = array();
                if ( ! empty( $entry->player_data ) ) {
                    foreach ( explode( ',', $entry->player_data ) as $team_player ) {
                        list( $id, $name ) = explode( ':', $team_player, 2 );
                        $players[]         = new Tournament_Player_DTO( (int) $id, $name );
                    }
                }

                return new Tournament_Event_Entry_DTO( (int) $entry->team_id, $entry->team_name, (int) $entry->rank, (float) $entry->rating, $players );
            },
            $event_entries
        );
    }

    /**
     * Retrieves draw details for the given tournament event.
     *
     * @param Tournament      $tournament Tournament used to locate the event and its fixtures.
     * @param int|string|null $event_id Event identifier used to find the tournament event.
     *
     * @return Event|null Event populated with leagues, active finals, and fixture details.
     * @throws Event_Not_Found_Exception If no matching event is found for the tournament.
     */
    public function get_draw_details_for_tournament( Tournament $tournament, null|int|string $event_id ): ?Event {
        $event = $this->tournament_repository->find_event_for_tournament( $tournament->get_id(), $event_id );
        if ( ! $event ) {
            throw new Event_Not_Found_Exception( esc_html( Tournament_Message_Lookup::event_not_found( $event_id ) ) );
        }

        // 1. Fetch all leagues and all fixtures for the event at once to avoid N+1 issues
        $leagues        = $this->competition_service->get_leagues_for_event( $event->get_id() );
        $event_fixtures = $this->tournament_repository->find_matches_by_event_for_tournament(
            $tournament->get_id(),
            $event->get_id()
        );

        foreach ( $leagues as $index => $league ) {
            $league = $league instanceof League ? $league : $this->league_repository()->find_by_id( (int) $league->id );
            if ( ! $league ) {
                continue;
            }
            // Assuming $league is already a populated object/entity.
            $championship_finals = array_reverse( $league->championship->get_finals() );
            $active_finals       = [];

            foreach ( $championship_finals as $final ) {
                // 2. Filter fixtures from the pre-fetched list instead of querying inside the loop
                $fixtures = array_filter(
                    $event_fixtures,
                    fn( $fixture ) => $fixture->league_id === $league->id && $fixture->final === $final['key']
                );

                if ( ! empty( $fixtures ) ) {
                    $final['fixtures'] = array_map(
                        fn( $fixture ) => $this->fixture_service->get_tournament_fixture_with_details( $fixture ),
                        $fixtures
                    );
                    $active_finals[]   = (object) $final;
                }
            }

            $league->set_finals_list( $active_finals );
            $leagues[ $index ] = $league;
        }

        $event->set_leagues( $leagues );

        // 3. Map the full match list with details for the meta-field
        $fixtures = array_map(
            fn( $fixture ) => $this->fixture_service->get_tournament_fixture_with_details( $fixture ),
            $event_fixtures
        );
        $event->set_meta( 'fixtures', $fixtures );

        return $event;
    }

    /**
     * Retrieves players registered for the specified tournament, optionally filtered by entry status.
     *
     * @param int|null    $tournament_id Tournament ID to retrieve players for.
     * @param string|null $status Optional entry status used to filter players.
     *
     * @return array|null Players grouped by initial, or null if no players are available.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     */
    public function get_players_for_tournament( ?int $tournament_id, ?string $status = null ): ?array {
        try {
            $tournament = $this->get_tournament( $tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }
        $players = $this->tournament_entry_repository->find_by_tournament( $tournament->get_id(), $status );

        return Player_Index_Util::group_by_initial( $players );
    }

    /**
     * Retrieves tournament players grouped by registration category and player initial.
     *
     * @param int|null $tournament_id Tournament ID used to locate the tournament.
     *
     * @return array Categorized player entries grouped by initial, with confirmed, unpaid, refund, pending, and withdrawn keys.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     */
    public function get_categorized_players_for_tournament( ?int $tournament_id ): array {
        try {
            $tournament = $this->get_tournament( $tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }

        $all_entries = $this->tournament_entry_repository->find_by_tournament( $tournament->get_id() );

        $confirmed = array();
        $unpaid    = array();
        $refund    = array();
        $pending   = array();
        $withdrawn = array();

        foreach ( $all_entries as $entry ) {
            $status = (int) $entry->status;
            if ( 0 === $status ) {
                $pending[] = $entry;
                continue;
            }
            if ( 3 === $status ) {
                $withdrawn[] = $entry;
            }
            if ( ! in_array( $status, array( 2, 3 ), true ) ) {
                continue;
            }

            $invoice_amount = (float) ( $entry->invoice_amount ?? 0 );
            if ( $invoice_amount < 0.0 ) {
                $refund[] = $entry;
            } elseif ( 2 === $status ) {
                if ( $invoice_amount > 0.0 ) {
                    $unpaid[] = $entry;
                } else {
                    $confirmed[] = $entry;
                }
            }
        }

        return array(
            'confirmed' => Player_Index_Util::group_by_initial( $confirmed ),
            'unpaid'    => Player_Index_Util::group_by_initial( $unpaid ),
            'refund'    => Player_Index_Util::group_by_initial( $refund ),
            'pending'   => Player_Index_Util::group_by_initial( $pending ),
            'withdrawn' => Player_Index_Util::group_by_initial( $withdrawn ),
        );
    }

    /**
     * Retrieves a player's tournament-specific details, including club, teams, matches, and statistics.
     *
     * @param Tournament      $tournament Tournament used to resolve the player's entry and related details.
     * @param int|string|null $player_input Player identifier or name used to locate the player.
     *
     * @return Player|null Player details enriched with tournament-specific data, or null if unavailable.
     * @throws Player_Not_Found_Exception If no player matching the given input is found.
     * @throws Tournament_Entry_Not_Found_Exception If the player is not entered in the given tournament.
     */
    public function get_player_details_for_tournament( Tournament $tournament, null|int|string $player_input ): ?Player {
        try {
            if ( is_numeric( $player_input ) ) {
                $player = $this->player_service->get_player( $player_input );
            } else {
                $player = $this->player_service->get_player_by_name( $player_input );
            }
        } catch ( Player_Not_Found_Exception $e ) {
            throw new Player_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }
        $player_id        = $player->get_id();
        $tournament_id    = $tournament->get_id();
        $tournament_entry = $this->tournament_entry_repository->find_by_tournament_and_player( $tournament_id, $player_id );
        if ( ! $tournament_entry ) {
            throw new Tournament_Entry_Not_Found_Exception( esc_html( Tournament_Message_Lookup::tournament_entry_not_found() ) );
        }
        if ( ! empty( $tournament_entry->get_club_id() ) ) {
            $player->set_club( $this->club_service->get_club( $tournament_entry->get_club_id() ) );
        }
        $player->set_teams( $this->tournament_repository->find_event_entry_details_for_player_in_tournament( $player_id, $tournament_id ) );
        $fixtures = $this->fixture_service->get_fixtures_for_player_for_tournament( $player->get_id(), $tournament->get_id() );
        $player->set_matches( $fixtures );
        $player->set_statistics( $this->get_statistics_for_a_player_by_tournament( $player, $fixtures ) );

        return $player;
    }

    /**
     * Calculates tournament match statistics for a player from the provided match data.
     *
     * @param Player $player Player whose statistics should be calculated.
     * @param array  $matches Match DTOs containing fixture, league, and team data.
     *
     * @return array Calculated player statistics grouped by match type.
     */
    public function get_statistics_for_a_player_by_tournament( Player $player, array $matches ): array {
        $statistics   = array();
        $opponents    = array( 'home', 'away' );
        $opponents_pt = array( 'player1', 'player2' );
        foreach ( $matches as $dto ) {
            $fixture   = $dto->fixture;
            $league    = $dto->league;
            $home_team = $dto->home_team;
            $away_team = $dto->away_team;
            $teams_dto = array(
                'home' => $home_team,
                'away' => $away_team,
            );

            if ( ! empty( $fixture->winner_id ) ) {
                $match_type         = strtolower( substr( $league->type, 1, 1 ) );
                $winner             = null;
                $loser              = null;
                $player_ref         = null;
                $player_team        = null;
                $player_team_status = null;
                foreach ( $opponents as $opponent ) {
                    if ( ! $teams_dto[ $opponent ] ) {
                        continue;
                    }
                    if ( (int) $fixture->winner_id === (int) $teams_dto[ $opponent ]->team->get_id() ) {
                        $winner = $opponent;
                    }
                    if ( (int) $fixture->loser_id === (int) $teams_dto[ $opponent ]->team->get_id() ) {
                        $loser = $opponent;
                    }
                    if ( $teams_dto[ $opponent ]->team->has_player( (int) $player->get_id() ) ) {
                        $player_team = $opponent;
                        if ( 'home' === $player_team ) {
                            $player_ref = 'player1';
                        } else {
                            $player_ref = 'player2';
                        }
                    }
                }
                if ( $winner === $player_team ) {
                    $player_team_status = 'winner';
                } elseif ( $loser === $player_team ) {
                    $player_team_status = 'loser';
                }
                if ( ! isset( $statistics[ $match_type ]['played'][ $player_team_status ] ) ) {
                    $statistics[ $match_type ]['played'][ $player_team_status ] = 0;
                }
                ++$statistics[ $match_type ]['played'][ $player_team_status ];
                if ( $fixture->is_walkover && 'winner' === $player_team_status ) {
                    if ( ! isset( $statistics[ $match_type ]['walkover'] ) ) {
                        $statistics[ $match_type ]['walkover'] = 0;
                    }
                    ++$statistics[ $match_type ]['walkover'];
                }
                $sets = ! empty( $fixture->custom['sets'] ) ? $fixture->custom['sets'] : array();
                foreach ( $sets as $set ) {
                    if ( is_object( $set ) && ! ( $set instanceof ArrayAccess ) ) {
                        $set = Set_Score::from( $set );
                    }
                    if ( isset( $set['player1'] ) && '' !== $set['player1'] && isset( $set['player2'] ) && '' !== $set['player2'] ) {
                        if ( $set['player1'] > $set['player2'] ) {
                            if ( 'player1' === $player_ref ) {
                                $stat_ref = 'winner';
                            } else {
                                $stat_ref = 'loser';
                            }
                        } elseif ( 'player1' === $player_ref ) {
                            $stat_ref = 'loser';
                        } else {
                            $stat_ref = 'winner';
                        }
                        if ( ! isset( $statistics[ $match_type ]['sets'][ $stat_ref ] ) ) {
                            $statistics[ $match_type ]['sets'][ $stat_ref ] = 0;
                        }
                        ++$statistics[ $match_type ]['sets'][ $stat_ref ];
                        foreach ( $opponents_pt as $opponent_ref ) {
                            if ( $player_ref === $opponent_ref ) {
                                if ( ! isset( $statistics[ $match_type ]['games']['winner'] ) ) {
                                    $statistics[ $match_type ]['games']['winner'] = 0;
                                }
                                $statistics[ $match_type ]['games']['winner'] += $set[ $opponent_ref ];
                            } else {
                                if ( ! isset( $statistics[ $match_type ]['games']['loser'] ) ) {
                                    $statistics[ $match_type ]['games']['loser'] = 0;
                                }
                                $statistics[ $match_type ]['games']['loser'] += $set[ $opponent_ref ];
                            }
                        }
                    }
                }
            }
        }

        return $this->player_stats_service->get_stats( $player, $statistics );
    }

    /**
     * Retrieves and groups tournament winner match results by match type.
     *
     * @param Tournament $tournament Tournament for which winner results should be retrieved.
     *
     * @return array Winner match results grouped by uppercase match type.
     */
    public function get_winners_for_tournament( Tournament $tournament ): array {
        $matches = $this->tournament_repository->find_winners_for_tournament( $tournament->get_id() );
        $results = array();
        foreach ( $matches as $match ) {
            $match->winner      = $match->winner_names;
            $match->loser       = $match->loser_names;
            $match->winner_club = $match->winner_clubs;
            $match->loser_club  = $match->loser_clubs;
            $key                = strtoupper( $match->match_type );
            if ( false === array_key_exists( $key, $results ) ) {
                $results[ $key ] = array();
            }
            $results[ $key ][] = $match;
        }

        return $results;
    }

    /**
     * Retrieves the fixture dates for the given tournament.
     *
     * @param Tournament $tournament Tournament to retrieve fixture dates for.
     *
     * @return array<string, string> Fixture dates keyed by date in YYYY-MM-DD format.
     */
    public function get_fixture_dates_for_tournament( Tournament $tournament ): array {
        $matches     = $this->tournament_repository->find_match_dates_for_tournament( $tournament->get_id() );
        $match_dates = array();
        foreach ( $matches as $match ) {
            $key                 = substr( $match->match_date, 0, 10 );
            $match_dates[ $key ] = substr( $match->match_date, 0, 10 );

        }

        return $match_dates;
    }

    /**
     * Retrieves tournament fixtures for the given tournament on the specified match date, grouped and sorted by match time.
     *
     * @param Tournament  $tournament Tournament for which fixtures should be retrieved.
     * @param string|null $match_date Match date used to filter tournament fixtures.
     *
     * @return array Tournament fixture detail DTOs grouped by match time.
     * @throws Invalid_Argument_Exception If the match date is empty.
     */
    public function get_fixtures_by_date_for_tournament( Tournament $tournament, ?string $match_date ): array {
        if ( empty( $match_date ) ) {
            throw new Invalid_Argument_Exception( esc_html( Tournament_Message_Lookup::date_missing() ) );
        }
        $fixtures           = $this->tournament_repository->find_matches_by_date_for_tournament( $tournament->get_id(), $match_date );
        $tournament_matches = array();
        foreach ( $fixtures as $fixture ) {
            $dto = $this->fixture_service->get_tournament_fixture_with_details( $fixture );
            $key = substr( $fixture->date, 11, 5 );
            if ( '00:00' === $key ) {
                $key = '99:99';
            }
            if ( false === array_key_exists( $key, $tournament_matches ) ) {
                $tournament_matches[ $key ] = array();
            }
            $tournament_matches[ $key ][] = $dto;
        }
        ksort( $tournament_matches );

        return $tournament_matches;
    }

    /**
     * Sends an important message to tournament teams or active players by email.
     *
     * @param int|null    $tournament_id Tournament ID used to locate the tournament.
     * @param string|null $message Message content to send.
     * @param bool        $active Whether to contact only active players instead of all tournament entries.
     * @param bool        $pending Whether to contact only players with pending entries.
     *
     * @return bool True if at least one recipient was found and the message was sent, false otherwise.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     */
    public function contact_teams( ?int $tournament_id, ?string $message, bool $active = false, bool $pending = false ): bool {
        try {
            $tournament = $this->get_tournament( $tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }
        if ( $pending ) {
            $players = $this->tournament_entry_repository->find_by_tournament( $tournament->get_id(), 'pending' );
        } elseif ( $active ) {
            $players = $this->tournament_repository->find_active_players_for_tournament( $tournament->get_id() );
        } else {
            $players = $this->tournament_entry_repository->find_by_tournament( $tournament->get_id() );
        }
        $send          = false;
        $email_message = str_replace( '\"', '"', $message );
        $headers       = array();
        $email_from    = $this->option_service->get_confirmation_email( 'tournament' );
        $headers[]     = RACKETMANAGER_FROM_EMAIL . ucfirst( 'tournament' ) . ' Secretary <' . $email_from . '>';
        $headers[]     = RACKETMANAGER_CC_EMAIL . ucfirst( 'tournament' ) . ' Secretary <' . $email_from . '>';
        $email_subject = $this->option_service->get_site_name() . ' - ' . $tournament->get_name() . ' - ' . __( 'Important Message', 'racketmanager' );
        $email_to      = array();
        foreach ( $players as $player ) {
            if ( ! empty( $player->email ) ) {
                $headers[] = RACKETMANAGER_BCC_EMAIL . $player->display_name . ' <' . $player->email . '>';
                $send      = true;
            }
        }
        if ( $send ) {
            $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
        }

        return $send;
    }

    /**
     * Generates a preview of the contact email for teams in a tournament season.
     *
     * @param int|null $tournament_id Tournament identifier used to load the tournament.
     * @param string   $season Season label to include in the preview.
     * @param string   $email_title Email title text.
     * @param string   $email_intro Introductory email content.
     * @param array    $email_body Email body content.
     * @param string   $email_close Closing email text.
     *
     * @return string Rendered contact email preview.
     */
    public function get_contact_preview( ?int $tournament_id, string $season, string $email_title, string $email_intro, array $email_body, string $email_close ): string {
        $tournament = $this->get_tournament( $tournament_id );

        $email_subject = $this->option_service->get_site_name() . ' - ' . $tournament->get_name() . ' ' . $season . ' - ' . __( 'Important Message', 'racketmanager' );

        return strval(
            $this->view_renderer->render_to_string(
                'email/contact-teams',
                array(
                    'tournament'    => $tournament,
                    'organisation'  => $this->option_service->get_site_name(),
                    'season'        => $season,
                    'title_text'    => $email_title,
                    'intro'         => $email_intro,
                    'body'          => $email_body,
                    'closing_text'  => $email_close,
                    'email_subject' => $email_subject,
                )
            )
        );
    }

    /**
     * Calculates and saves team ratings for all league teams in the specified tournament.
     *
     * @param int|null $tournament_id Tournament ID used to locate tournament events.
     *
     * @return bool True if one or more league team ratings were updated, false otherwise.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     */
    public function calculate_player_team_rating_for_tournament( ?int $tournament_id ): bool {
        try {
            $events = $this->get_events_for_tournament( $tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }
        $updates = false;
        foreach ( $events as $event ) {
            $type         = substr( $event->get_type(), 1, 1 );
            $league_teams = $this->league_team_repository->find_by_event_id( $event->get_id() );
            foreach ( $league_teams as $league_team ) {
                $team_rating = 0;
                $players     = $this->player_service->get_players_for_team( $league_team->get_team_id() );
                foreach ( $players as $player ) {
                    $rating       = empty( $player->wtn[ $type ] ) ? 40.9 : floatval( $player->wtn[ $type ] );
                    $team_rating += $rating;
                }
                $league_team->set_rating( $team_rating );
                $count = $this->league_team_repository->save( $league_team );
                if ( $count ) {
                    $updates = true;
                }
            }
        }

        return $updates;
    }

    /**
     * Retrieves events associated with the tournament matching the given ID.
     *
     * @param int|null $tournament_id Tournament ID to search for.
     *
     * @return array Events associated with the tournament competition.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     */
    public function get_events_for_tournament( ?int $tournament_id ): array {
        try {
            $tournament = $this->get_tournament( $tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }

        return $this->event_repository->find_by_competition_id( $tournament->get_competition_id() );
    }

    /**
     * Retrieves leagues for the given tournament, grouped by event name.
     *
     * @param int|null $tournament_id Tournament ID to retrieve leagues for.
     *
     * @return array Leagues grouped by event name.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     */
    public function get_leagues_by_event_for_tournament( ?int $tournament_id ): array {
        try {
            $tournament = $this->get_tournament( $tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }
        $leagues = $this->tournament_repository->find_leagues_by_event_for_tournament( $tournament->get_id() );
        $events  = array();
        foreach ( $leagues as $league ) {
            $league->draw_size               = pow( 2, ceil( log( (float) $league->total_entries, 2 ) ) );
            $events[ $league->event_name ][] = $league;
        }

        return $events;
    }

    /**
     * Builds a validation exception from parallel field and message lists (first message per field wins).
     *
     * @param array $fields Error fields.
     * @param array $messages Error messages (or codes), parallel to the fields.
     * @param bool  $coded Whether the messages are enum codes.
     * @param array $contexts Scalar context per error, parallel to the fields.
     *
     * @return Validation_Failed_Exception
     */
    private function validation_exception( array $fields, array $messages, bool $coded = false, array $contexts = array() ): Validation_Failed_Exception {
        $errors         = array();
        $error_contexts = array();
        $all            = array();
        foreach ( $fields as $i => $field ) {
            $message = $messages[ $i ] ?? '';
            $all[]   = $message;
            if ( ! array_key_exists( $field, $errors ) ) {
                $errors[ $field ]         = $message;
                $error_contexts[ $field ] = $contexts[ $i ] ?? array();
            }
        }

        return new Validation_Failed_Exception( $errors, null, 400, $all, $coded ? $errors : array(), $contexts[0] ?? array(), $error_contexts );
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber
    /**
     * Sets the finals scheduling configuration for the specified tournament.
     *
     * @param int|null                             $tournament_id Tournament ID to configure.
     * @param Tournament_Finals_Config_Request_DTO $config Finals configuration data to apply.
     *
     * @return bool True on successful save.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     * @throws Validation_Failed_Exception If the configuration is invalid.
     */
    public function set_finals_config_for_tournament( ?int $tournament_id, Tournament_Finals_Config_Request_DTO $config ): bool {
        try {
            $tournament = $this->get_tournament( $tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }
        $validator = new Plan_Input_Validator();
        $validator->start_time( $config->start_time );
        $validator->num_courts_available( $config->num_courts );
        $validator->time_increment( $config->time_increment );
        if ( $validator->has_errors() ) {
            throw $this->validation_exception( $validator->get_error_fields(), $validator->get_error_messages(), true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $tournament->set_num_courts( $config->num_courts );
        $tournament->set_start_time( $config->start_time );
        $tournament->set_time_increment( $config->time_increment );

        return $this->tournament_repository->save( $tournament );
    }
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber

    /**
     * Resets the plan for the specified tournament.
     *
     * @param int|null $tournament_id Tournament ID to reset the plan for.
     *
     * @return bool True if tournament or fixture updates were saved, false otherwise.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     */
    public function reset_plan_for_tournament( ?int $tournament_id ): bool {
        try {
            $tournament = $this->get_tournament( $tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }
        $updates = $this->fixture_service->reset_finals_fixtures_for_tournament( $tournament->get_id(), $tournament->get_end_date() );
        $tournament->set_order_of_play();
        $tournament_updates = $this->tournament_repository->save( $tournament );
        if ( $tournament_updates || $updates ) {
            return true;
        }

        return false;
    }

    /**
     * Retrieves finals match details for the specified tournament.
     *
     * @param int|null $tournament_id Tournament ID used to locate the tournament.
     *
     * @return array List of finals fixtures with detailed tournament fixture data.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given ID is found.
     */
    public function get_finals_matches_for_tournament( ?int $tournament_id ): array {
        try {
            $tournament = $this->get_tournament( $tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }

        $fixtures = $this->fixture_service->get_finals_fixtures_for_tournament( $tournament->get_id() );

        return array_map(
            fn( $fixture ) => $this->fixture_service->get_tournament_fixture_with_details( $fixture ),
            $fixtures
        );
    }

    /**
     * Saves the finals schedule and order of play for a tournament.
     *
     * @param int|null                      $tournament_id Tournament identifier.
     * @param Tournament_Finals_Request_DTO $request Finals scheduling data containing court schedules, slots, fixture IDs, and start times.
     *
     * @return bool True when tournament or fixture data is updated, false when no updates are made.
     * @throws Tournament_Not_Found_Exception If no tournament matching the given identifier is found.
     */
    public function save_finals_plan_for_tournament( ?int $tournament_id, Tournament_Finals_Request_DTO $request ): bool {
        try {
            $tournament = $this->get_tournament( $tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }
        $updates       = false;
        $order_of_play = array();
        foreach ( $request->court_schedules as $idx => $court_schedule ) {
            $court_name                          = $court_schedule->name;
            $start_time                          = $court_schedule->start_time;
            $order_of_play[ $idx ]['court']      = $court_name;
            $order_of_play[ $idx ]['start_time'] = $start_time;
            foreach ( $court_schedule->slots as $slot_num => $slot ) {
                $order_of_play[ $idx ]['matches'][ $slot_num ] = $slot->fixture_id;
                $time           = strtotime( $start_time ) + $slot->start_time;
                $new_date       = gmdate( 'Y-m-d H:i:s', $time );
                $fixture_update = $this->fixture_service->update_fixture_finals_data( $slot->fixture_id, $new_date, $court_name );
                if ( $fixture_update ) {
                    $updates = true;
                }
            }
        }
        $tournament->set_order_of_play( $order_of_play );
        $tournament_updates = $this->tournament_repository->save( $tournament );
        if ( $tournament_updates || $updates ) {
            return true;
        }

        return false;
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber
    /**
     * Sets championship round dates for the tournament identified by the given ID.
     *
     * @param int|null                        $tournament_id Tournament ID used to locate the tournament.
     * @param Championship_Rounds_Request_DTO $request Round date data to apply to the tournament season.
     *
     * @return bool|int True on success.
     * @throws Validation_Failed_Exception If a round date is missing or out of order.
     * @throws Tournament_Not_Found_Exception If the tournament cannot be found.
     * @throws Competition_Not_Found_Exception If the related competition cannot be found.
     */
    public function set_round_dates_for_tournament( ?int $tournament_id, Championship_Rounds_Request_DTO $request ): bool|int {
        try {
            $tournament = $this->get_tournament( $tournament_id );
        } catch ( Tournament_Not_Found_Exception | Competition_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }
        try {
            return $this->competition_service->set_championship_round_dates_for_competition_season( $tournament->get_competition_id(), (string) $tournament->get_season(), $request );
        } catch ( Competition_Not_Found_Exception $e ) {
            throw new Competition_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }
    }
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber

    /**
     * Calculates the default match dates for a tournament using the competition round length setting.
     *
     * @param Tournament  $tournament Tournament for which default match dates are calculated.
     * @param Competition $competition Competition providing the round length setting.
     *
     * @return array Default match dates calculated for the tournament.
     */
    public function calculate_default_match_dates( Tournament $tournament, Competition $competition ): array {
        $round_length = $competition->settings['round_length'] ?? 7;
        return $tournament->calculate_default_match_dates( $round_length );
    }

    /**
     * Builds draw data for the given tournament and league using request query and post values.
     *
     * @param Tournament  $tournament Tournament to build draw data for.
     * @param object      $league League associated with the draw data.
     * @param array       $query Query parameters used to determine the active tab and season.
     * @param array       $post Posted values used to determine the selected season.
     * @param string|null $tab_override Optional tab value to use instead of the query parameter.
     *
     * @return Tournament_Draw_Data_DTO Draw data containing tournament, league, tab, season, teams, matches, and finals.
     */
    public function get_draw_data( Tournament $tournament, object $league, array $query, array $post, ?string $tab_override = null ): Tournament_Draw_Data_DTO {
        $tab     = $tab_override ?? ( $query['tab'] ?? 'draw' );
        $season  = (string) ( $post['season'] ?? ( $query['season'] ?? ( $league->season ?? '' ) ) );
        $event   = $this->get_draw_details_for_tournament( $tournament, $league->get_event_id() );
        $matches = array();
        $teams   = $this->league_service->get_league_standings( $league->get_id(), '' === $season ? null : (int) $season );
        $finals  = array();

        if ( $event ) {
            foreach ( $event->leagues as $event_league ) {
                if ( $league->id === $event_league->get_id() ) {
                    $finals = $event_league->finals;
                    break;
                }
            }
        }

        return new Tournament_Draw_Data_DTO(
            tournament: $tournament,
            league: $league,
            tab: $tab,
            season: $season,
            matches: $matches,
            teams: $teams,
            finals: $finals,
        );
    }
}
