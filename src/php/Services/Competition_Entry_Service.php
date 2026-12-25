<?php
declare( strict_types=1 );
/**
 * Competition_Entry_Service class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Services
 */

namespace Racketmanager\Services;

use ArrayAccess;
use Exception;
use Racketmanager\Application\Club\Ports\Club_Command_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Racketmanager\Application\Competition\Validators\Competition_Entry_Input_Validator;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Ports\Logger_Interface;
use Racketmanager\Application\Ports\Transaction_Manager_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Application\Tournament\DTO\Tournament_Entry_Request_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Partner_Request_DTO;
use Racketmanager\Application\Tournament\Validators\Tournament_Entry_Input_Validator;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Club\Exceptions\Clubs_Not_Found_Exception;
use Racketmanager\Domain\Club\Exceptions\Role_Assignment_Not_Found_Exception;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Competition\League_Team_Factory;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\DTO\Team\Team_Entry_DTO;
use Racketmanager\Domain\DTO\Tournament\Partner_Fee_Breakdown;
use Racketmanager\Domain\DTO\Tournament\Tournament_Date_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Entry_Response_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Invoice_Details_DTO;
use Racketmanager\Domain\Enums\Team_Profile;
use Racketmanager\Domain\Event\Event_Eligibility_Policy;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Finance\Exceptions\Charge_Not_Found_Exception;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Played_Fixtures_Policy;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Team_Fixture_Lock_Interface;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Domain\Team\Exceptions\Team_Not_Found_Exception;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Team\Team_Factory;
use Racketmanager\Domain\Tournament\Currency;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception;
use Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Tournament\Tournament_Entry;
use Racketmanager\Domain\Value_Objects\Money;
use Racketmanager\Infrastructure\Wordpress\Messages\Club_Message_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Competition_Message_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Event_Type_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Day_Lookup;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Wp_Current_User;
use Racketmanager\Services\Competition\Event_Query_Service;
use stdClass;
use Throwable;
use TypeError;

/**
 * Class to implement the Competition Entry Management Service
 */
class Competition_Entry_Service implements Competition_Entry_Service_Interface {
    private Club_Repository_Interface $club_repository;
    private Club_Query_Service_Interface $club_service;
    private Club_Command_Service_Interface $club_command_service;
    private Competition_Service $competition_service;
    private League_Repository_Interface $league_repository;
    private League_Team_Repository_Interface $league_team_repository;
    private Player_Service $player_service;
    private View_Renderer_Interface $view_renderer;
    private Team_Repository_Interface $team_repository;
    private Tournament_Entry_Repository_Interface $tournament_entry_repository;
    private Tournament_Repository_Interface $tournament_repository;
    private Finance_Service $finance_service;
    private Domain_Event_Dispatcher_Interface $event_dispatcher;
    private Tournament_Service $tournament_service;
    private Mailer_Interface $mailer;
    private Option_Service $option_service;
    private Clock_Interface $clock;
    private Transaction_Manager_Interface $transactions;
    private Event_Query_Service $event_query_service;
    private Player_Repository_Interface $player_repository;
    private Event_Repository_Interface $event_repository;
    private Fixture_Repository_Interface $fixture_repository;
    private Team_Fixture_Lock_Interface $team_fixture_lock;
    private Logger_Interface $logger;

    /**
     * Initialises the service with repositories, services, and optional collaborators.
     *
     * @param View_Renderer_Interface               $view_renderer View renderer used for emails.
     * @param Club_Repository_Interface             $club_repository Club repository dependency.
     * @param League_Repository_Interface           $league_repository League repository dependency.
     * @param League_Team_Repository_Interface      $league_team_repository League team repository dependency.
     * @param Team_Repository_Interface             $team_repository Team repository dependency.
     * @param Tournament_Repository_Interface       $tournament_repository Tournament repository dependency.
     * @param Tournament_Entry_Repository_Interface $tournament_entry_repository Tournament entry repository dependency.
     * @param Club_Query_Service_Interface          $club_service Club query service dependency.
     * @param Club_Command_Service_Interface        $club_command_service Club command service dependency.
     * @param Competition_Service                   $competition_service Competition service dependency.
     * @param Finance_Service                       $finance_service Finance service dependency.
     * @param Player_Service                        $player_service Player service dependency.
     * @param Tournament_Service                    $tournament_service Tournament service dependency.
     * @param Domain_Event_Dispatcher_Interface     $event_dispatcher Domain event dispatcher dependency.
     * @param Event_Query_Service                   $event_query_service Event query service dependency.
     * @param Mailer_Interface                      $mailer Mailer dependency.
     * @param Option_Service                        $option_service Option service dependency.
     * @param Clock_Interface                       $clock Clock port.
     * @param Transaction_Manager_Interface         $transactions Transaction manager.
     * @param Player_Repository_Interface           $player_repository Player repository dependency.
     * @param Event_Repository_Interface            $event_repository Event repository dependency.
     * @param Fixture_Repository_Interface          $fixture_repository Fixture repository dependency.
     * @param Team_Fixture_Lock_Interface           $team_fixture_lock Fixture locking dependency.
     * @param Logger_Interface                      $logger Logger port.
     *
     * @return void
     */
    public function __construct(
        View_Renderer_Interface $view_renderer,
        Club_Repository_Interface $club_repository,
        League_Repository_Interface $league_repository,
        League_Team_Repository_Interface $league_team_repository,
        Team_Repository_Interface $team_repository,
        Tournament_Repository_Interface $tournament_repository,
        Tournament_Entry_Repository_Interface $tournament_entry_repository,
        Club_Query_Service_Interface $club_service,
        Club_Command_Service_Interface $club_command_service,
        Competition_Service $competition_service,
        Finance_Service $finance_service,
        Player_Service $player_service,
        Tournament_Service $tournament_service,
        Domain_Event_Dispatcher_Interface $event_dispatcher,
        Event_Query_Service $event_query_service,
        Mailer_Interface $mailer,
        Option_Service $option_service,
        Clock_Interface $clock,
        Transaction_Manager_Interface $transactions,
        Player_Repository_Interface $player_repository,
        Event_Repository_Interface $event_repository,
        Fixture_Repository_Interface $fixture_repository,
        Team_Fixture_Lock_Interface $team_fixture_lock,
        Logger_Interface $logger
    ) {
        $this->logger                      = $logger;
        $this->view_renderer               = $view_renderer;
        $this->club_repository             = $club_repository;
        $this->club_service                = $club_service;
        $this->club_command_service        = $club_command_service;
        $this->competition_service         = $competition_service;
        $this->league_repository           = $league_repository;
        $this->league_team_repository      = $league_team_repository;
        $this->tournament_repository       = $tournament_repository;
        $this->tournament_entry_repository = $tournament_entry_repository;
        $this->team_repository             = $team_repository;
        $this->finance_service             = $finance_service;
        $this->player_service              = $player_service;
        $this->tournament_service          = $tournament_service;
        $this->event_query_service         = $event_query_service;
        $this->mailer                      = $mailer;
        $this->option_service              = $option_service;
        $this->clock                       = $clock;
        $this->transactions                = $transactions;
        $this->player_repository           = $player_repository;
        $this->event_repository            = $event_repository;
        $this->event_dispatcher            = $event_dispatcher;
        $this->fixture_repository          = $fixture_repository;
        $this->team_fixture_lock           = $team_fixture_lock;
    }

    /**
     * Notifies club match secretaries that team entry is open for a competition season.
     *
     * Validates the competition season and entry prerequisites, sends entry-open emails to all clubs when possible, and returns a status object containing a message and optional error flag.
     *
     * @param int|null $competition_id Competition identifier to notify for.
     * @param int|null $season Season identifier to notify for.
     *
     * @return object{error?: bool, msg?: string} Notification result with an optional error flag and display message.
     *
     * @throws Throwable If competition lookup, season validation, related data retrieval, template rendering, or email delivery fails.
     */
    public function notify_team_entry_open( ?int $competition_id, ?int $season ): object {
        $competition    = $this->competition_service->get_by_id( $competition_id );
        $current_season = $this->competition_service->is_season_valid_for_competition( $competition, $season );
        $msg            = null;
        $return         = new stdClass();
        $season_dtls    = (object) $current_season;
        if ( $competition->is_league ) {
            $events = $this->competition_service->get_events_for_competition( $competition->get_id(), $season );
            foreach ( $events as $event ) {
                $leagues = $this->competition_service->get_leagues_for_event( $event->id, $season );
                if ( empty( $leagues ) ) {
                    $return->error = true;
                    $msg[]         = __( 'No leagues found for event', 'racketmanager' ) . ' ' . $event->name;
                } elseif ( count( $event->get_seasons() ) > 1 ) {
                    $constitution = $this->event_query_service->get_constitution(
                        $event,
                        array(
                            'season' => $season,
                            'count'  => true,
                        )
                    );
                    if ( ! $constitution ) {
                        $return->error = true;
                        $msg[]         = __( 'Constitution not set', 'racketmanager' ) . ' ' . $event->name;
                    }
                }
            }
            $is_championship         = false;
            $season_dtls->venue_name = null;
        } elseif ( $competition->is_cup ) {
            $is_championship         = true;
            $season_dtls->venue_name = $this->get_venue_name( $season_dtls->venue );
        } else {
            $is_championship = false;
            $return->error   = true;
            $return->msg     = __( 'Competition type not valid', 'racketmanager' );
        }
        if ( empty( $return->error ) ) {
            $url              = $this->option_service->get_site_url() . '/entry-form/' . Seo_Slug::encode( $competition->name ) . '/' . $season . '/';
            $competition_name = $competition->name . ' ' . $season;
            $clubs            = $this->club_repository->find_all( array( 'type' => false ) );
            $headers          = array();
            $from_email       = $this->option_service->get_confirmation_email( $competition->get_type() );
            if ( $from_email ) {
                $headers[]         = RACKETMANAGER_FROM_EMAIL . ucfirst( $competition->get_type() ) . 'Secretary <' . $from_email . '>';
                $headers[]         = RACKETMANAGER_CC_EMAIL . ucfirst( $competition->get_type() ) . 'Secretary <' . $from_email . '>';
                $organisation_name = $this->option_service->get_site_name();
                $messages_sent     = 0;

                [ $date_closing_display, $date_start_display, $date_end_display ] = $this->present_entry_open_dates( $season_dtls );

                foreach ( $clubs as $club ) {
                    $match_secretary = $this->player_service->get_match_secretary_details( $club->id );
                    $email_subject   = $this->option_service->get_site_name() . ' - ' . ucwords( $competition_name ) . ' ' . __( 'Entry Open', 'racketmanager' ) . ' - ' . $club->name;
                    $email_to        = $match_secretary->display_name . ' <' . $match_secretary->email . '>';
                    $action_url      = $url . Seo_Slug::encode( $club->shortcode ) . '/';
                    $email_message   = $this->view_renderer->render_to_string(
                        'email/competition-entry-open',
                        array(
                            'email_subject'        => $email_subject,
                            'from_email'           => $from_email,
                            'action_url'           => $action_url,
                            'site_url'             => $this->option_service->get_site_url(),
                            'organisation'         => $organisation_name,
                            'is_championship'      => $is_championship,
                            'competition'          => $competition_name,
                            'addressee'            => $match_secretary->display_name,
                            'season_dtls'          => $season_dtls,
                            'date_closing_display' => $date_closing_display,
                            'date_start_display'   => $date_start_display,
                            'date_end_display'     => $date_end_display,
                        )
                    );
                    $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
                    ++$messages_sent;
                }
                if ( $messages_sent ) {
                    // translators: %d number of messages sent.
                    $return->msg = sprintf( __( '%d match secretaries notified', 'racketmanager' ), $messages_sent );
                } else {
                    $return->error = true;
                    $msg[]         = __( 'No notification', 'racketmanager' );
                }
            } else {
                $return->error = true;
                $msg[]         = __( 'No secretary email', 'racketmanager' );
            }
        }
        if ( ! empty( $return->error ) ) {
            $return->msg = __( 'Notification error', 'racketmanager' );
            foreach ( $msg as $error ) {
                $return->msg .= '<br>' . $error;
            }
        }

        return $return;
    }

    /**
     * Resolves the venue name from a club identifier.
     *
     * @param int|null $club_id Club identifier used to look up the venue club.
     *
     * @return string Venue club shortcode.
     *
     * @throws TypeError If no club identifier is provided or the resolved venue value cannot be returned as a string.
     */
    private function get_venue_name( ?int $club_id ): string {
        if ( ! empty( $club_id ) ) {
            try {
                $venue_club = $this->club_service->get_club( $club_id );
                $venue_name = $venue_club->shortcode;
            } catch ( Club_Not_Found_Exception $e ) {
                $venue_name = $e;
            }
        } else {
            $venue_name = null;
        }

        return $venue_name;
    }

    /**
     * Formats and returns the season entry date display values.
     *
     * Mutates the provided season details object by setting date_closing_display, date_start_display, and date_end_display properties.
     *
     * @param object $season_dtls Season details object containing optional date_closing, date_start, and date_end properties.
     *
     * @return array{0: string|null, 1: string|null, 2: string|null} Formatted closing, start, and end date display values.
     *
     * @throws Throwable If formatting any date fails.
     */
    private function present_entry_open_dates( object $season_dtls ): array {
        $season_dtls->date_closing_display = $this->format_date( isset( $season_dtls->date_closing ) ? (string) $season_dtls->date_closing : null );
        $season_dtls->date_start_display   = $this->format_date( isset( $season_dtls->date_start ) ? (string) $season_dtls->date_start : null );
        $season_dtls->date_end_display     = $this->format_date( isset( $season_dtls->date_end ) ? (string) $season_dtls->date_end : null );

        return [ $season_dtls->date_closing_display, $season_dtls->date_start_display, $season_dtls->date_end_display ];
    }

    /**
     * Formats a MySQL date string using the configured date format.
     *
     * @param string|null $date Date string to format, or null/empty/zero date to return an empty string.
     *
     * @return string Formatted date string, or an empty string when the input is invalid or formatting fails.
     *
     * @throws Throwable If retrieving the configured date format or formatting the date fails.
     */
    private function format_date( ?string $date ): string {
        if ( empty( $date ) || str_starts_with( $date, '0000-00-00' ) ) {
            return '';
        }

        $format = $this->option_service->get_date_format();
        if ( empty( $format ) ) {
            $format = 'd/m/Y';
        }

        $formatted = mysql2date( $format, $date );

        return is_string( $formatted ) ? $formatted : '';
    }

    /**
     * Sends team entry reminder emails to clubs with outstanding competition entries.
     *
     * Builds reminder messages for each pending club match secretary and returns a status object summarising the notification outcome.
     *
     * @param int|null $competition_id Competition identifier used to find the competition and pending club entries.
     * @param int|null $season Season name or year used to select season details and build entry URLs.
     *
     * @return object{error: bool, msg: string} Notification result containing an error flag and user-facing message.
     *
     * @throws Clubs_Not_Found_Exception | Throwable When no clubs have outstanding entries for the competition and season.
     */
    public function notify_team_entry_reminder( ?int $competition_id, ?int $season ): object {
        $competition = $this->competition_service->get_by_id( $competition_id );
        $clubs       = $this->get_clubs_pending_entry( $competition_id, $season );
        if ( empty( $clubs ) ) {
            throw new Clubs_Not_Found_Exception( esc_html__( 'No clubs with outstanding entries', 'racketmanager' ) );
        }
        $return        = new stdClass();
        $return->error = false;
        $return->msg   = '';
        $messages_sent = 0;
        $msg           = [];

        $season_dtls             = (object) $competition->get_season_by_name( (string) ( $season ) );
        $season_dtls->venue_name = null;
        if ( $competition->is_league ) {
            $is_championship = false;
        } else {
            $is_championship         = true;
            $season_dtls->venue_name = $this->get_venue_name( $season_dtls->venue );
        }
        $days_remaining   = $this->get_remaining_days( $season_dtls->date_closing );
        $url              = $this->option_service->get_site_url() . '/entry-form/' . Seo_Slug::encode( $competition->get_name() ) . '/' . $season . '/';
        $competition_name = $competition->get_name() . ' ' . $season;
        $headers          = array();
        $from_email       = $this->option_service->get_confirmation_email( $competition->get_type() );
        if ( $from_email ) {
            $headers[]         = RACKETMANAGER_FROM_EMAIL . ucfirst( $competition->get_type() ) . 'Secretary <' . $from_email . '>';
            $headers[]         = RACKETMANAGER_CC_EMAIL . ucfirst( $competition->get_type() ) . 'Secretary <' . $from_email . '>';
            $organisation_name = $this->option_service->get_site_name();

            [ $date_closing_display, $date_start_display, $date_end_display ] = $this->present_entry_open_dates( $season_dtls );

            foreach ( $clubs as $club ) {
                $match_secretary = $this->player_service->get_match_secretary_details( $club->id );
                $email_subject   = $this->option_service->get_site_name() . ' - ' . ucwords( $competition_name ) . ' ' . __( 'Entries Closing Soon', 'racketmanager' ) . ' - ' . $club->name;
                $email_to        = $match_secretary->display_name . ' <' . $match_secretary->email . '>';
                $action_url      = $url . Seo_Slug::encode( $club->shortcode ) . '/';
                $email_message   = $this->view_renderer->render_to_string(
                    'email/competition-entry-open',
                    array(
                        'email_subject'        => $email_subject,
                        'from_email'           => $from_email,
                        'action_url'           => $action_url,
                        'site_url'             => $this->option_service->get_site_url(),
                        'organisation'         => $organisation_name,
                        'is_championship'      => $is_championship,
                        'competition'          => $competition_name,
                        'addressee'            => $match_secretary->display_name,
                        'season_dtls'          => $season_dtls,
                        'days_remaining'       => $days_remaining,
                        'date_closing_display' => $date_closing_display,
                        'date_start_display'   => $date_start_display,
                        'date_end_display'     => $date_end_display,
                    )
                );
                $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
                ++$messages_sent;
            }
            // translators: %d number of messages sent.
            $return->msg = sprintf( __( '%d match secretaries notified', 'racketmanager' ), $messages_sent );
        } else {
            $return->error = true;
            $msg[]         = __( 'No secretary email', 'racketmanager' );
        }
        if ( ! empty( $return->error ) ) {
            $return->msg = __( 'Notification error', 'racketmanager' );
            foreach ( $msg as $error ) {
                $return->msg .= '<br>' . $error;
            }
        }

        return $return;
    }

    /**
     * Retrieves clubs that have not yet entered the competition for the given season.
     *
     * @param int|null $competition_id Competition identifier used to load the competition.
     * @param int|null $season Season to validate against the competition and query pending clubs for.
     *
     * @return array Clubs that do not yet have an entry for the competition season.
     *
     * @throws Throwable If the competition cannot be loaded, the season is invalid, or the repository query fails.
     */
    public function get_clubs_pending_entry( ?int $competition_id, ?int $season ): array {
        $competition = $this->competition_service->get_by_id( $competition_id );
        $this->competition_service->is_season_valid_for_competition( $competition, $season );

        return $this->club_repository->find_clubs_not_entered( $competition->get_id(), (string) ( $season ) );
    }

    /**
     * Calculates the number of days between now and the given date.
     *
     * @param string $date Date/time string parseable by PHP's date_create().
     *
     * @return int Number of calendar days between the current date/time and the given date.
     */
    private function get_remaining_days( string $date ): int {
        $date_closing   = date_create( $date );
        $now            = date_create();
        $remaining_time = date_diff( $now, $date_closing );

        return $remaining_time->days;
    }

    /**
     * Validates and submits a club's league entry request.
     *
     * Creates or updates league team entry data, applies requested team withdrawals, and records validation failures without throwing for missing competitions or events.
     *
     * @param object $request Entry request containing the competition, season, club, events entered, court availability, team details, and optional withdrawn team IDs.
     *
     * @return bool True when the entry request is accepted.
     * @throws Validation_Failed_Exception When validation or submission fails.
     *
     * @throws Throwable If an unexpected service, repository, persistence, or validation dependency failure is not handled internally.
     */
    public function request_league_entry( $request ): bool {
        $validator   = $this->create_competition_entry_validator();
        $club_entry  = new stdClass();
        $competition = null;
        try {
            $competition = $this->competition_service->get_by_id( $request->competition_id );
        } catch ( Competition_Not_Found_Exception $e ) {
            $validator->mark_error( $e->getMessage() );
        }
        if ( empty( $validator->error ) ) {
            $validator = $validator->season_set( $request->season, $competition->get_seasons() );
            $competition->set_current_season( $this->clock->now(), $request->season );
            $validator   = $validator->competition_open( $competition );
            $start_times = $this->get_start_times( $competition->settings );
            $club        = $this->club_repository->find_by_id( (int) $request->club_id );
            if ( ! $club ) {
                $validator->set_errors( 'club', __( 'Club not found', 'racketmanager' ) );
            }
            $allowed_events        = $this->competition_service->get_entry_events( $competition, $request->season );
            $allowed_event_ids     = array_map( static fn( $ev ): int => (int) ( is_object( $ev ) ? ( $ev->id ?? ( method_exists( $ev, 'get_id' ) ? $ev->get_id() : 0 ) ) : $ev ), $allowed_events );
            $validator             = $validator->events_entry( $request->events_entered );
            $validator             = $validator->events_allowed( $request->events_entered, $allowed_event_ids );
            $validator             = $validator->num_courts_available( $request->num_courts_available );
            $match_day_restriction = isset( $competition->settings['match_day_restriction'] );
            $weekend_allowed       = isset( $competition->settings['match_day_weekends'] );
            for ( $i = 0; $i < 7; ++$i ) {
                $competition_days['teams'][ $i ]     = array();
                $competition_days['available'][ $i ] = array();
            }
            $weekend_matches          = array();
            $event_type_allowed_days  = array();
            $event_type_teams         = array();
            $courts_needed            = array();
            $filtered_withdrawn_teams = array();

            foreach ( $request->events_entered as $event_id => $teams ) {
                try {
                    $event = $this->competition_service->get_event_by_id( $event_id );
                } catch ( Event_Not_Found_Exception ) {
                    $validator = $validator->event();
                    continue;
                }
                $week = $event->offset ?? '0';
                if ( ! isset( $courts_needed[ $week ] ) ) {
                    $courts_needed[ $week ] = array();
                }
                if ( ! isset( $weekend_matches[ $event->type ] ) ) {
                    $weekend_matches[ $event->type ] = 0;
                }
                $event_days = $event->match_days_allowed ?? array();
                if ( empty( $event_days ) ) {
                    $allowed_days = ! empty( $competition->match_days_allowed ) ? array_keys( array_filter( $competition->match_days_allowed ) ) : range( 0, 4 );
                } else {
                    $allowed_days = array_keys( array_filter( $event_days ) );
                }
                $allowed_weekdays = array_map( 'intval', array_filter( $allowed_days, fn( $d ) => intval( $d ) < 5 ) );
                if ( ! isset( $event_type_allowed_days[ $event->type ] ) ) {
                    $event_type_allowed_days[ $event->type ] = array();
                }
                $event_type_allowed_days[ $event->type ] = array_unique( array_merge( $event_type_allowed_days[ $event->type ], $allowed_weekdays ) );
                if ( $match_day_restriction ) {
                    foreach ( $allowed_weekdays as $event_day ) {
                        if ( ! isset( $competition_days['teams'][ $event_day ][ $event->type ] ) ) {
                            $competition_days['teams'][ $event_day ][ $event->type ] = 0;
                        }
                    }
                }
                $event_entry       = new stdClass();
                $event_entry->id   = $event_id;
                $event_entry->name = $event->get_name();
                $event_entry->type = $event->get_type();

                // Check withdrawn teams for hierarchy.
                $withdrawn_teams           = $request->missed_team_ids[ $event_id ] ?? array();
                $withdrawn_team_numbers    = array();
                $actual_withdrawn_team_ids = array();
                if ( ! empty( $withdrawn_teams ) ) {
                    $eligible_rows = $this->league_team_repository->find_teams_to_withdraw_from_league(
                        (int) $request->club_id,
                        (string) $request->season,
                        (int) $event_id,
                        array_map( 'intval', $withdrawn_teams )
                    );
                    $eligible_ids  = array();
                    foreach ( $eligible_rows as $eligible_row ) {
                        if ( Team_Profile::WITHDRAWN !== $eligible_row->get_profile_enum() ) {
                            $eligible_ids[ $eligible_row->get_team_id() ] = true;
                        }
                    }
                    foreach ( $withdrawn_teams as $withdrawn_team_id ) {
                        if ( ! isset( $eligible_ids[ (int) $withdrawn_team_id ] ) ) {
                            continue;
                        }
                        $actual_withdrawn_team_ids[] = (int) $withdrawn_team_id;
                        $withdrawn_team_obj          = $this->team_repository->find_by_id( (int) $withdrawn_team_id );
                        $withdrawn_team_title        = $withdrawn_team_obj ? ( $withdrawn_team_obj->title ?? $withdrawn_team_obj->get_name() ) : '';
                        $withdrawn_team_numbers[]    = $this->parse_team_number( $withdrawn_team_title );
                    }
                }
                if ( ! empty( $actual_withdrawn_team_ids ) ) {
                    $filtered_withdrawn_teams[ $event_id ] = $actual_withdrawn_team_ids;
                }
                $min_withdrawn_num = ! empty( $withdrawn_team_numbers ) ? min( $withdrawn_team_numbers ) : null;

                foreach ( $teams as $team_id => $team ) {
                    $team_name    = $team->team_name ?? null;
                    $captain      = $team->captain_name ?? null;
                    $captain_id   = $team->captain_id ?? null;
                    $contactno    = $team->phone ?? null;
                    $contactemail = $team->email ?? null;
                    $match_day    = $team->match_day ?? null;
                    $match_time   = $team->match_time ?? null;
                    $league_id    = $team->league_id ?? null;
                    $field_ref    = $event_id . '-' . $team_id;
                    $validator    = $validator->match_day( $match_day, $field_ref, $match_day_restriction, $event_days );
                    $validator    = $validator->match_time( $match_time, $field_ref, $match_day, $start_times );
                    $validator    = $validator->captain( $captain, $contactno, $contactemail, $field_ref, $captain_id );
                    if ( $match_day_restriction && $weekend_allowed && ( '5' === (string) $match_day || '6' === (string) $match_day ) ) {
                        ++$weekend_matches[ $event->type ];
                    }

                    $team_obj  = $this->team_repository->find_by_id( (int) $team_id );
                    $validator = $validator->team_exists( $team_obj, $field_ref );
                    if ( ! $team_obj ) {
                        continue;
                    }
                    $expected_type = Event_Type_Lookup::team_type_for_event( $event->get_type() );
                    if ( $club && ( $team_obj->club_id !== (int) $request->club_id || $team_obj->get_type() !== $expected_type ) ) {
                        $validator->set_errors( 'teamEvent-' . $field_ref, __( 'Team does not belong to this club and event', 'racketmanager' ) );
                        continue;
                    }

                    $existing_league_teams = $this->league_team_repository->find_by_event_id( $event_id, '' === (string) $request->season ? null : (int) $request->season, (int) $team_id );
                    if ( ! empty( $existing_league_teams ) ) {
                        $active_league_ids = array();
                        foreach ( $existing_league_teams as $existing_league_team ) {
                            if ( $existing_league_team->get_profile_enum() === Team_Profile::ACTIVE ) {
                                $active_league_ids[ $existing_league_team->get_league_id() ] = true;
                            }
                        }

                        if ( count( $active_league_ids ) > 1 ) {
                            $validator = $validator->team_duplicate( $field_ref );
                        }
                    }
                    $team_title                         = $team_obj->title ?? $team_obj->get_name();
                    $team_num                           = $this->parse_team_number( $team_title );
                    $event_type_teams[ $event->type ][] = array(
                        'team_id'     => $team_id,
                        'team_number' => $team_num,
                        'match_day'   => $match_day,
                        'field_ref'   => $field_ref,
                    );

                    if ( null !== $min_withdrawn_num && $team_num > $min_withdrawn_num ) {
                        $validator = $validator->team_withdrawn( $field_ref );
                    }

                    if ( empty( $validator->error ) ) {
                        if ( $match_day_restriction ) {
                            if ( ! isset( $competition_days['teams'][ $match_day ][ $event->type ] ) ) {
                                $competition_days['teams'][ $match_day ][ $event->type ] = 0;
                            }
                            ++$competition_days['teams'][ $match_day ][ $event->type ];
                            $competition_days['available'][ $match_day ] = $request->num_courts_available / ( $event->num_rubbers ?: 2 );
                        }
                        if ( ! empty( $match_time ) && strlen( $match_time ) === 5 ) {
                            $match_time = $match_time . ':00';
                        }
                        if ( ! isset( $courts_needed[ $week ][ $match_day ] ) ) {
                            $courts_needed[ $week ][ $match_day ] = array();
                        } elseif ( ! isset( $courts_needed[ $week ][ $match_day ][ $match_time ] ) ) {
                            foreach ( $courts_needed[ $week ][ $match_day ] as $schedule_time => $value ) {
                                $validator = $validator->match_overlap( $match_time, $schedule_time, $field_ref );
                            }
                        }
                        if ( ! isset( $courts_needed[ $week ][ $match_day ][ $match_time ] ) ) {
                            $courts_needed[ $week ][ $match_day ][ $match_time ]['teams']  = 0;
                            $courts_needed[ $week ][ $match_day ][ $match_time ]['courts'] = 0;
                        }
                        $courts_needed[ $week ][ $match_day ][ $match_time ]['teams']  += 1;
                        $courts_needed[ $week ][ $match_day ][ $match_time ]['courts'] += $event->num_rubbers;

                        $event_entry->team[] = Team_Entry_DTO::from_array(
                            array(
                                'id'         => $team_id,
                                'team_name'  => $team_name,
                                'match_day'  => $match_day,
                                'match_time' => $match_time,
                                'captain_id' => $captain_id,
                                'captain'    => $captain,
                                'telephone'  => $contactno,
                                'email'      => $contactemail,
                                'existing'   => empty( $league_id ),
                            )
                        );
                    }
                }
                $club_entry->events[] = $event_entry;
            }

            $validator = $validator->events_missing_teams( $request->empty_event_ids );
            $validator = $validator->entry_acceptance( $request->acceptance );
            if ( ! empty( $request->num_courts_available ) ) {
                $club_entry->num_courts_available = $request->num_courts_available;
                foreach ( $courts_needed as $week ) {
                    foreach ( $week as $match_day => $match_day_value ) {
                        foreach ( $match_day_value as $match_time => $court_data ) {
                            $validator = $validator->court_needs( $request->num_courts_available, $court_data, (string) $match_day, (string) $match_time );
                        }
                    }
                }
                if ( $match_day_restriction && $weekend_allowed && ! empty( $event_type_teams ) ) {
                    foreach ( $event_type_teams as $event_type => $teams_data ) {
                        $weekday_team_nums = array();
                        $weekend_teams     = array();

                        foreach ( $teams_data as $team_info ) {
                            if ( in_array( strval( $team_info['match_day'] ), array( '5', '6' ), true ) ) {
                                $weekend_teams[] = $team_info;
                            } else {
                                $weekday_team_nums[] = $team_info['team_number'];
                            }
                        }

                        if ( ! empty( $weekend_teams ) && ! empty( $weekday_team_nums ) ) {
                            $max_weekday_num = max( $weekday_team_nums );
                            foreach ( $weekend_teams as $weekend_team ) {
                                if ( $weekend_team['team_number'] < $max_weekday_num ) {
                                    $validator = $validator->weekend_match( $weekend_team['field_ref'] );
                                }
                            }
                        }
                    }
                }
                if ( ! $validator->error && $match_day_restriction && $weekend_allowed && ! empty( $weekend_matches ) ) {
                    foreach ( $weekend_matches as $event_type => $team_count ) {
                        if ( $team_count ) {
                            $allowed_days_for_event = 0;
                            $underfilled_days       = 0;
                            $max_allowed_free       = 1;
                            $permitted_days         = $event_type_allowed_days[ $event_type ] ?? range( 0, 4 );
                            foreach ( $permitted_days as $match_day ) {
                                $i = intval( $match_day );
                                if ( $i < 5 ) {
                                    ++$allowed_days_for_event;
                                    $day_teams          = $competition_days['teams'][ $i ] ?? array();
                                    $total_teams_on_day = array_sum( $day_teams );
                                    $available_slots    = ! empty( $competition_days['available'][ $i ] ) ? $competition_days['available'][ $i ] : ( $request->num_courts_available / 2 );
                                    if ( $total_teams_on_day > 0 && $available_slots > 0 ) {
                                        $free_slots = ( $total_teams_on_day / 2 ) / $available_slots;
                                        if ( $free_slots < 1 ) {
                                            ++$underfilled_days;
                                        }
                                    } else {
                                        ++$underfilled_days;
                                    }
                                }
                            }
                            if ( $allowed_days_for_event > 0 && $underfilled_days > $max_allowed_free ) {
                                $validator = $validator->free_slots( '0' );
                            }
                        }
                    }
                }
            }
        }
        if ( empty( $validator->error ) ) {
            $club_entry->club             = $request->club_id;
            $club_entry->season           = $request->season;
            $club_entry->comments         = $request->comments;
            $club_entry->withdrawn_events = $request->missed_event_ids;
            $club_entry->withdrawn_teams  = $filtered_withdrawn_teams ?? array();
            $club_entry->competition      = $competition;

            return $this->league_entry_valid( $request->club_id, $club_entry );
        }

        throw $this->create_validation_exception_from_validator( $validator, __( 'Invalid league entry', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
    }

    /**
     * Creates a competition entry input validator.
     *
     * @return Competition_Entry_Input_Validator Validator configured with the required club, team, player, and event repositories.
     */
    private function create_competition_entry_validator(): Competition_Entry_Input_Validator {
        return new Competition_Entry_Input_Validator(
            club_repository: $this->club_repository,
            team_repository: $this->team_repository,
            player_repository: $this->player_repository,
            event_repository: $this->event_repository,
        );
    }

    /**
     * Extracts configured weekday and weekend start-time bounds.
     *
     * @param ArrayAccess<string, mixed>|array<string, mixed> $settings Settings containing optional start_time weekday and weekend min/max values.
     *
     * @return array{weekday?: array{min: mixed, max: mixed}, weekend?: array{min: mixed, max: mixed}} Available start-time bounds keyed by day type.
     *
     * @throws Throwable If an ArrayAccess implementation fails while reading settings.
     */
    private function get_start_times( ArrayAccess|array $settings ): array {
        $start_times = array();
        if ( ! empty( $settings['start_time']['weekday']['min'] ) && ! empty( $settings['start_time']['weekday']['max'] ) ) {
            $start_times['weekday']['min'] = $settings['start_time']['weekday']['min'];
            $start_times['weekday']['max'] = $settings['start_time']['weekday']['max'];
        }
        if ( ! empty( $settings['start_time']['weekend']['min'] ) && ! empty( $settings['start_time']['weekend']['max'] ) ) {
            $start_times['weekend']['min'] = $settings['start_time']['weekend']['min'];
            $start_times['weekend']['max'] = $settings['start_time']['weekend']['max'];
        }

        return $start_times;
    }

    /**
     * Extracts the team number from a team title.
     *
     * @param string $team_title Team title whose trailing numeric value should be parsed.
     *
     * @return int Parsed positive team number, or 1 when no positive trailing number is found.
     */
    private function parse_team_number( string $team_title ): int {
        $name_array = explode( ' ', trim( $team_title ) );
        $num        = intval( end( $name_array ) );
        if ( ! $num && preg_match( '/(\d+)$/', trim( $team_title ), $matches ) ) {
            $num = intval( $matches[1] );
        }
        return $num > 0 ? $num : 1;
    }

    /**
     * Validates and submits a club's league entry.
     *
     * Updates league team records according to their current profile, may create missing teams, mutates the entry payload with the resolved club name, records withdrawals and court availability, and sends the league entry confirmation email. Contact-detail update failures are logged and do not prevent submission.
     *
     * @param int    $club_id Club identifier for the league entry.
     * @param object $club_entry League entry payload containing season, competition, event, team, withdrawal, and court availability details.
     *
     * @return bool True when the league entry is processed successfully.
     *
     * @throws Club_Not_Found_Exception | Throwable When the club cannot be found.
     */
    public function league_entry_valid( int $club_id, object $club_entry ): bool {
        $club = $this->club_repository->find_by_id( $club_id );
        if ( ! $club ) {
            throw new Club_Not_Found_Exception( esc_html( Club_Message_Lookup::club_not_found( $club_id ) ) );
        }
        $club_entry->club_name = $club->get_name();
        $event_details         = array();
        foreach ( $club_entry->events as $event_entry ) {
            $event_id                    = $event_entry->id;
            $league_event_entry['event'] = $event_entry->name;
            $league_entries              = array();
            foreach ( $event_entry->team as $team_entry ) {
                $match_day = Match_Day_Lookup::label( (string) $team_entry->match_day );

                if ( empty( $team_entry->id ) ) {
                    $team    = $this->club_command_service->create_team( $club_id, $event_entry->type );
                    $team_id = $team->id;
                } else {
                    $team_id = $team_entry->id;
                }
                $league_teams = $this->league_team_repository->find_by_event_id( $event_id, '' === (string) $club_entry->season ? null : (int) $club_entry->season, $team_id );
                if ( $league_teams ) {
                    $active_rows         = array();
                    $pending_or_new_rows = array();
                    $withdrawn_rows      = array();
                    foreach ( $league_teams as $lt ) {
                        if ( $lt->get_profile_enum() === Team_Profile::ACTIVE ) {
                            $active_rows[] = $lt;
                        } elseif ( $lt->get_profile_enum() === Team_Profile::PENDING || $lt->get_profile_enum() === Team_Profile::NEW ) {
                            $pending_or_new_rows[] = $lt;
                        } elseif ( $lt->get_profile_enum() === Team_Profile::WITHDRAWN ) {
                            $withdrawn_rows[] = $lt;
                        }
                    }

                    if ( ! empty( $active_rows ) ) {
                        // Persist only active rows.
                        foreach ( $active_rows as $league_team ) {
                            $league_team->set_captain( $team_entry->captain_id );
                            $league_team->set_match_day( $match_day );
                            $league_team->set_match_time( $team_entry->match_time );
                            $league_team->set_status();
                            $this->league_team_repository->save( $league_team );
                        }
                    } elseif ( ! empty( $pending_or_new_rows ) ) {
                        // Promote exactly one PENDING or NEW row.
                        $league_team = $pending_or_new_rows[0];
                        $league_team->set_captain( $team_entry->captain_id );
                        $league_team->set_match_day( $match_day );
                        $league_team->set_match_time( $team_entry->match_time );
                        $league_team->set_entered_state( Team_Profile::ACTIVE );
                        $league_team->set_status();
                        $this->league_team_repository->save( $league_team );
                    } elseif ( ! empty( $withdrawn_rows ) ) {
                        // Reactivate only the first withdrawn row.
                        $league_team = $withdrawn_rows[0];
                        $league_team->set_captain( $team_entry->captain_id );
                        $league_team->set_match_day( $match_day );
                        $league_team->set_match_time( $team_entry->match_time );
                        $league_team->set_entered_state( Team_Profile::ACTIVE );
                        $league_team->set_status();
                        $this->league_team_repository->save( $league_team );
                    }
                } else {
                    $league_id               = $this->league_repository->get_lowest_league_id_by_event( $event_id );
                    $league_team             = new stdClass();
                    $league_team->team_id    = $team_entry->id ?? $team_entry->team_id ?? null;
                    $league_team->league_id  = $league_id;
                    $league_team->season     = $club_entry->season;
                    $league_team->captain    = $team_entry->captain_id;
                    $league_team->match_day  = $match_day;
                    $league_team->match_time = $team_entry->match_time;
                    $league_team->rank       = 99;
                    $league_team->status     = 'NT';
                    $league_team->profile    = 1;
                    $league_team             = League_Team_Factory::from_object( $league_team );
                    $this->league_team_repository->save( $league_team );
                }
                try {
                    $this->player_service->update_contact_details( $team_entry->captain_id, $team_entry->telephone, $team_entry->email );
                } catch ( Exception $e ) {
                    error_log( __( 'Unable to update contact details', 'racketmanager' ) . ': ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                }

                $league_entry                 = array();
                $league_entry['teamName']     = $team_entry->team_name;
                $league_entry['captain']      = $team_entry->captain;
                $league_entry['contactno']    = $team_entry->telephone;
                $league_entry['contactemail'] = $team_entry->email;
                $league_entry['matchday']     = $match_day;
                $league_entry['matchtime']    = substr( $team_entry->match_time, 0, 5 );
                $league_entries[]             = $league_entry;
            }
            $league_event_entry['teams'] = $league_entries;
            $event_details[]             = $league_event_entry;
        }
        $event_entries['events']               = $event_details;
        $event_entries['num_courts_available'] = $club_entry->num_courts_available;
        if ( ! empty( $club_entry->withdrawn_teams ) ) {
            foreach ( $club_entry->withdrawn_teams as $event_id => $teams ) {
                $this->withdraw_teams( $club_id, $club_entry->season, $event_id, $teams );
            }
        }
        if ( ! empty( $club_entry->withdrawn_events ) ) {
            foreach ( $club_entry->withdrawn_events as $event_id ) {
                $this->withdraw_teams( $club_id, $club_entry->season, $event_id );
            }
        }
        $this->competition_service->set_court_availability( $club_entry->competition->id, $club_id, $club_entry->num_courts_available );

        $email_from    = $this->option_service->get_confirmation_email( 'league' );
        $email_subject = $this->option_service->get_site_name() . ' - ' . ucfirst( $club_entry->competition->name ) . ' ' . $club_entry->season . ' League Entry - ' . $club->get_shortcode();
        $headers       = array();
        if ( false !== filter_var( trim( (string) $email_from ), FILTER_VALIDATE_EMAIL ) ) {
            $secretary_email = __( 'League Secretary', 'racketmanager' ) . ' <' . trim( $email_from ) . '>';
            $headers[]       = RACKETMANAGER_FROM_EMAIL . $secretary_email;
            $headers[]       = RACKETMANAGER_CC_EMAIL . $secretary_email;
        } else {
            $this->logger->error( 'League entry email: confirmation email missing or invalid, From/CC headers omitted', array( 'club_id' => $club_id ) );
        }

        $template                       = 'league-entry';
        $template_args['event_entries'] = $event_entries;
        $this->send_entry_form( $club->get_id(), $template_args, $club_entry, $email_from, $template, $email_subject, $headers );

        return true;
    }

    /**
     * Withdraws matching teams from a league event.
     *
     * Updates each matching league team entry to the withdrawn entered state and status before persisting it.
     *
     * @param int    $club_id Club identifier used to find teams to withdraw.
     * @param string $season Season identifier used to scope the league entries.
     * @param int    $event_id Event identifier used to scope the league entries.
     * @param array  $teams Optional list of team identifiers or filters limiting which teams to withdraw.
     *
     * @return int Number of teams withdrawn.
     *
     * @throws Throwable If finding or saving league team entries fails.
     */
    public function withdraw_teams( int $club_id, string $season, int $event_id, array $teams = array() ): int {
        $teams_to_withdraw = $this->league_team_repository->find_teams_to_withdraw_from_league( $club_id, $season, $event_id, $teams );
        foreach ( $teams_to_withdraw as $league_team_entry ) {
            $league_team_entry->set_entered_state( Team_Profile::WITHDRAWN );
            $league_team_entry->set_status( 'W' );
            $this->league_team_repository->save( $league_team_entry );
        }

        return count( $teams_to_withdraw );
    }

    /**
     * Sends a club entry form email to the club match secretary.
     *
     * Populates template arguments from the club entry, site, and sender details before delegating email delivery to the notification service.
     *
     * @param int    $club_id Club identifier used to resolve the recipient club and match secretary.
     * @param array  $template_args Template arguments to merge with entry form values.
     * @param object $club_entry Club entry data containing season, competition, club name, and comments.
     * @param string $email_from Sender or contact email address included in the template.
     * @param string $template Email template identifier or path.
     * @param string $email_subject Subject line for the entry form email.
     * @param array  $headers Email headers passed to the notification service.
     *
     * @return void
     *
     * @throws Club_Not_Found_Exception If no club exists for the given club identifier.
     */
    public function send_entry_form( int $club_id, array $template_args, object $club_entry, string $email_from, string $template, string $email_subject, array $headers ): void {
        $club = $this->club_repository->find_by_id( $club_id );
        if ( ! $club ) {
            throw new Club_Not_Found_Exception( esc_html( Club_Message_Lookup::club_not_found( $club_id ) ) );
        }
        try {
            $match_secretary = $this->player_service->get_match_secretary_details( $club_id );
        } catch ( Role_Assignment_Not_Found_Exception | Player_Not_Found_Exception ) {
            $match_secretary = null;
        }
        $secretary_email = trim( (string) ( $match_secretary->email ?? '' ) );
        $email_from      = trim( $email_from );
        if ( '' !== $secretary_email && false !== filter_var( $secretary_email, FILTER_VALIDATE_EMAIL ) ) {
            $email_to = $match_secretary->display_name . ' <' . $secretary_email . '> ';
        } elseif ( false !== filter_var( $email_from, FILTER_VALIDATE_EMAIL ) ) {
            $this->logger->error(
                'Entry email: match secretary has no valid email, using confirmation address as recipient',
                array(
                    'club_id'  => $club_id,
                    'template' => $template,
                )
            );
            $email_to = $email_from;
        } else {
            $this->logger->error(
                'Entry email not sent: no match secretary email and no confirmation email configured',
                array(
                    'club_id'  => $club_id,
                    'template' => $template,
                )
            );
            return;
        }

        $template_args['organisation']     = $this->option_service->get_site_name();
        $template_args['season']           = $club_entry->season;
        $template_args['competition_name'] = $club_entry->competition->name;
        $template_args['club']             = $club_entry->club_name;
        $template_args['contact_email']    = $email_from;
        $template_args['comments']         = $club_entry->comments;
        $this->queue_entry_form_email( $template, $template_args, $email_to, $email_subject, $headers );
    }

    /**
     * Renders the entry form email and dispatches an event so it is sent asynchronously.
     *
     * @param string $template Email template.
     * @param array  $template_args Template arguments.
     * @param string $email_to Recipient.
     * @param string $email_subject Subject.
     * @param array  $headers Email headers.
     *
     * @return void
     */
    private function queue_entry_form_email( string $template, array $template_args, string $email_to, string $email_subject, array $headers ): void {
        $email_message = $this->view_renderer->render_to_string( 'email/' . $template, $template_args );
        $this->event_dispatcher->dispatch( new Competition_Entry_Submitted_Event( $email_to, $email_subject, (string) $email_message, array_values( $headers ), $this->clock->now() ) );
    }

    /**
     * Creates a validation exception from a validator-like object.
     *
     * Reads validation errors from accessor methods when available, falls back to legacy public properties, keeps the first message per field, and adds a default validation error when no field errors exist. The exception status is that of the first error.
     *
     * @param object $validator Validator-like object exposing error accessors or compatible public error properties.
     * @param string $default_message Default translatable message to use when a validator message is unavailable.
     *
     * @return Validation_Failed_Exception Exception populated with field messages and HTTP status.
     *
     * @throws Throwable If a validator accessor method throws while reading validation errors.
     */
    private function create_validation_exception_from_validator( object $validator, string $default_message ): Validation_Failed_Exception {
        $errors   = array();
        $messages = array();
        $fields   = method_exists( $validator, 'get_error_fields' ) ? $validator->get_error_fields() : ( $validator->err_flds ?? [] );
        $texts    = method_exists( $validator, 'get_error_messages' ) ? $validator->get_error_messages() : ( $validator->err_msgs ?? [] );
        $statuses = method_exists( $validator, 'get_error_statuses' ) ? $validator->get_error_statuses() : ( $validator->err_statuses ?? [] );
        $status   = method_exists( $validator, 'get_status' ) ? $validator->get_status() : ( $validator->status ?? 400 );
        $codes_in = method_exists( $validator, 'get_error_codes' ) ? $validator->get_error_codes() : ( $validator->err_codes ?? [] );
        $ctx_in   = method_exists( $validator, 'get_error_context' ) ? $validator->get_error_context() : ( $validator->err_context ?? [] );
        $codes    = array();
        $contexts = array();
        $first    = null;

        foreach ( $fields as $index => $field ) {
            if ( array_key_exists( $field, $errors ) ) {
                continue;
            }
            $errors[ $field ] = $texts[ $index ] ?? $default_message;
            if ( ! empty( $codes_in[ $index ] ) ) {
                $codes[ $field ]    = $codes_in[ $index ];
                $contexts[ $field ] = $ctx_in[ $index ] ?? array();
            }
            $messages[] = $errors[ $field ];
            $first    ??= $statuses[ $index ] ?? 400;
        }

        if ( empty( $fields ) ) {
            $message                    = method_exists( $validator, 'get_message' ) ? $validator->get_message() : ( $validator->msg ?? null );
            $errors['validation_error'] = $message ?: $default_message;
            $messages[]                 = $errors['validation_error'];
            $first                      = $status;
        }

        return new Validation_Failed_Exception( $errors, null, (int) $first, $messages, $codes, array(), $contexts );
    }

    /**
     * Requests a cup competition entry for a club.
     *
     * Validates the requested competition, season, club, events, teams, match details, captain contact details, and acceptance before building the club entry and submitting it when valid.
     *
     * @param object $request Entry request containing competition_id, season, club_id, events_entered, acceptance, and optional comments.
     *
     * @return bool True when the cup entry is accepted.
     * @throws Validation_Failed_Exception When validation fails.
     *
     * @throws Throwable If an unexpected service, repository, validation, DTO creation, or entry submission failure occurs.
     */
    public function request_cup_entry( $request ): bool {
        $validator   = $this->create_competition_entry_validator();
        $club_entry  = new stdClass();
        $competition = null;
        try {
            $competition = $this->competition_service->get_by_id( $request->competition_id );
        } catch ( Competition_Not_Found_Exception $e ) {
            $validator->mark_error( $e->getMessage() );
        }
        if ( empty( $validator->error ) ) {
            $validator = $validator->season_set( $request->season, $competition->get_seasons() );
            $competition->set_current_season( $this->clock->now(), $request->season );
            $validator         = $validator->competition_open( $competition );
            $start_times       = $this->get_start_times( $competition->settings );
            $validator         = $validator->club( null === $request->club_id ? null : (string) $request->club_id );
            $allowed_events    = $this->competition_service->get_entry_events( $competition, $request->season );
            $allowed_event_ids = array_map( static fn( $ev ): int => (int) ( is_object( $ev ) ? ( $ev->id ?? ( method_exists( $ev, 'get_id' ) ? $ev->get_id() : 0 ) ) : $ev ), $allowed_events );
            $validator         = $validator->events_entry( $request->events_entered );
            $validator         = $validator->events_allowed( $request->events_entered, $allowed_event_ids );
            foreach ( $request->events_entered as $event_id => $team ) {
                try {
                    $event = $this->competition_service->get_event_by_id( $event_id );
                } catch ( Event_Not_Found_Exception ) {
                    $validator = $validator->event();
                    continue;
                }
                $team_id      = $team->team_id ?? null;
                $captain      = $team->captain ?? null;
                $captain_id   = $team->captain_id ?? null;
                $contactno    = $team->phone ?? null;
                $contactemail = $team->email ?? null;
                $match_day    = $team->match_day ?? null;
                $match_time   = $team->match_time ?? null;
                $field_ref    = (string) $event_id;
                $validator    = $validator->events_has_teams( $team_id, $event_id );
                if ( empty( $team_id ) ) {
                    continue;
                }

                try {
                    $team_details = $this->team_repository->find_by_id( $team_id );
                } catch ( Team_Not_Found_Exception ) {
                    $validator = $validator->team( $team_id );
                    continue;
                }
                if ( ! $team_details ) {
                    $validator = $validator->team( $team_id );
                    continue;
                }
                $expected_type = Event_Type_Lookup::team_type_for_event( $event->get_type() );
                if ( $team_details->club_id !== (int) $request->club_id || $team_details->get_type() !== $expected_type ) {
                    $validator->set_errors( 'teamEvent-' . $field_ref, __( 'Team does not belong to this club and event', 'racketmanager' ) );
                    continue;
                }

                $validator = $validator->match_day( $match_day, $field_ref );
                $validator = $validator->match_time( $match_time, $field_ref, $match_day, $start_times );
                $validator = $validator->captain( $captain, $contactno, $contactemail, $field_ref, $captain_id );
                $league_id = $this->event_query_service->get_primary_league_id( $event );
                if ( empty( $league_id ) || $league_id <= 0 ) {
                    $validator->set_errors( 'event-' . $event_id, __( 'No league configured for event', 'racketmanager' ) );
                    continue;
                }

                $event_entry          = new stdClass();
                $event_entry->id      = $event_id;
                $event_entry->name    = $event->get_name();
                $event_entry->type    = $event->get_type();
                $event_entry->team    = Team_Entry_DTO::from_array(
                    array(
                        'id'         => $team_id,
                        'team_name'  => $team_details->get_name(),
                        'match_day'  => $match_day,
                        'match_time' => $match_time,
                        'captain_id' => $captain_id,
                        'captain'    => $captain,
                        'telephone'  => $contactno,
                        'email'      => $contactemail,
                        'league_id'  => $league_id,
                    )
                );
                $club_entry->events[] = $event_entry;

            }
            $validator = $validator->entry_acceptance( $request->acceptance );
        }
        if ( empty( $validator->error ) ) {
            $club_entry->competition = $competition;
            $club_entry->club        = $request->club_id;
            $club_entry->season      = $request->season;
            $club_entry->comments    = $request->comments;
            $this->cup_entry_valid( $request->club_id, $club_entry );

            return true;
        }

        throw $this->create_validation_exception_from_validator( $validator, __( 'Invalid cup entry', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
    }

    /**
     * Validates and submits a club cup entry.
     *
     * Updates the supplied entry payload with the club name, creates or updates league-team records for each event, logs contact-detail update failures without aborting, and sends the cup entry confirmation email.
     *
     * @param int    $club_id Club identifier for the cup entry.
     * @param object $club_entry Cup entry payload containing season, competition, and event/team details.
     *
     * @return void
     *
     * @throws Club_Not_Found_Exception If the club cannot be found.
     * @throws League_Not_Found_Exception If an event has no existing league team and no valid league identifier.
     */
    public function cup_entry_valid( int $club_id, object $club_entry ): void {
        $club = $this->club_repository->find_by_id( $club_id );
        if ( ! $club ) {
            throw new Club_Not_Found_Exception( esc_html( Club_Message_Lookup::club_not_found( $club_id ) ) );
        }
        $club_entry->club_name = $club->get_name();

        foreach ( $club_entry->events as $event_entry ) {
            $event_id     = $event_entry->id;
            $team         = $event_entry->team;
            $team_id      = $team->id;
            $league_teams = $this->league_team_repository->find_by_event_id( $event_id, '' === (string) $club_entry->season ? null : (int) $club_entry->season, $team_id );
            if ( ! $league_teams && ( empty( $team->league_id ) || (int) $team->league_id <= 0 ) ) {
                throw new League_Not_Found_Exception( esc_html( Competition_Message_Lookup::league_not_found_for_event( (int) $event_id ) ) );
            }
        }

        $cup_entries = array();
        foreach ( $club_entry->events as $event_entry ) {
            $event_id     = $event_entry->id;
            $event_name   = $event_entry->name;
            $cup_entry    = array();
            $team         = $event_entry->team;
            $team_id      = $team->id;
            $match_day    = Match_Day_Lookup::label( $team->match_day );
            $league_teams = $this->league_team_repository->find_by_event_id( $event_id, '' === (string) $club_entry->season ? null : (int) $club_entry->season, $team_id );
            if ( $league_teams ) {
                foreach ( $league_teams as $league_team ) {
                    $league_team->set_captain( $team->captain_id );
                    $league_team->set_match_day( $match_day );
                    $league_team->set_match_time( $team->match_time );
                    $this->league_team_repository->save( $league_team );
                }
            } else {
                $league_team             = new stdClass();
                $league_team->team_id    = $team->id;
                $league_team->league_id  = (int) $team->league_id;
                $league_team->season     = $club_entry->season;
                $league_team->captain    = $team->captain_id;
                $league_team->match_day  = $match_day;
                $league_team->match_time = $team->match_time;
                $league_team->profile    = Team_Profile::ACTIVE->value;
                $league_team             = League_Team_Factory::from_object( $league_team );
                $save_result             = $this->league_team_repository->save( $league_team );
                if ( false === $save_result ) {
                    $this->logger->error(
                        'Cup entry: failed to save new league team.',
                        array(
                            'team_id'   => $team_id,
                            'league_id' => (int) $team->league_id,
                            'event_id'  => $event_id,
                            'season'    => $club_entry->season,
                        )
                    );
                }
            }
            try {
                $this->player_service->update_contact_details( $team->captain_id, $team->telephone, $team->email );
            } catch ( Exception $e ) {
                error_log( __( 'Unable to update contact details', 'racketmanager' ) . ': ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            $cup_entry['event']        = $event_name;
            $cup_entry['teamName']     = $team->team_name;
            $cup_entry['captain']      = $team->captain;
            $cup_entry['contactno']    = $team->telephone;
            $cup_entry['contactemail'] = $team->email;
            $cup_entry['matchday']     = $match_day;
            $cup_entry['matchtime']    = $team->match_time;
            $cup_entries[]             = $cup_entry;
        }
        $email_from    = $this->option_service->get_confirmation_email( 'cup' );
        $email_subject = $this->option_service->get_site_name() . ' - ' . ucfirst( $club_entry->competition->name ) . ' ' . $club_entry->season . ' ' . __( 'Entry', 'racketmanager' ) . ' - ' . $club->get_shortcode();
        $headers       = array();
        if ( false !== filter_var( trim( (string) $email_from ), FILTER_VALIDATE_EMAIL ) ) {
            $secretary_email = __( 'Cup Secretary', 'racketmanager' ) . ' <' . trim( $email_from ) . '>';
            $headers[]       = RACKETMANAGER_FROM_EMAIL . $secretary_email;
            $headers[]       = RACKETMANAGER_CC_EMAIL . $secretary_email;
        } else {
            $this->logger->error( 'Cup entry email: confirmation email missing or invalid, From/CC headers omitted', array( 'club_id' => $club_id ) );
        }

        $template                     = 'cup-entry';
        $template_args['cup_entries'] = $cup_entries;
        $this->send_entry_form( $club->get_id(), $template_args, $club_entry, $email_from, $template, $email_subject, $headers );
    }

    /**
     * Notifies eligible recipients that tournament entry is open.
     *
     * @param int $tournament_id Tournament identifier to send entry-open notifications for.
     *
     * @return int Number of notifications sent.
     *
     * @throws Throwable If tournament entry notification dispatch fails.
     */
    public function notify_tournament_entry_open( int $tournament_id ): int {
        return $this->notify_tournament_entry( $tournament_id );
    }

    /**
     * Sends tournament entry notifications to eligible players and optionally clubs.
     *
     * The notification type controls recipient selection, club notifications, fee charge confirmation, and reminder timing; missing finance charges are logged and do not stop processing.
     *
     * @param int    $tournament_id Tournament identifier used to load tournament details and recipient lists.
     * @param string $type Notification type to send; supported values are 'open' and 'reminder'.
     *
     * @return int Number of notification emails sent.
     *
     * @throws Tournament_Not_Found_Exception If the tournament cannot be found.
     * @throws Invalid_Argument_Exception | Throwable If the tournament confirmation email is missing or the notification type is unsupported.
     */
    private function notify_tournament_entry( int $tournament_id, string $type = 'open' ): int {
        $tournament = $this->tournament_repository->find_by_id( $tournament_id );
        if ( ! $tournament ) {
            throw new Tournament_Not_Found_Exception( esc_html( Competition_Message_Lookup::tournament_not_found( $tournament_id ) ) );
        }
        $from_email = $this->option_service->get_confirmation_email( 'tournament' );
        if ( ! $from_email ) {
            throw new Invalid_Argument_Exception( esc_html( Competition_Message_Lookup::secretary_email_not_found( 'tournament' ) ) );
        }
        $url              = rtrim( $this->option_service->get_site_url(), '/' ) . '/entry-form/' . Seo_Slug::encode( $tournament->name ) . '-tournament/';
        $competition_name = $tournament->name . ' ' . __( 'Tournament', 'racketmanager' );

        switch ( $type ) {
            case 'open':
                $entered      = false;
                $notify_clubs = true;
                $confirm_fees = true;
                $subject      = __( 'Entry Open', 'racketmanager' );
                $remaining    = null;
                break;
            case 'reminder':
                $entered      = true;
                $notify_clubs = false;
                $confirm_fees = false;
                $subject      = __( 'Entry Reminder', 'racketmanager' );
                $remaining    = $this->get_remaining_days( $tournament->date_closing );
                break;
            default:
                throw new Invalid_Argument_Exception( esc_html( Competition_Message_Lookup::invalid_notification_type( $type ) ) );
        }
        $limit   = 2;
        $players = $this->tournament_repository->find_previous_tournament_players_with_optin( $tournament_id, $limit, $entered );

        $tournament_secretary = __( 'Tournament Secretary', 'racketmanager' ) . ' <' . $from_email . '>';

        $headers           = array();
        $messages_sent     = 0;
        $headers[]         = RACKETMANAGER_FROM_EMAIL . $tournament_secretary;
        $headers[]         = RACKETMANAGER_CC_EMAIL . $tournament_secretary;
        $organisation_name = $this->option_service->get_site_name();
        $account_link      = '<a href="' . $this->option_service->get_site_url() . '/member-account/" style="text-decoration: none; color: #006800;">' . __( 'link', 'racketmanager' ) . '</a>';
        $email_subject     = $this->option_service->get_site_name() . ' - ' . ucwords( $competition_name ) . ' ' . $subject;
        foreach ( $players as $player ) {
            $email_to      = $player->fullname . ' <' . $player->email . '>';
            $action_url    = $url;
            $email_message = $this->view_renderer->render_to_string(
                'email/tournament-entry-open',
                array(
                    'email_subject'    => $email_subject,
                    'from_email'       => $from_email,
                    'action_url'       => $action_url,
                    'organisation'     => $organisation_name,
                    'tournament'       => $tournament,
                    'tournament_dates' => $this->present_tournament_dates( $tournament ),
                    'addressee'        => $player->fullname,
                    'days_remaining'   => $remaining,
                    'type'             => $type,
                    'account_link'     => $account_link,
                )
            );
            $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
            ++$messages_sent;
        }
        if ( $notify_clubs ) {
            $base_subject = $email_subject;
            $clubs        = $this->club_service->get_clubs_with_details();
            foreach ( $clubs as $club ) {
                $email_subject = $base_subject . ' - ' . $club->name;
                $email_to      = $club->match_secretary->display_name . ' <' . $club->match_secretary->email . '>';
                $action_url    = $url . Seo_Slug::encode( $club->shortcode ) . '/';
                $email_message = $this->view_renderer->render_to_string(
                    'email/tournament-entry-open',
                    array(
                        'email_subject'    => $email_subject,
                        'from_email'       => $from_email,
                        'action_url'       => $action_url,
                        'organisation'     => $organisation_name,
                        'tournament'       => $tournament,
                        'tournament_dates' => $this->present_tournament_dates( $tournament ),
                        'addressee'        => $club->match_secretary->display_name,
                        'type'             => 'club',
                    )
                );
                $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
                ++$messages_sent;
            }
        }
        if ( $confirm_fees ) {
            $key = $tournament->competition_id . '_' . $tournament->season;
            try {
                $this->finance_service->set_charge_used( $key );
            } catch ( Charge_Not_Found_Exception $e ) {
                error_log( $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }

        return $messages_sent;
    }

    /**
     * Builds display-ready tournament date values.
     *
     * Prefers tournament, entry, and withdrawal window values when available; otherwise falls back to date getters or legacy date properties and applies placeholder defaults for missing values.
     *
     * @param Tournament $tournament Tournament to read date and window values from.
     *
     * @return Tournament_Date_DTO Display-ready tournament date values.
     *
     * @throws Throwable If retrieving, formatting, or mapping tournament date values fails.
     */
    private function present_tournament_dates( Tournament $tournament ): Tournament_Date_DTO {
        $tournament_window = $tournament->get_tournament_window();
        $entry_window      = $tournament->get_entry_window();
        $withdrawal_window = $tournament->get_withdrawal_window();

        $end_date        = method_exists( $tournament, 'get_end_date' ) ? $tournament->get_end_date() : ( $tournament->date_end ?? ( $tournament->date ?? null ) );
        $closing_date    = method_exists( $tournament, 'get_closing_date' ) ? $tournament->get_closing_date() : ( $tournament->date_closing ?? null );
        $withdrawal_date = method_exists( $tournament, 'get_withdrawal_date' ) ? $tournament->get_withdrawal_date() : ( $tournament->date_withdrawal ?? null );
        $open_date       = method_exists( $tournament, 'get_open_date' ) ? $tournament->get_open_date() : ( $tournament->date_open ?? null );
        $start_date      = method_exists( $tournament, 'get_start_date' ) ? $tournament->get_start_date() : ( $tournament->date_start ?? null );

        $end_display = $tournament_window ? $this->format_tournament_date( $tournament_window->get_end_string(), 'TBC' ) : $this->format_tournament_date( $end_date, 'TBC' );

        return new Tournament_Date_DTO(
            date_display: $end_display,
            date_closing_display: $entry_window ? $this->format_tournament_date( $entry_window->get_end_string(), 'N/A' ) : $this->format_tournament_date( $closing_date, 'N/A' ),
            date_withdrawal_display: $withdrawal_window ? $this->format_tournament_date( $withdrawal_window->get_end_string(), 'N/A' ) : $this->format_tournament_date( $withdrawal_date, 'N/A' ),
            date_open_display: $entry_window ? $this->format_tournament_date( $entry_window->get_start_string(), 'N/A' ) : $this->format_tournament_date( $open_date, 'N/A' ),
            date_start_display: $tournament_window ? $this->format_tournament_date( $tournament_window->get_start_string(), 'N/A' ) : $this->format_tournament_date( $start_date, 'N/A' ),
            date_end_display: $end_display
        );
    }

    /**
     * Formats a tournament date using the configured date format.
     *
     * @param string|null $date Date value to format, or null to use the fallback.
     * @param string      $fallback Value returned when the date is empty, invalid, or cannot be formatted.
     *
     * @return string Formatted tournament date or the fallback value.
     */
    private function format_tournament_date( ?string $date, string $fallback ): string {
        if ( empty( $date ) || '0000-00-00' === $date ) {
            return $fallback;
        }

        $format    = $this->option_service->get_date_format();
        $formatted = mysql2date( $format, $date );
        if ( false === $formatted || '' === $formatted ) {
            return $fallback;
        }

        return (string) $formatted;
    }

    /**
     * Sends reminder notifications for an open tournament entry period.
     *
     * @param int $tournament_id Tournament identifier for which to send entry reminder notifications.
     *
     * @return int Number of reminder notifications sent.
     *
     * @throws Throwable If preparing or sending tournament entry notifications fails.
     */
    public function notify_tournament_entry_open_reminder( int $tournament_id ): int {
        return $this->notify_tournament_entry( $tournament_id, 'reminder' );
    }

    /**
     * Processes a tournament entry request for a player.
     *
     * Validates tournament status, season, contact details, club membership, event eligibility, doubles partners, and post-closing entry restrictions before applying the requested entry changes.
     *
     * @param Tournament_Entry_Request_DTO $request Entry request containing tournament, player, season, contact, club, and event selection data.
     *
     * @return Tournament_Entry_Response_DTO Successful entry response.
     * @throws Validation_Failed_Exception When validation or processing fails.
     *
     * @throws Throwable If an uncaught service, repository, validator, eligibility, fixture, or persistence operation fails.
     */
    public function request_tournament_entry( Tournament_Entry_Request_DTO $request ): Tournament_Entry_Response_DTO {
        $player_id  = $request->player_id;
        $season     = $request->season;
        $validator  = $this->create_tournament_entry_validator();
        $tournament = $this->tournament_repository->find_by_id( $request->tournament_id );
        if ( ! $tournament ) {
            $validator->set_errors( 'event', Competition_Message_Lookup::tournament_not_found( $request->tournament_id ) );
        } else {
            $validator = $validator->tournament_open( $tournament, new Wp_Current_User() );
            if ( (string) $season !== (string) $tournament->season ) {
                $validator->set_errors( 'season', __( 'Season does not match this tournament', 'racketmanager' ) );
            }
            if ( ! empty( $tournament->competition_id ) ) {
                try {
                    $competition = $this->competition_service->get_by_id( (int) $tournament->competition_id );
                    if ( null === $tournament->get_competition() ) {
                        $tournament->set_competition( $competition );
                    }
                    $seasons = $competition->seasons ?? ( method_exists( $competition, 'get_seasons' ) ? $competition->get_seasons() : null );
                    if ( is_object( $seasons ) && method_exists( $seasons, 'all' ) ) {
                        $seasons = $seasons->all();
                    }
                    $validator = $validator->season_set( $season, $seasons );
                } catch ( Competition_Not_Found_Exception ) {
                    $validator->set_errors( 'event', Competition_Message_Lookup::competition_not_found( $tournament->competition_id ) );
                }
            }
            $player = null;
            try {
                $player = $this->player_service->get_player( $player_id );
            } catch ( Player_Not_Found_Exception $e ) {
                $validator->set_errors( 'contactno', $e->getMessage(), 404 );
            }
            if ( ! current_user_can( 'manage_racketmanager' ) ) {
                $validator = $validator->telephone( $request->phone );
            }
            $validator = $validator->email( $request->email, $player_id );
            $validator = $validator->btm( '' === $request->lta_number ? null : (int) $request->lta_number, $player_id );
            $club      = null;
            if ( ! empty( $request->club_id ) ) {
                try {
                    $club = $this->club_service->get_club( $request->club_id );
                } catch ( Club_Not_Found_Exception $e ) {
                    $validator->set_errors( 'clubId', $e->getMessage(), 404 );
                }
            } else {
                $validator = $validator->club_membership( null );
            }

            $allowed_event_ids    = [];
            $disallowed_event_ids = [];
            $end_date_str         = ! empty( $tournament->date_end ) ? $tournament->date_end : ( ! empty( $tournament->date_start ) ? (string) $tournament->date_start : '' );
            $tournament_end_year  = (int) substr( $end_date_str, 0, 4 );
            if ( $player ) {
                try {
                    $tournament_events = $this->tournament_service->get_events_for_tournament( $tournament->get_id() );

                    foreach ( $tournament_events as $t_event ) {
                        // Same availability rule as the entry form and unavailable-event validation.
                        $is_allowed = $tournament->is_event_allowed( $t_event, true, $tournament_events );

                        if ( $this->is_player_eligible_for_event( $player, $t_event, $tournament_end_year ) ) {
                            if ( $is_allowed ) {
                                $allowed_event_ids[] = (int) $t_event->get_id();
                            } else {
                                $disallowed_event_ids[] = (int) $t_event->get_id();
                            }
                        }
                    }

                    if ( ! empty( $disallowed_event_ids ) ) {
                        $existing_disallowed = $this->league_team_repository->find_player_teams_by_player_for_events(
                            $player_id,
                            $disallowed_event_ids,
                            (int) $tournament->season
                        );
                        if ( ! empty( $existing_disallowed ) ) {
                            $validator->set_errors(
                                'event',
                                __( 'You have an existing entry in an event that is no longer available for this tournament. Please contact the organiser.', 'racketmanager' )
                            );
                        }
                    }
                } catch ( Throwable ) {
                    $validator->set_errors( 'event', Competition_Message_Lookup::tournament_not_found( $request->tournament_id ) );
                }
            }

            $is_withdrawal_closed = ! empty( $tournament->is_withdrawal ) || ! empty( $tournament->is_started ) || ! empty( $tournament->is_complete );
            $is_post_closing      = ! empty( $tournament->is_closed ) || $is_withdrawal_closed;
            $is_admin_allowed     = $is_post_closing && current_user_can( 'manage_racketmanager' ) && ! $is_withdrawal_closed;
            $is_restricted        = $is_post_closing && ! $is_admin_allowed;

            $submitted_entries = $request->entries;
            if ( $is_post_closing && empty( $submitted_entries ) && ! empty( $allowed_event_ids ) ) {
                $submitted_entries = $this->build_entries_from_existing_teams( $allowed_event_ids, $player_id, (int) $season );
            }

            $validator         = $validator->events_entry( $submitted_entries, $tournament->num_entries, $allowed_event_ids );
            $validated_entries = [];
            foreach ( $validator->validated_events as $event_id => $entry ) {
                try {
                    $event = $this->competition_service->get_event_by_id( (int) $event_id );
                } catch ( Event_Not_Found_Exception ) {
                    $validator = $validator->event();
                    continue;
                }
                $league_id = $this->event_query_service->get_primary_league_id( $event );
                if ( empty( $league_id ) || $league_id <= 0 ) {
                    $validator->set_errors( 'event', __( 'No league configured for event', 'racketmanager' ) );
                    continue;
                }
                $entry->league_id = $league_id;
                $player_team      = $this->league_team_repository->player_already_entered_league( $player_id, $league_id, (int) $season );

                if ( empty( $player_team ) && $is_restricted ) {
                    $validator->set_errors( 'event-' . $event_id, __( 'Tournament entries are now closed', 'racketmanager' ) );
                    continue;
                }

                if ( substr( $event->type, 1, 1 ) === 'D' ) {
                    $entry->is_doubles = true;
                    $err_field         = 'partner-' . $event_id;
                    if ( empty( $entry->partner_id ) && $is_post_closing && ! empty( $player_team->team_id ) ) {
                        $entry->partner_id = $this->get_existing_partner_id( (int) $player_team->team_id, (int) $player_id ) ?? 0;
                    }
                    if ( empty( $entry->partner_id ) ) {
                        $validator->set_errors( $err_field, __( 'Partner not selected', 'racketmanager' ) );
                    } else {
                        try {
                            $partner      = $this->player_service->get_player( $entry->partner_id );
                            $partner_team = $this->league_team_repository->player_already_entered_league( $partner->get_id(), $league_id, (int) $season );
                            if ( ! empty( $partner_team ) && ( empty( $player_team->team_id ) || $player_team->team_id !== $partner_team->team_id ) ) {
                                $validator->set_errors( $err_field, __( 'Partner is in another team in this event', 'racketmanager' ) );
                            } else {
                                $validator      = $validator->partner_eligibility( $partner, $event, $tournament_end_year, $err_field );
                                $entry->partner = $partner;
                                if ( empty( $partner_team ) ) {
                                    if ( $player_team ) {
                                        $entry->new_partner = true;
                                    }
                                } else {
                                    $entry->new_partner = false;
                                }

                                if ( ! empty( $entry->new_partner ) && $is_post_closing ) {
                                    if ( $is_restricted ) {
                                        $validator->set_errors( $err_field, __( 'Partner changes are not permitted after entries close', 'racketmanager' ) );
                                    } elseif ( ! empty( $player_team->team_id ) ) {
                                        $team_fixtures = $this->fixture_repository->find_by_league_and_team( $league_id, (string) $season, (string) $player_team->team_id );
                                        if ( $this->has_played_fixtures( $team_fixtures ) ) {
                                            $validator->set_errors( $err_field, __( 'Partner cannot be changed because match play has already started', 'racketmanager' ) );
                                        }
                                    }
                                }
                            }
                        } catch ( Player_Not_Found_Exception $e ) {
                            $validator->set_errors( $err_field, $e->getMessage(), 404 );
                        }
                    }
                } else {
                    $entry->is_doubles = false;
                }
                $entry->event_type                    = $event->get_type();
                $entry->event_name                    = $event->get_name();
                $entry->team_id                       = $player_team->team_id ?? null;
                $entry->league_team_id                = $player_team->league_team_id ?? null;
                $validated_entries[ (int) $event_id ] = $entry;
            }
            if ( $is_restricted && empty( $validator->error ) ) {
                $omitted_event_ids = array_values( array_diff( $allowed_event_ids, array_map( 'intval', array_keys( $validated_entries ) ) ) );
                if ( ! empty( $omitted_event_ids ) ) {
                    $existing_omitted = $this->league_team_repository->find_player_teams_by_player_for_events( $player_id, $omitted_event_ids, (int) $tournament->season );
                    if ( ! empty( $existing_omitted ) ) {
                        $validator->set_errors( 'event', __( 'Existing entries cannot be withdrawn after entries close', 'racketmanager' ) );
                    }
                }
            }
            $validator = $validator->entry_acceptance( $request->acceptance );
            if ( empty( $validator->error ) ) {
                $validated_event_ids               = array_keys( $validated_entries );
                $tournament_entry                  = new stdClass();
                $tournament_entry->missed_events   = array_values( array_diff( $allowed_event_ids, $validated_event_ids ) );
                $tournament_entry->entries         = $validated_entries;
                $tournament_entry->player_id       = $player_id;
                $tournament_entry->club_id         = $request->club_id;
                $tournament_entry->btm             = $request->lta_number;
                $tournament_entry->contactno       = $request->phone;
                $tournament_entry->contactemail    = $request->email;
                $tournament_entry->comments        = $request->comments;
                $tournament_entry->paid            = $request->paid_amt;
                $tournament_entry->total_cost      = $request->total_cost;
                $tournament_entry->competition_fee = $request->competition_fee;

                return $this->tournament_entry_valid( $tournament, $player, $club, $tournament_entry );
            }
        }

        throw $this->create_validation_exception_from_validator( $validator, __( 'Invalid tournament entry', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
    }

    /**
     * Creates a validator for tournament entry input.
     *
     * @return Tournament_Entry_Input_Validator Configured tournament entry input validator.
     */
    private function create_tournament_entry_validator(): Tournament_Entry_Input_Validator {
        return new Tournament_Entry_Input_Validator(
            player_repository: $this->player_repository,
        );
    }

    /**
     * Determines whether a player is eligible for an event in the specified tournament end year.
     *
     * @param object $player Player to evaluate for eligibility.
     * @param object $event Event to evaluate against.
     * @param int    $tournament_end_year Tournament end year used by the eligibility policy.
     *
     * @return bool True when the player is eligible for the event; otherwise false.
     *
     * @throws Throwable If the eligibility policy check fails.
     */
    public function is_player_eligible_for_event( object $player, object $event, int $tournament_end_year ): bool {
        return Event_Eligibility_Policy::check( $player, $event, $tournament_end_year )->is_eligible();
    }

    /**
     * Builds default tournament entry data from the player's existing league teams.
     *
     * Skips events that cannot be found, are not linked to a primary league, or have no existing team for the player in the given season; for doubles events, it also attempts to resolve the player's existing partner from the team.
     *
     * @param array $event_ids Event identifiers to inspect.
     * @param int   $player_id Player identifier used to find existing league teams.
     * @param int   $season Season identifier used to scope the league team lookup.
     *
     * @return array<int, stdClass> Entry data keyed by event identifier.
     *
     * @throws Throwable If event lookup dependencies, league lookup, team lookup, or partner resolution fail, except when an event is not found.
     */
    private function build_entries_from_existing_teams( array $event_ids, int $player_id, int $season ): array {
        $entries = array();
        foreach ( $event_ids as $event_id ) {
            try {
                $event = $this->competition_service->get_event_by_id( (int) $event_id );
            } catch ( Event_Not_Found_Exception ) {
                continue;
            }
            $league_id = $this->event_query_service->get_primary_league_id( $event );
            if ( empty( $league_id ) || $league_id <= 0 ) {
                continue;
            }
            $team = $this->league_team_repository->player_already_entered_league( $player_id, $league_id, $season );
            if ( empty( $team ) ) {
                continue;
            }
            $entry               = new stdClass();
            $entry->fee          = 0.0;
            $entry->partner_name = '';
            $entry->partner_id   = 0;
            if ( substr( $event->type, 1, 1 ) === 'D' && ! empty( $team->team_id ) ) {
                $entry->partner_id = $this->get_existing_partner_id( (int) $team->team_id, $player_id ) ?? 0;
            }
            $entries[ (int) $event_id ] = $entry;
        }

        return $entries;
    }

    /**
     * Finds the existing partner player identifier for a team.
     *
     * @param int $team_id Team identifier to inspect.
     * @param int $player_id Player identifier to exclude from the partner search.
     *
     * @return int|null Partner player identifier when another player exists on the team, or null when the team is not found or no partner exists.
     *
     * @throws Throwable If the team lookup or player identifier retrieval fails.
     */
    private function get_existing_partner_id( int $team_id, int $player_id ): ?int {
        $team = $this->team_repository->find_by_id( $team_id );
        if ( ! $team ) {
            return null;
        }
        foreach ( $team->get_player_ids() as $team_player_id ) {
            if ( (int) $team_player_id !== $player_id ) {
                return (int) $team_player_id;
            }
        }

        return null;
    }

    /**
     * Determines whether any fixture has recorded play data.
     *
     * A fixture counts as played when it has a winner, non-zero status, result entry date, or recorded home or away points.
     *
     * @param Fixture[] $fixtures Fixtures to inspect.
     *
     * @return bool True when at least one fixture appears to have been played; otherwise false.
     */
    private function has_played_fixtures( array $fixtures ): bool {
        return Played_Fixtures_Policy::any_played( $fixtures );
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber

    /**
     * Validates and processes a player's tournament entry submission.
     *
     * Creates or reuses teams, adds new league-team entries, withdraws missed events, updates contact details, calculates invoice entries, and records removed doubles partners where applicable.
     *
     * @param Tournament $tournament Tournament being entered.
     * @param Player     $player Player submitting the entry.
     * @param Club|null  $club Optional club associated with the entry.
     * @param stdClass   $tournament_entry Submitted entry data, including selected entries, contact details, and missed events.
     *
     * @return Tournament_Entry_Response_DTO Entry response DTO on success.
     * @throws Validation_Failed_Exception When validation or team creation fails.
     *
     * @throws Throwable If an uncaught repository, service, team creation, persistence, fee retrieval, event lookup, or partner reconciliation operation fails.
     */
    private function tournament_entry_valid( Tournament $tournament, Player $player, ?Club $club, stdClass $tournament_entry ): Tournament_Entry_Response_DTO {
        $updates          = false;
        $player_id        = $player->get_id();
        $tournament_id    = $tournament->get_id();
        $removed_partners = array();

        $prepared_entries = array();
        foreach ( $tournament_entry->entries as $entry ) {
            if ( empty( $entry->league_id ) || (int) $entry->league_id <= 0 ) {
                throw new Validation_Failed_Exception( array( 'entry_error' => __( 'No league configured for event', 'racketmanager' ) ), null, 500 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }
            $entry_details         = array();
            $delete_league_team_id = null;
            $old_partner_id        = null;

            if ( empty( $entry->team_id ) ) {
                $team_id        = null;
                $existing_entry = false;
            } else {
                $team_id        = $entry->team_id;
                $existing_entry = true;
            }

            if ( $entry->is_doubles ) {
                $partner_id               = $entry->partner->get_id();
                $entry_details['partner'] = $entry->partner->get_fullname();
                if ( $existing_entry ) {
                    if ( $entry->new_partner ) {
                        $existing_entry        = false;
                        $delete_league_team_id = $entry->league_team_id;
                        $old_partner_id        = $this->get_existing_partner_id( (int) $entry->team_id, $player_id );
                        // check if the new team exists.
                        $team_id = $this->team_repository->find_team_by_players( array( $player_id, $partner_id ) );
                    }
                } else {
                    // check if the team exists.
                    $team_id = $this->team_repository->find_team_by_players( array( $player_id, $partner_id ) );
                }
            } elseif ( ! $existing_entry ) {
                // check if the team exists.
                $team_id = $this->team_repository->find_team_by_players( array( $player_id ) );
            }

            $entry_details['event_name'] = $entry->event_name;

            $prepared_entries[] = (object) array(
                'entry'                 => $entry,
                'team_id'               => $team_id,
                'existing_entry'        => $existing_entry,
                'delete_league_team_id' => $delete_league_team_id,
                'old_partner_id'        => $old_partner_id,
                'entry_details'         => $entry_details,
                'locked_fixtures'       => array(),
            );
        }

        $tournament_events = $this->tournament_service->get_events_for_tournament( $tournament_id );

        $tournament_entries = array();
        try {
            $result = $this->transactions->run(
                function () use ( &$updates, &$removed_partners, &$tournament_entries, $tournament_entry, $tournament_id, $player_id, $player, $club, $tournament, $tournament_events, $prepared_entries ): array {
                    foreach ( $prepared_entries as $item ) {
                        if ( $item->delete_league_team_id ) {
                            $item->locked_fixtures = $this->assert_no_fixtures_played_for_swap( (int) $item->entry->league_id, (string) $tournament->season, (int) $item->entry->team_id );
                        }
                        if ( ! $item->existing_entry && empty( $item->team_id ) ) {
                            $players       = $item->entry->is_doubles ? array( $player, $item->entry->partner ) : array( $player );
                            $item->team_id = $this->add_team_with_players( $players, $item->entry->event_type );
                            if ( empty( $item->team_id ) ) {
                                throw new Validation_Failed_Exception( array( 'entry_error' => __( 'Unable to create team for entry', 'racketmanager' ) ), null, 500 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
                            }
                        }
                    }
                    try {
                        $this->player_service->handle_tournament_entry_personal_information( $player_id, '' === (string) $tournament_entry->btm ? null : (int) $tournament_entry->btm, $tournament_entry->contactno, $tournament_entry->contactemail );
                    } catch ( Exception $e ) {
                        error_log( $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    }
                    $deferred_events = array();
                    if ( ! empty( $tournament_entry->missed_events ) ) {
                        $entries_to_withdraw = $this->league_team_repository->find_player_teams_by_player_for_events( $player_id, $tournament_entry->missed_events, (int) $tournament->season );
                        foreach ( $entries_to_withdraw as $entry_to_withdraw ) {
                            $partner_id = null;
                            $event_name = null;
                            foreach ( $tournament_events as $t_event ) {
                                $league_id = $this->event_query_service->get_primary_league_id( $t_event );
                                if ( (int) $league_id === (int) $entry_to_withdraw->get_league_id() ) {
                                    $event_name = $t_event->get_name();
                                    if ( substr( $t_event->get_type(), 1, 1 ) === 'D' ) {
                                        $partner_id = $this->get_existing_partner_id( $entry_to_withdraw->get_team_id(), $player_id );
                                    }
                                    break;
                                }
                            }

                            $entry_to_withdraw->set_entered_state( Team_Profile::WITHDRAWN );
                            $saved_team_id = $this->league_team_repository->save( $entry_to_withdraw );
                            if ( false !== $saved_team_id ) {
                                $updates = true;
                                if ( ! empty( $partner_id ) && $partner_id !== $player_id && ! empty( $event_name ) ) {
                                    $removed_partners[ $partner_id ][] = $event_name;
                                }
                            }
                        }
                    }

                    $fees               = $this->tournament_service->get_fees( $tournament_id );
                    $tournament_entries = array();
                    $invoice_entries    = array();

                    foreach ( $prepared_entries as $item ) {
                        $entry                 = $item->entry;
                        $team_id               = $item->team_id;
                        $existing_entry        = $item->existing_entry;
                        $delete_league_team_id = $item->delete_league_team_id;
                        $old_partner_id        = $item->old_partner_id;
                        $entry_details         = $item->entry_details;

                        if ( $delete_league_team_id ) {
                            $deleted = $this->league_team_repository->delete( $delete_league_team_id );
                            /** @var Fixture[] $fixtures_to_move */
                            $fixtures_to_move = $deleted ? $item->locked_fixtures : array();
                            foreach ( $fixtures_to_move as $fixture ) {
                                $old_team = (string) $entry->team_id;
                                $home     = (string) $fixture->home_team === $old_team ? (string) $team_id : (string) $fixture->home_team;
                                $away     = (string) $fixture->away_team === $old_team ? (string) $team_id : (string) $fixture->away_team;
                                if ( ! $this->fixture_repository->update_teams( (int) $fixture->get_id(), $home, $away ) ) {
                                    throw new Validation_Failed_Exception( array( 'entry_error' => __( 'Unable to update fixtures for partner change', 'racketmanager' ) ), null, 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
                                }
                            }
                            if ( $deleted && ! empty( $old_partner_id ) && $old_partner_id !== $player_id && ! empty( $entry->event_name ) ) {
                                $removed_partners[ $old_partner_id ][] = $entry->event_name;
                            }
                        }

                        if ( ! $existing_entry ) {
                            if ( empty( $entry->league_id ) || (int) $entry->league_id <= 0 ) {
                                throw new Validation_Failed_Exception( array( 'entry_error' => __( 'No league configured for event', 'racketmanager' ) ), null, 500 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
                            }
                            // add team to league team table.
                            $league_team = League_Team_Factory::from_array(
                                array(
                                    'team_id'   => $team_id,
                                    'league_id' => (int) $entry->league_id,
                                    'season'    => (string) $tournament->season,
                                    'captain'   => $player_id,
                                    'profile'   => Team_Profile::ACTIVE->value,
                                )
                            );
                            $this->league_team_repository->save( $league_team );
                            $updates = true;
                        }

                        $tournament_entries[] = $entry_details;

                        $invoice_event        = new stdClass();
                        $invoice_event->name  = $entry->event_name;
                        $invoice_event->type  = $entry->event_type;
                        $invoice_event->count = 1;
                        $invoice_event->fee   = $fees->event;
                        $invoice_entries[]    = $invoice_event;
                    }
                    $fees = $this->tournament_service->get_fees( $tournament_id );
                    if ( ! empty( $removed_partners ) ) {
                        $tournament_events = $this->tournament_service->get_events_for_tournament( $tournament_id );
                        foreach ( $removed_partners as $removed_partner_id => $event_names ) {
                            $deferred_events = array_merge( $deferred_events, $this->reconcile_removed_partner( (int) $removed_partner_id, (int) $player_id, array_values( array_unique( $event_names ) ), $tournament, $tournament_events, true ) );
                        }
                    }

                    $paid_total      = $this->finance_service->get_tournament_paid_total_for_player( $player_id, $tournament_id );
                    $invoice_details = new Tournament_Invoice_Details_DTO( $player_id, $player->get_fullname(), $invoice_entries, $fees->event, $fees->competition, $paid_total );
                    $fee_due         = $invoice_details->total;
                    $deferred_events = array_merge( $deferred_events, $this->set_tournament_entry( $tournament_id, $player_id, $club?->get_id(), $fee_due, true ) );
                    if ( empty( $fee_due ) ) {
                        $this->finance_service->cancel_player_invoices_after_cancelling_intents( $player_id, $tournament );
                        return array(
                            'status' => 0,
                            'events' => $deferred_events,
                        );
                    }
                    if ( $fee_due > 0 ) {
                        $entry_status = get_current_user_id() === $player_id ? 1 : 4;
                    } else {
                        $entry_status = 2;
                    }
                    $this->finance_service->cancel_player_invoices_after_cancelling_intents( $player_id, $tournament );
                    $this->finance_service->add_player_invoice_for_tournament( $tournament, $invoice_details );
                    return array(
                        'status' => $entry_status,
                        'events' => $deferred_events,
                    );
                }
            );
            $status = $result['status'];
        } catch ( Tournament_Withdrawal_Failed_Exception $e ) {
            throw new Validation_Failed_Exception( array( 'entry_error' => esc_html( $e->getMessage() ) ), esc_html( $e->getMessage() ), 500 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        foreach ( $result['events'] as $deferred_event ) {
            $this->event_dispatcher->dispatch( $deferred_event );
        }

        if ( $updates ) {
            $player->set_opt_in( '1' );
            $this->player_service->save_opt_in( (int) $player->id, '1' );
            $tournament_name                     = $tournament->get_name();
            $email_to                            = $player->display_name . ' <' . $player->email . '>';
            $email_from                          = $this->option_service->get_confirmation_email( 'tournament' );
            $email_subject                       = $this->option_service->get_site_name() . ' - ' . $tournament_name . ' ' . __( 'Tournament Entry', 'racketmanager' );
            $action_url                          = rtrim( $this->option_service->get_site_url(), '/' ) . '/entry-form/' . Seo_Slug::encode( $tournament->name ) . '-tournament/';
            $tournament_link                     = '<a href="' . $this->option_service->get_site_url() . '/tournament/' . Seo_Slug::encode( $tournament->name ) . '/">' . $tournament_name . '</a>';
            $headers                             = array();
            $secretary_email                     = __( 'Tournament Secretary', 'racketmanager' ) . ' <' . $email_from . '>';
            $headers[]                           = RACKETMANAGER_FROM_EMAIL . $secretary_email;
            $headers[]                           = RACKETMANAGER_CC_EMAIL . $secretary_email;
            $template                            = 'tournament-entry';
            $template_args['tournament_name']    = $tournament_name;
            $template_args['tournament_link']    = $tournament_link;
            $template_args['action_url']         = $action_url;
            $template_args['tournament_entries'] = $tournament_entries;
            $template_args['organisation']       = $this->option_service->get_site_name();
            $template_args['season']             = $tournament->get_season();
            $template_args['contactno']          = $player->get_contactno();
            $template_args['contactemail']       = $player->get_email();
            $template_args['player']             = $player;
            $template_args['club']               = $club ? $club->get_name() : __( 'No club', 'racketmanager' );
            $template_args['comments']           = $tournament_entry->comments;
            $template_args['contact_email']      = $email_from;
            $this->queue_entry_form_email( $template, $template_args, $email_to, $email_subject, $headers );
        } else {
            $status = 3;
        }
        $return_link      = null;
        $payment_required = false;
        switch ( $status ) {
            case 1:
                $msg              = __( 'Tournament entered and payment outstanding', 'racketmanager' );
                $return_link      = '/entry-form/' . Seo_Slug::encode( $tournament->name ) . '-tournament/payment/';
                $payment_required = true;
                $message_type     = 'success';
                break;
            case 2:
                $msg          = __( 'Tournament entry complete and refund outstanding', 'racketmanager' );
                $message_type = 'warning';
                break;
            case 3:
                $msg          = __( 'No updates to tournament entry', 'racketmanager' );
                $message_type = 'info';
                break;
            case 4:
                $msg          = __( 'Tournament entered and payment outstanding for player', 'racketmanager' );
                $message_type = 'success';
                break;
            default:
                $msg          = __( 'Tournament entry complete', 'racketmanager' );
                $message_type = 'success';
                break;
        }

        return new Tournament_Entry_Response_DTO( $status, $msg, $message_type, $return_link, $payment_required );
    }
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber

    /**
     * Rechecks, inside the write transaction, that the team being swapped has not played any fixtures.
     *
     * @param int    $league_id League identifier.
     * @param string $season Season.
     * @param int    $team_id Team being replaced.
     *
     * @return Fixture[] Locked unplayed fixtures.
     * @throws Validation_Failed_Exception When match play has started, so the transaction rolls back.
     */
    private function assert_no_fixtures_played_for_swap( int $league_id, string $season, int $team_id ): array {
        try {
            $team_fixtures = $this->team_fixture_lock->lock_team_fixtures( $league_id, $season, $team_id );
        } catch ( Throwable ) {
            throw new Validation_Failed_Exception( array( 'entry_error' => __( 'Unable to verify team fixtures for partner change', 'racketmanager' ) ), null, 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        if ( $this->has_played_fixtures( $team_fixtures ) ) {
            throw new Validation_Failed_Exception( array( 'entry_error' => __( 'Partner cannot be changed because match play has already started', 'racketmanager' ) ), null, 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return $team_fixtures;
    }

    /**
     * Creates a player-based team from the given players.
     *
     * Generates the team title from player full names and persists the team with its player associations atomically.
     *
     * @param array<int, Player> $players Players to add to the new team.
     * @param string             $type Team type to assign.
     *
     * @return int|false The persisted team identifier, or false if saving fails.
     *
     * @throws Throwable If player data access, team creation, or persistence fails.
     */
    public function add_team_with_players( array $players, string $type ): int|false {
        // 1. Generate name (First Last / First Last)
        $names      = [];
        $player_ids = [];
        foreach ( $players as $player ) {
            $names[]      = $player->get_fullname();
            $player_ids[] = $player->get_id();
        }
        $team = Team_Factory::from_array(
            array(
                'title'     => implode( ' / ', $names ),
                'type'      => $type,
                'team_type' => 'P',
            )
        );

        // 2. Persist the team and its players atomically
        return $this->team_repository->save_with_players( $team, $player_ids );
    }

    /**
     * Reconciles a removed doubles partner's tournament entry, invoices, and removal notification.
     *
     * Updates or withdraws the partner's tournament entry based on remaining events, recalculates fees against amounts already paid, replaces or cancels existing invoices when needed, and dispatches or returns a partner-removed event with any refund amount.
     *
     * @param int                $partner_id Partner player identifier to reconcile.
     * @param int                $player_id Player identifier from whose team the partner was removed.
     * @param array<int, string> $event_names Names of the events affected by the partner removal.
     * @param Tournament         $tournament Tournament containing the affected events and entries.
     * @param array<int, object> $events Event objects to inspect for the partner's remaining teams.
     * @param bool               $throw_on_failure Whether to throw an exception on persistence failure and defer event dispatching.
     *
     * @return array<int, object> Domain events to dispatch when deferred, or empty array when dispatched immediately.
     *
     * @throws Tournament_Withdrawal_Failed_Exception | Throwable If partner entry or invoice persistence, team lookup, fee retrieval, payment totals, invoice operations, player lookup, money creation, or event dispatching fails.
     */
    private function reconcile_removed_partner( int $partner_id, int $player_id, array $event_names, Tournament $tournament, array $events, bool $throw_on_failure = false ): array {
        $remaining_events = $this->filter_events_partner_still_entered( $events, $partner_id, $tournament->get_season() );
        $fees             = $this->calculate_partner_fees( $partner_id, $tournament->get_id(), $remaining_events );
        $prior_invoices   = $this->get_active_player_invoices( $partner_id, $tournament );
        $partner_entry    = $this->get_tournament_entry_by_tournament_and_player( $tournament->get_id(), $partner_id );
        $pending_events   = array();
        if ( $partner_entry ) {
            $entry_events = $this->update_partner_entry( $partner_entry, $remaining_events, $fees->new_fee, $throw_on_failure );
            if ( null === $entry_events ) {
                return array();
            }
            $pending_events = $entry_events;
        }

        $refund_amount = 0.0;
        if ( ! empty( $prior_invoices ) ) {
            $refund_amount = $this->reissue_partner_invoices( $partner_id, $tournament, $remaining_events, $fees, $throw_on_failure );
        }

        return $this->publish_partner_removed_event( $partner_id, $player_id, $event_names, $tournament, $remaining_events, $refund_amount, $partner_entry, $pending_events, $throw_on_failure );
    }

    /**
     * Filters events to those in which the partner still has a team.
     *
     * @param array<int, object> $events Event objects to inspect.
     * @param int                $partner_id Partner player identifier.
     * @param int                $season Season to check teams for.
     *
     * @return array<int, object> Events the partner is still entered in.
     *
     * @throws Throwable If the team lookup fails.
     */
    private function filter_events_partner_still_entered( array $events, int $partner_id, int $season ): array {
        $remaining_events = array();
        foreach ( $events as $event ) {
            if ( ! empty( $this->get_player_teams_for_event( $event->get_id(), $partner_id, $season ) ) ) {
                $remaining_events[] = $event;
            }
        }
        return $remaining_events;
    }

    /**
     * Retrieves the teams a player belongs to for a league event in a season.
     *
     * @param int $event_id Event identifier to filter teams by.
     * @param int $player_id Player identifier to find teams for.
     * @param int $season Season identifier to filter teams by.
     *
     * @return array Teams associated with the player for the specified event and season.
     *
     * @throws Throwable If the team repository lookup fails.
     */
    public function get_player_teams_for_event( int $event_id, int $player_id, int $season ): array {
        return $this->league_team_repository->find_player_teams_by_player_for_events( $player_id, array( $event_id ), $season );
    }

    /**
     * Calculates the partner's recalculated fee figures for the remaining events.
     *
     * @param int                $partner_id Partner player identifier.
     * @param int                $tournament_id Tournament identifier.
     * @param array<int, object> $remaining_events Events the partner is still entered in.
     *
     * @return Partner_Fee_Breakdown Fee figures.
     *
     * @throws Throwable If fee retrieval or payment totals fail.
     */
    private function calculate_partner_fees( int $partner_id, int $tournament_id, array $remaining_events ): Partner_Fee_Breakdown {
        $fees            = $this->tournament_service->get_fees( $tournament_id );
        $event_fee       = (float) ( $fees->event ?? 0 );
        $competition_fee = empty( $remaining_events ) ? 0.0 : (float) ( $fees->competition ?? 0 );
        $new_fee         = round( ( $event_fee * count( $remaining_events ) ) + $competition_fee, 2 );
        $amount_paid     = $this->finance_service->get_tournament_paid_total_for_player( $partner_id, $tournament_id );
        $fee_due         = round( $new_fee - $amount_paid, 2 );

        return new Partner_Fee_Breakdown( $event_fee, $competition_fee, $new_fee, $amount_paid, $fee_due );
    }

    /**
     * Retrieves the partner's non-cancelled player invoices for the tournament.
     *
     * @param int        $partner_id Partner player identifier.
     * @param Tournament $tournament Tournament to find invoices for.
     *
     * @return array Active invoices.
     *
     * @throws Throwable If invoice lookup fails.
     */
    private function get_active_player_invoices( int $partner_id, Tournament $tournament ): array {
        $prior_invoices = $this->finance_service->get_invoices_by_criteria(
            array(
                'billable'    => $partner_id,
                'type'        => 'player',
                'competition' => $tournament->get_competition_id(),
                'season'      => $tournament->get_season(),
            )
        );
        return array_filter(
            $prior_invoices,
            static fn( $prior ): bool => ! ( $prior instanceof Invoice && $prior->is_cancelled() )
        );
    }

    /**
     * Retrieves a player's entry for a tournament.
     *
     * @param int $tournament_id Tournament identifier to search by.
     * @param int $player_id Player identifier to search by.
     *
     * @return Tournament_Entry|null The matching tournament entry, or null when no entry exists.
     *
     * @throws Throwable If the repository lookup fails.
     */
    public function get_tournament_entry_by_tournament_and_player( int $tournament_id, int $player_id ): Tournament_Entry|null {
        return $this->tournament_entry_repository->find_by_tournament_and_player( $tournament_id, $player_id );
    }

    /**
     * Withdraws or re-fees the partner's tournament entry and persists it.
     *
     * @param Tournament_Entry   $partner_entry Partner's tournament entry.
     * @param array<int, object> $remaining_events Events the partner is still entered in.
     * @param float              $new_fee Recalculated fee.
     * @param bool               $throw_on_failure Whether to throw on failure and defer event dispatching.
     *
     * @return array<int, object>|null Pending domain events, or null when saving failed without throwing.
     *
     * @throws Tournament_Withdrawal_Failed_Exception | Throwable If saving fails or event dispatching fails.
     */
    private function update_partner_entry( Tournament_Entry $partner_entry, array $remaining_events, float $new_fee, bool $throw_on_failure ): ?array {
        $pending_events = array();
        if ( empty( $remaining_events ) ) {
            $partner_entry->withdraw( $this->clock->now() );
        } else {
            $partner_entry->set_fee_money( Money::from_float( $new_fee, Currency::GBP ) );
        }
        $saved_entry_id = $this->tournament_entry_repository->save( $partner_entry );
        if ( false === $saved_entry_id ) {
            if ( $throw_on_failure ) {
                throw new Tournament_Withdrawal_Failed_Exception( esc_html__( 'Tournament partner withdrawal could not be saved', 'racketmanager' ) );
            }
            return null;
        }
        if ( $throw_on_failure ) {
            if ( $partner_entry->has_domain_events() ) {
                $pending_events = array_merge( $pending_events, $partner_entry->pull_domain_events() );
            }
        } else {
            $this->dispatch_events_for_entry( $partner_entry );
        }
        return $pending_events;
    }

    /**
     * Dispatch any uncommitted domain events recorded on a tournament entry.
     *
     * @param Tournament_Entry $tournament_entry Tournament entry aggregate.
     * @return void
     */
    private function dispatch_events_for_entry( Tournament_Entry $tournament_entry ): void {
        if ( ! $tournament_entry->has_domain_events() ) {
            return;
        }

        foreach ( $tournament_entry->pull_domain_events() as $event ) {
            $this->event_dispatcher->dispatch( $event );
        }
    }

    /**
     * Replaces or cancels the partner's existing invoices after a fee recalculation.
     *
     * @param int                   $partner_id Partner player identifier.
     * @param Tournament            $tournament Tournament the invoices belong to.
     * @param array<int, object>    $remaining_events Events the partner is still entered in.
     * @param Partner_Fee_Breakdown $fees Recalculated fee figures.
     * @param bool                  $throw_on_failure Whether to throw when the replacement invoice cannot be created.
     *
     * @return float Refund amount owed to the partner.
     *
     * @throws Tournament_Withdrawal_Failed_Exception | Throwable If invoice operations or player lookup fail.
     */
    private function reissue_partner_invoices( int $partner_id, Tournament $tournament, array $remaining_events, Partner_Fee_Breakdown $fees, bool $throw_on_failure ): float {
        $refund_amount = 0.0;
        if ( 0.0 !== $fees->fee_due ) {
            $invoice_details = new Tournament_Invoice_Details_DTO(
                $partner_id,
                $this->player_service->get_player( $partner_id )->get_fullname(),
                $remaining_events,
                $fees->event_fee,
                $fees->competition_fee,
                $fees->amount_paid
            );
            $replacement     = $this->finance_service->add_player_invoice_for_tournament( $tournament, $invoice_details );
            if ( $replacement instanceof Invoice && null !== $replacement->get_id() ) {
                $this->finance_service->cancel_player_invoices_after_cancelling_intents( $partner_id, $tournament, $replacement->get_id() );
                if ( $fees->fee_due < 0.0 ) {
                    $refund_amount = abs( $fees->fee_due );
                }
            } elseif ( $throw_on_failure ) {
                throw new Tournament_Withdrawal_Failed_Exception( esc_html__( 'Tournament partner invoice could not be created', 'racketmanager' ) );
            }
        } else {
            $this->finance_service->cancel_player_invoices_after_cancelling_intents( $partner_id, $tournament );
        }
        return $refund_amount;
    }

    /**
     * Builds the partner-removed event and either returns it with pending events or dispatches it.
     *
     * @param int                   $partner_id Partner player identifier.
     * @param int                   $player_id Player identifier from whose team the partner was removed.
     * @param array<int, string>    $event_names Names of the affected events.
     * @param Tournament            $tournament Tournament containing the events.
     * @param array<int, object>    $remaining_events Events the partner is still entered in.
     * @param float                 $refund_amount Refund amount owed to the partner.
     * @param Tournament_Entry|null $partner_entry Partner's tournament entry, if any.
     * @param array<int, object>    $pending_events Already pending domain events.
     * @param bool                  $throw_on_failure Whether to defer event dispatching.
     *
     * @return array<int, object> Pending events when deferred, or empty array when dispatched.
     *
     * @throws Throwable If event dispatching fails.
     */
    private function publish_partner_removed_event( int $partner_id, int $player_id, array $event_names, Tournament $tournament, array $remaining_events, float $refund_amount, ?Tournament_Entry $partner_entry, array $pending_events, bool $throw_on_failure ): array {
        $remaining_event_names = array_map( static fn( $event ): string => $event->get_name(), $remaining_events );
        $partner_removed_event = new Tournament_Partner_Removed_Event(
            tournament_id: $tournament->get_id(),
            player_id: $player_id,
            partner_id: $partner_id,
            event_names: $event_names,
            refund_amount: $refund_amount,
            remaining_events: $remaining_event_names,
            entry_id: $partner_entry?->get_id(),
            occurred_on: $this->clock->now(),
        );

        if ( $throw_on_failure ) {
            $pending_events[] = $partner_removed_event;
            return $pending_events;
        }

        $this->event_dispatcher->dispatch( $partner_removed_event );
        return array();
    }

    /**
     * Creates or updates a player's tournament entry.
     *
     * Persists the entry, normalises the optional payment amount to GBP money, confirms entries with an associated club, and dispatches entry domain events after a successful save.
     *
     * @param int                         $tournament_id Tournament identifier for the entry.
     * @param int                         $player_id Player identifier for the entry.
     * @param int|null                    $club_id Optional club identifier; when provided, the entry is treated as confirmed.
     * @param null|int|float|string|Money $payment_required Optional required payment amount, converted to GBP when not already a Money instance.
     * @param bool                        $defer_events When true, entry events are returned instead of dispatched.
     *
     * @return array<int, object> Deferred domain events (empty unless deferred).
     *
     * @throws Throwable If payment parsing, entry lookup, persistence, state transitions, or event dispatching fails.
     */
    private function set_tournament_entry( int $tournament_id, int $player_id, ?int $club_id = null, null|int|float|string|Money $payment_required = null, bool $defer_events = false ): array {
        $club_id   = $club_id ?: null;
        $fee_money = $this->to_fee_money( $payment_required );
        $entry     = $this->get_tournament_entry_by_tournament_and_player( $tournament_id, $player_id );
        $entry     = $entry
            ? $this->update_existing_entry( $entry, $fee_money, $club_id )
            : $this->create_new_entry( $tournament_id, $player_id, $fee_money, $club_id );
        return $entry ? $this->take_events_for_entry( $entry, $defer_events ) : array();
    }

    /**
     * Converts a payment value to a GBP Money instance.
     *
     * @param null|int|float|string|Money $payment Payment value to normalize, or null/empty string for no fee.
     *
     * @return Money|null Normalized Money instance, or null when no payment value is provided.
     *
     * @throws Throwable If creating a Money instance from the provided value fails.
     */
    private function to_fee_money( null|int|float|string|Money $payment ): ?Money {
        return match ( true ) {
            $payment instanceof Money          => $payment,
            null === $payment, '' === $payment => null,
            is_string( $payment )              => Money::from_string( $payment, Currency::GBP ),
            default                            => Money::from_float( (float) $payment, Currency::GBP ),
        };
    }

    /**
     * Updates and persists an existing tournament entry.
     *
     * Mutates the entry club, status, submission details, and acceptance state when a club is supplied for an unconfirmed entry.
     *
     * @param Tournament_Entry $entry Entry to update.
     * @param Money|null       $fee Optional entry fee to apply during submission.
     * @param int|null         $club_id Optional club identifier to assign to the entry.
     *
     * @return Tournament_Entry|null Updated entry when persistence succeeds, or null when it fails.
     *
     * @throws Throwable If retrieving the current time, submitting, accepting, or persisting the entry fails.
     */
    private function update_existing_entry( Tournament_Entry $entry, ?Money $fee, ?int $club_id ): ?Tournament_Entry {
        $now          = $this->clock->now();
        $needs_accept = null !== $club_id && ! $entry->is_confirmed();
        $entry->set_club_id( $club_id );
        $status = ( null === $club_id || $needs_accept ) ? Tournament_Entry::STATUS_PENDING : Tournament_Entry::STATUS_CONFIRMED;
        $entry->submit( $now, $fee, $club_id, $status );
        if ( $needs_accept ) {
            $entry->accept( $now, $club_id );
        }
        return $this->persist_entry( $entry ) ? $entry : null;
    }

    /**
     * Persists a tournament entry.
     *
     * Sets the entry identifier after a successful insert when the repository returns a new positive integer ID.
     *
     * @param Tournament_Entry $entry Tournament entry to persist.
     *
     * @return bool True when the entry is persisted successfully, false when the repository save fails.
     *
     * @throws Throwable If saving the entry or updating its identifier fails.
     */
    private function persist_entry( Tournament_Entry $entry ): bool {
        $saved_id = $this->tournament_entry_repository->save( $entry );
        if ( false === $saved_id ) {
            return false;
        }
        if ( empty( $entry->get_id() ) && is_int( $saved_id ) && $saved_id > 0 ) {
            $entry->set_id( $saved_id );
        }
        return true;
    }

    /**
     * Creates and submits a new tournament entry.
     *
     * Persists the entry before submission, and automatically accepts it when a club identifier is provided.
     *
     * @param int        $tournament_id Tournament identifier for the new entry.
     * @param int        $player_id Player identifier for the new entry.
     * @param Money|null $fee Optional entry fee to associate with the entry.
     * @param int|null   $club_id Optional club identifier; when provided, the entry is created as confirmed and accepted.
     *
     * @return Tournament_Entry|null The created tournament entry, or null if persistence fails.
     *
     * @throws Throwable If creating, persisting, submitting, accepting, or retrieving the current time fails.
     */
    private function create_new_entry( int $tournament_id, int $player_id, ?Money $fee, ?int $club_id ): ?Tournament_Entry {
        $status = null !== $club_id ? Tournament_Entry::STATUS_CONFIRMED : Tournament_Entry::STATUS_PENDING;
        $entry  = Tournament_Entry::create( $tournament_id, $player_id, $status, $fee, $club_id );
        if ( ! $this->persist_entry( $entry ) ) {
            return null;
        }
        $now = $this->clock->now();
        $entry->submit( $now );
        if ( null !== $club_id ) {
            $entry->accept( $now, $club_id );
        }
        return $entry;
    }

    /**
     * Dispatch now, or return for deferred dispatch, events recorded on an entry.
     *
     * @param Tournament_Entry $tournament_entry Tournament entry aggregate.
     * @param bool             $defer            Return events instead of dispatching.
     * @return array<int, object> Deferred events.
     */
    private function take_events_for_entry( Tournament_Entry $tournament_entry, bool $defer ): array {
        if ( $defer ) {
            return $tournament_entry->has_domain_events() ? $tournament_entry->pull_domain_events() : array();
        }
        $this->dispatch_events_for_entry( $tournament_entry );
        return array();
    }

    /**
     * Validate a requested tournament doubles partner selection.
     *
     * Checks that the tournament, event, and partner exist, that the event has a primary league configured,
     * and that the partner is not already entered on a different team in the same event league and season.
     *
     * @param Tournament_Partner_Request_DTO $partner_request Partner validation request data.
     * @param bool                           $is_modal Whether to format validation errors for modal fields.
     *
     * @return bool True when the partner selection is valid.
     * @throws Validation_Failed_Exception When the partner selection is invalid.
     * @throws Throwable When the partner selection is invalid.
     */
    public function validate_tournament_partner( Tournament_Partner_Request_DTO $partner_request, bool $is_modal = true ): bool {
        $event_id      = $partner_request->event_id;
        $tournament_id = $partner_request->tournament_id;
        $partner_id    = $partner_request->partner_id;
        $player_id     = $partner_request->player_id;
        $validator     = $this->create_tournament_entry_validator();
        $err_field     = $is_modal ? 'partner' : 'partner-' . $event_id;
        try {
            $tournament = $this->tournament_service->get_tournament( $tournament_id );
            $partner    = $this->player_service->get_player( $partner_id );
            $event      = $this->competition_service->get_event_by_id( $event_id );
        } catch ( Tournament_Not_Found_Exception | Player_Not_Found_Exception | Event_Not_Found_Exception $e ) {
            $validator->set_errors( $err_field, $e->getMessage(), 404 );
        }
        if ( empty( $validator->error ) ) {
            $league_id = $this->event_query_service->get_primary_league_id( $event );
            if ( empty( $league_id ) || $league_id <= 0 ) {
                $validator->set_errors( $err_field, __( 'No league configured for event', 'racketmanager' ) );
            } else {
                $season       = $tournament->get_season();
                $player_team  = $this->league_team_repository->player_already_entered_league( $player_id, $league_id, $season );
                $partner_team = $this->league_team_repository->player_already_entered_league( $partner->get_id(), $league_id, $season );
                if ( ! empty( $partner_team ) && ( $player_team->team_id ?? null ) !== $partner_team->team_id ) {
                    $validator->set_errors( $err_field, __( 'Partner is in another team in this event', 'racketmanager' ) );
                }
            }
        }
        if ( ! empty( $validator->error ) ) {
            throw $this->create_validation_exception_from_validator( $validator, __( 'Invalid partner selection', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        // Perform age check (Since we didn't return above, we know they are in the same team or no team)
        // if ( isset( $partner ) && $partner->age < $event->min_age) {
        // $validator->set_errors( $err_field, __( 'Partner does not meet the age requirement.', 'racketmanager' ) );
        // }.
        return true;
    }

    /**
     * Confirms a player's withdrawal from a tournament.
     *
     * Withdraws the player's tournament and event entries, reconciles affected doubles partners, cancels and adjusts invoices, and sends a withdrawal confirmation email.
     *
     * @param int|null $tournament_id Tournament identifier.
     * @param int|null $player_id Player identifier.
     *
     * @return float Negative refund amount when a paid withdrawal is processed, or 0.0 when no withdrawal is completed.
     *
     * @throws Throwable If an uncaught repository, service, template, or mail operation fails.
     */
    public function confirm_tournament_withdrawal( ?int $tournament_id, ?int $player_id ): float {
        try {
            $tournament = $this->tournament_service->get_tournament( $tournament_id );
            $player     = $this->player_service->get_player( $player_id );
        } catch ( Tournament_Not_Found_Exception | Player_Not_Found_Exception ) {
            return 0.0;
        }
        $transaction_result = $this->transactions->run(
            function () use ( $tournament, $player, $tournament_id, $player_id ): array {
                $amount_refund    = 0.0;
                $updates          = false;
                $pending_events   = array();
                $tournament_entry = $this->get_tournament_entry_by_tournament_and_player( $tournament_id, $player_id );
                if ( $tournament_entry ) {
                    $tournament_entry->withdraw( $this->clock->now() );
                    $saved_id = $this->tournament_entry_repository->save( $tournament_entry );
                    if ( false === $saved_id ) {
                        throw new Tournament_Withdrawal_Failed_Exception( esc_html__( 'Tournament withdrawal could not be saved', 'racketmanager' ) );
                    }
                    if ( $tournament_entry->has_domain_events() ) {
                        $pending_events = array_merge( $pending_events, $tournament_entry->pull_domain_events() );
                    }
                }
                $events           = $this->tournament_service->get_events_for_tournament( $tournament_id );
                $removed_partners = array();
                foreach ( $events as $event ) {
                    $entries_to_withdraw = $this->get_player_teams_for_event( $event->get_id(), $player->get_id(), $tournament->get_season() );
                    foreach ( $entries_to_withdraw as $entry_to_withdraw ) {
                        $partner_id = null;
                        if ( substr( $event->get_type(), 1, 1 ) === 'D' ) {
                            $partner_id = $this->get_existing_partner_id( $entry_to_withdraw->get_team_id(), $player_id );
                        }
                        $entry_to_withdraw->set_entered_state( Team_Profile::WITHDRAWN );
                        $saved_team_id = $this->league_team_repository->save( $entry_to_withdraw );
                        if ( false === $saved_team_id ) {
                            throw new Tournament_Withdrawal_Failed_Exception( esc_html__( 'Tournament withdrawal could not be saved', 'racketmanager' ) );
                        }
                        if ( ! empty( $partner_id ) && $partner_id !== $player_id ) {
                            $removed_partners[ $partner_id ][] = $event->get_name();
                        }
                        $updates = true;
                    }
                }
                if ( ! $updates ) {
                    return array(
                        'amount_refund' => $amount_refund,
                        'events'        => $pending_events,
                    );
                }

                foreach ( $removed_partners as $partner_id => $event_names ) {
                    $partner_events = $this->reconcile_removed_partner(
                        (int) $partner_id,
                        (int) $player_id,
                        array_values( array_unique( $event_names ) ),
                        $tournament,
                        $events,
                        true
                    );
                    $pending_events = array_merge( $pending_events, $partner_events );
                }
                $amount_paid = $this->finance_service->get_tournament_paid_total_for_player( $player_id, $tournament_id );
                if ( $amount_paid ) {
                    $invoice_details = new Tournament_Invoice_Details_DTO( $player_id, $player->get_fullname(), array(), 0, 0, $amount_paid );
                    $refund_invoice  = $this->finance_service->add_player_invoice_for_tournament( $tournament, $invoice_details );
                    if ( ! $refund_invoice instanceof Invoice || null === $refund_invoice->get_id() ) {
                        throw new Tournament_Withdrawal_Failed_Exception( esc_html__( 'Refund invoice could not be created', 'racketmanager' ) );
                    }
                    $amount_refund = 0 - $amount_paid;
                    $this->finance_service->cancel_player_invoices_after_cancelling_intents( $player_id, $tournament, $refund_invoice->get_id() );
                } else {
                    $this->finance_service->cancel_player_invoices_after_cancelling_intents( $player_id, $tournament );
                }
                return array(
                    'amount_refund' => $amount_refund,
                    'events'        => $pending_events,
                );
            }
        );

        foreach ( $transaction_result['events'] as $event ) {
            $this->event_dispatcher->dispatch( $event );
        }
        $email_to                          = $player->display_name . ' <' . $player->email . '>';
        $email_from                        = $this->option_service->get_confirmation_email( 'tournament' );
        $email_subject                     = $this->option_service->get_site_name() . ' - ' . $tournament->name . ' ' . __( 'Tournament Withdrawal', 'racketmanager' );
        $action_url                        = rtrim( $this->option_service->get_site_url(), '/' ) . '/entry-form/' . Seo_Slug::encode( $tournament->name ) . '-tournament/';
        $t_link                            = '/tournament/' . Seo_Slug::encode( $tournament->name ) . '/';
        $tournament_link                   = '<a href="' . $this->option_service->get_site_url() . $t_link . '">' . $tournament->name . '</a>';
        $headers                           = array();
        $secretary_email                   = __( 'Tournament Secretary', 'racketmanager' ) . ' <' . $email_from . '>';
        $headers[]                         = RACKETMANAGER_FROM_EMAIL . $secretary_email;
        $headers[]                         = RACKETMANAGER_CC_EMAIL . $secretary_email;
        $template                          = 'tournament-withdrawal';
        $template_args['tournament']       = $tournament;
        $template_args['tournament_dates'] = $this->present_tournament_dates( $tournament );
        $template_args['tournament_name']  = $tournament->name;
        $template_args['tournament_link']  = $tournament_link;
        $template_args['action_url']       = $action_url;
        $template_args['organisation']     = $this->option_service->get_site_name();
        $template_args['player']           = $player;
        $template_args['contact_email']    = $email_from;
        $email_message                     = $this->view_renderer->render_to_string( 'email/' . $template, $template_args );
        $this->mailer->send( $email_to, $email_subject, $email_message, $headers );

        return (float) $transaction_result['amount_refund'];
    }
}
