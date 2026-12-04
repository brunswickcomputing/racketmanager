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
use Racketmanager\Application\Club\Club_Message_Lookup;
use Racketmanager\Application\Competition\Competition_Message_Lookup;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\DTO\Team\Team_Entry_DTO;
use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Entry_Request_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Entry_Response_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Invoice_Details_DTO;
use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Partner_Request_DTO;
use Racketmanager\Domain\Enums\Team_Profile;
use Racketmanager\Domain\Competition\League_Team_Factory;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Domain\Team\Team_Factory;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\DTO\Tournament\Tournament_Date_DTO;
use Racketmanager\Domain\Event\Event_Eligibility_Policy;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Tournament\Currency;
use Racketmanager\Domain\Tournament\Tournament_Entry;
use Racketmanager\Domain\Value_Objects\Money;
use Racketmanager\Domain\Tournament\Tournament_Entry_Factory;
use Racketmanager\Exceptions\Charge_Not_Found_Exception;
use Racketmanager\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Exceptions\Clubs_Not_Found_Exception;
use Racketmanager\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Exceptions\League_Not_Found_Exception;
use Racketmanager\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Exceptions\Player_Update_Exception;
use Racketmanager\Exceptions\Team_Not_Found_Exception;
use Racketmanager\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\RacketManager;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Application\Common\Event_Type_Lookup;
use Racketmanager\Application\Common\Match_Day_Lookup;
use Racketmanager\Application\Competition\Validators\Competition_Entry_Input_Validator;
use Racketmanager\Application\Tournament\Validators\Tournament_Entry_Input_Validator;
use stdClass;
use Throwable;
use WP_Error;

/**
 * Class to implement the Competition Entry Management Service
 */
class Competition_Entry_Service implements Competition_Entry_Service_Interface {
    private Club_Repository_Interface $club_repository;
    private Club_Service $club_service;
    private Competition_Service $competition_service;
    private League_Repository_Interface $league_repository;
    private League_Team_Repository_Interface $league_team_repository;
    private Player_Service $player_service;
    private RacketManager $racketmanager;
    private Team_Repository_Interface $team_repository;
    private Tournament_Entry_Repository_Interface $tournament_entry_repository;
    private Tournament_Repository_Interface $tournament_repository;
    private Finance_Service $finance_service;
    private Notify_Service $notify_service;
    private Tournament_Service $tournament_service;
    private Mailer_Interface $mailer;
    private Option_Service $option_service;
    private Event_Query_Service $event_query_service;
    private ?Player_Repository_Interface $player_repository;
    private ?Event_Repository_Interface $event_repository;
    private ?Domain_Event_Dispatcher_Interface $event_dispatcher;

    /**
     * Constructor
     *
     * @param RacketManager                          $plugin_instance             Plugin instance.
     * @param Club_Repository_Interface              $club_repository             Club repository.
     * @param League_Repository_Interface            $league_repository           League repository.
     * @param League_Team_Repository_Interface       $league_team_repository      League team repository.
     * @param Team_Repository_Interface              $team_repository             Team repository.
     * @param Tournament_Repository_Interface        $tournament_repository       Tournament repository.
     * @param Tournament_Entry_Repository_Interface  $tournament_entry_repository Tournament entry repository.
     * @param Club_Service                           $club_service                Club service.
     * @param Competition_Service                    $competition_service         Competition service.
     * @param Finance_Service                        $finance_service             Finance service.
     * @param Player_Service                         $player_service              Player service.
     * @param Tournament_Service                     $tournament_service          Tournament service.
     * @param Notify_Service                         $notify_service              Notify service.
     * @param Event_Query_Service                    $event_query_service         Event query service.
     * @param Mailer_Interface                       $mailer                      Mailer.
     * @param Option_Service                         $option_service              Option service.
     * @param Player_Repository_Interface|null       $player_repository           Player repository.
     * @param Event_Repository_Interface|null        $event_repository            Event repository.
     * @param Domain_Event_Dispatcher_Interface|null $event_dispatcher            Domain event dispatcher.
     */
    public function __construct(
        RacketManager $plugin_instance,
        Club_Repository_Interface $club_repository,
        League_Repository_Interface $league_repository,
        League_Team_Repository_Interface $league_team_repository,
        Team_Repository_Interface $team_repository,
        Tournament_Repository_Interface $tournament_repository,
        Tournament_Entry_Repository_Interface $tournament_entry_repository,
        Club_Service $club_service,
        Competition_Service $competition_service,
        Finance_Service $finance_service,
        Player_Service $player_service,
        Tournament_Service $tournament_service,
        Notify_Service $notify_service,
        Event_Query_Service $event_query_service,
        Mailer_Interface $mailer,
        Option_Service $option_service,
        ?Player_Repository_Interface $player_repository = null,
        ?Event_Repository_Interface $event_repository = null,
        ?Domain_Event_Dispatcher_Interface $event_dispatcher = null
    ) {
        $this->racketmanager               = $plugin_instance;
        $this->club_repository             = $club_repository;
        $this->club_service                = $club_service;
        $this->competition_service         = $competition_service;
        $this->league_repository           = $league_repository;
        $this->league_team_repository      = $league_team_repository;
        $this->tournament_repository       = $tournament_repository;
        $this->tournament_entry_repository = $tournament_entry_repository;
        $this->team_repository             = $team_repository;
        $this->finance_service             = $finance_service;
        $this->player_service              = $player_service;
        $this->tournament_service          = $tournament_service;
        $this->notify_service              = $notify_service;
        $this->event_query_service         = $event_query_service;
        $this->mailer                      = $mailer;
        $this->option_service              = $option_service;
        $this->player_repository           = $player_repository;
        $this->event_repository            = $event_repository;
        $this->event_dispatcher            = $event_dispatcher;
    }

    /**
     * Map structured validator errors into a WP_Error instance at the service boundary.
     *
     * @param object $validator
     * @param string $default_message
     * @return WP_Error
     */
    private function create_wp_error_from_validator( object $validator, string $default_message ): WP_Error {
        $wp_error = new WP_Error();
        $fields   = method_exists( $validator, 'get_error_fields' ) ? $validator->get_error_fields() : ( $validator->err_flds ?? [] );
        $messages = method_exists( $validator, 'get_error_messages' ) ? $validator->get_error_messages() : ( $validator->err_msgs ?? [] );
        $statuses = method_exists( $validator, 'get_error_statuses' ) ? $validator->get_error_statuses() : ( $validator->err_statuses ?? [] );
        $status   = method_exists( $validator, 'get_status' ) ? $validator->get_status() : ( $validator->status ?? 400 );

        foreach ( $fields as $index => $field ) {
            if ( in_array( $field, $wp_error->get_error_codes(), true ) ) {
                continue;
            }
            $field_status = $statuses[ $index ] ?? 400;
            $wp_error->add(
                $field,
                $messages[ $index ] ?? __( $default_message, 'racketmanager' ),
                [ 'status' => $field_status ]
            );
        }

        if ( empty( $fields ) ) {
            $message = method_exists( $validator, 'get_message' ) ? $validator->get_message() : ( $validator->msg ?? null );
            $wp_error->add(
                'validation_error',
                $message ?: __( $default_message, 'racketmanager' ),
                [ 'status' => $status ]
            );
        }

        return $wp_error;
    }

    private function create_competition_entry_validator(): Competition_Entry_Input_Validator {
        return new Competition_Entry_Input_Validator(
            club_repository: $this->club_repository,
            team_repository: $this->team_repository,
            player_repository: $this->player_repository,
            event_repository: $this->event_repository,
        );
    }

    private function create_tournament_entry_validator(): Tournament_Entry_Input_Validator {
        return new Tournament_Entry_Input_Validator(
            player_repository: $this->player_repository,
        );
    }

    /**
     * Format a date string using the site date format (entry-open email semantics).
     *
     * Empty and any '0000-00-00' prefixed dates, or a failed mysql2date(), yield ''.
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
     * Format a tournament date for display (tournament email semantics).
     *
     * Uses the plugin date format (default 'Y-m-d'); only an empty value or the exact '0000-00-00'
     * is treated as unset, and an empty/failed mysql2date() result yields the fallback.
     */
    private function format_tournament_date( ?string $date, string $fallback ): string {
        if ( empty( $date ) || '0000-00-00' === $date ) {
            return $fallback;
        }

        $format    = ( $this->racketmanager->date_format ?? 'Y-m-d' );
        $formatted = mysql2date( $format, $date );
        if ( false === $formatted || '' === $formatted ) {
            return $fallback;
        }

        return (string) $formatted;
    }

    /**
     * Presentation-ready season dates for the competition-entry-open email.
     *
     * Also exposes them on $season_dtls (date_*_display) for theme overrides reading the season object.
     *
     * @return string[] closing, start and end date display strings.
     */
    private function present_entry_open_dates( object $season_dtls ): array {
        $season_dtls->date_closing_display = $this->format_date( isset( $season_dtls->date_closing ) ? (string) $season_dtls->date_closing : null );
        $season_dtls->date_start_display   = $this->format_date( isset( $season_dtls->date_start ) ? (string) $season_dtls->date_start : null );
        $season_dtls->date_end_display     = $this->format_date( isset( $season_dtls->date_end ) ? (string) $season_dtls->date_end : null );

        return [ $season_dtls->date_closing_display, $season_dtls->date_start_display, $season_dtls->date_end_display ];
    }

    /**
     * Notify team entry open
     *
     * @param int|null $competition_id
     * @param int|null $season season name.
     *
     * @return object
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
            $url              = $this->racketmanager->site_url . '/entry-form/' . Seo_Slug::encode( $competition->name ) . '/' . $season . '/';
            $competition_name = $competition->name . ' ' . $season;
            $clubs            = $this->club_repository->find_all( array( 'type' => false ) );
            $headers          = array();
            $from_email       = $this->option_service->get_confirmation_email( $competition->get_type() );
            if ( $from_email ) {
                $headers[]         = RACKETMANAGER_FROM_EMAIL . ucfirst( $competition->get_type() ) . 'Secretary <' . $from_email . '>';
                $headers[]         = RACKETMANAGER_CC_EMAIL . ucfirst( $competition->get_type() ) . 'Secretary <' . $from_email . '>';
                $organisation_name = $this->racketmanager->site_name;
                $messages_sent     = 0;

                [ $date_closing_display, $date_start_display, $date_end_display ] = $this->present_entry_open_dates( $season_dtls );

                foreach ( $clubs as $club ) {
                    $match_secretary = $this->player_service->get_match_secretary_details( $club->id );
                    $email_subject   = $this->racketmanager->site_name . ' - ' . ucwords( $competition_name ) . ' ' . __( 'Entry Open', 'racketmanager' ) . ' - ' . $club->name;
                    $email_to        = $match_secretary->display_name . ' <' . $match_secretary->email . '>';
                    $action_url      = $url . Seo_Slug::encode( $club->shortcode ) . '/';
                    $email_message   = $this->racketmanager->shortcodes->load_template(
                        'competition-entry-open',
                        array(
                            'email_subject'        => $email_subject,
                            'from_email'           => $from_email,
                            'action_url'           => $action_url,
                            'site_url'             => $this->racketmanager->site_url ?? '',
                            'organisation'         => $organisation_name,
                            'is_championship'      => $is_championship,
                            'competition'          => $competition_name,
                            'addressee'            => $match_secretary->display_name,
                            'season_dtls'          => $season_dtls,
                            'date_closing_display' => $date_closing_display,
                            'date_start_display'   => $date_start_display,
                            'date_end_display'     => $date_end_display,
                        ),
                        'email'
                    );
                    $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
                    ++$messages_sent;
                }
                if ( $messages_sent ) {
                    /* translation: %d number of messages sent */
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
     * Get the venue name for the competition
     *
     * @param int|null $club_id
     *
     * @return string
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
     * Remind clubs that a competition with team entry is closing soon
     *
     * @param int|null $competition_id
     * @param int|null $season
     *
     * @return object
     */
    public function notify_team_entry_reminder( ?int $competition_id, ?int $season ): object {
        $competition = $this->competition_service->get_by_id( $competition_id );
        $clubs       = $this->get_clubs_pending_entry( $competition_id, $season );
        if ( empty( $clubs ) ) {
            throw new Clubs_Not_Found_Exception( __( 'No clubs with outstanding entries', 'racketmanager' ) );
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
        $url              = $this->racketmanager->site_url . '/entry-form/' . Seo_Slug::encode( $competition->get_name() ) . '/' . $season . '/';
        $competition_name = $competition->get_name() . ' ' . $season;
        $headers          = array();
        $from_email       = $this->option_service->get_confirmation_email( $competition->get_type() );
        if ( $from_email ) {
            $headers[]         = RACKETMANAGER_FROM_EMAIL . ucfirst( $competition->get_type() ) . 'Secretary <' . $from_email . '>';
            $headers[]         = RACKETMANAGER_CC_EMAIL . ucfirst( $competition->get_type() ) . 'Secretary <' . $from_email . '>';
            $organisation_name = $this->racketmanager->site_name;

            [ $date_closing_display, $date_start_display, $date_end_display ] = $this->present_entry_open_dates( $season_dtls );

            foreach ( $clubs as $club ) {
                $match_secretary = $this->player_service->get_match_secretary_details( $club->id );
                $email_subject   = $this->racketmanager->site_name . ' - ' . ucwords( $competition_name ) . ' ' . __( 'Entries Closing Soon', 'racketmanager' ) . ' - ' . $club->name;
                $email_to        = $match_secretary->display_name . ' <' . $match_secretary->email . '>';
                $action_url      = $url . Seo_Slug::encode( $club->shortcode ) . '/';
                $email_message   = $this->racketmanager->shortcodes->load_template(
                    'competition-entry-open',
                    array(
                        'email_subject'        => $email_subject,
                        'from_email'           => $from_email,
                        'action_url'           => $action_url,
                        'site_url'             => $this->racketmanager->site_url ?? '',
                        'organisation'         => $organisation_name,
                        'is_championship'      => $is_championship,
                        'competition'          => $competition_name,
                        'addressee'            => $match_secretary->display_name,
                        'season_dtls'          => $season_dtls,
                        'days_remaining'       => $days_remaining,
                        'date_closing_display' => $date_closing_display,
                        'date_start_display'   => $date_start_display,
                        'date_end_display'     => $date_end_display,
                    ),
                    'email'
                );
                $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
                ++$messages_sent;
            }
            /* translation: %d number of messages sent */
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
     * Get clubs missing from a specific competition.
     */
    public function get_clubs_pending_entry( ?int $competition_id, ?int $season ): array {
        $competition = $this->competition_service->get_by_id( $competition_id );
        $this->competition_service->is_season_valid_for_competition( $competition, $season );

        return $this->club_repository->find_clubs_not_entered( $competition->get_id(), (string) ( $season ) );
    }

    private function get_remaining_days( string $date ): int {
        $date_closing   = date_create( $date );
        $now            = date_create();
        $remaining_time = date_diff( $now, $date_closing );

        return $remaining_time->days;
    }

    /**
     * Request league entry for a club
     *
     * @param $request
     *
     * @return bool|WP_Error
     */
    public function request_league_entry( $request ): bool|WP_Error {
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
            $competition->set_current_season( $request->season );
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

                // Check withdrawn teams for hierarchy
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
                    $expected_type = Event_Type_Lookup::team_type_for_event( (string) $event->get_type() );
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
                            foreach ( $weekend_teams as $wknd_team ) {
                                if ( $wknd_team['team_number'] < $max_weekday_num ) {
                                    $validator = $validator->weekend_match( $wknd_team['field_ref'] );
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
            $club_entry->withdrawn_teams  = $filtered_withdrawn_teams;
            $club_entry->competition      = $competition;

            return $this->league_entry_valid( $request->club_id, $club_entry );
        }

        return $this->create_wp_error_from_validator( $validator, 'Invalid league entry' );
    }

    /**
     * Parse team number from team title
     *
     * @param string $team_title
     *
     * @return int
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
     * Get start times from settings
     *
     * @param ArrayAccess|array $settings
     *
     * @return array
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
     * Handle valid league entries
     *
     * @param int    $club_id
     * @param object $club_entry
     *
     * @return bool
     *
     * @throws Club_Not_Found_Exception When club is not found.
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
                    $team    = $this->club_service->create_team( $club_id, $event_entry->type );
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
                    error_log( __( 'Unable to update contact details', 'racketmanager' ) . ': ' . $e->getMessage() );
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

        $email_from      = $this->option_service->get_confirmation_email( 'league' );
        $email_subject   = $this->racketmanager->site_name . ' - ' . ucfirst( $club_entry->competition->name ) . ' ' . $club_entry->season . ' League Entry - ' . $club->get_shortcode();
        $headers         = array();
        $secretary_email = __( 'League Secretary', 'racketmanager' ) . ' <' . $email_from . '>';
        $headers[]       = RACKETMANAGER_FROM_EMAIL . $secretary_email;
        $headers[]       = RACKETMANAGER_CC_EMAIL . $secretary_email;

        $template                       = 'league-entry';
        $template_args['event_entries'] = $event_entries;
        $this->send_entry_form( $club->get_id(), $template_args, $club_entry, $email_from, $template, $email_subject, $headers );

        return true;
    }

    /**
     * Withdraw teams from an event
     *
     * @param int    $club_id
     * @param string $season
     * @param int    $event_id
     * @param array  $teams
     *
     * @return int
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
     * Send the entry form
     * *
     *
     * @param int    $club_id
     * @param array  $template_args
     * @param object $club_entry
     * @param string $email_from
     * @param string $template
     * @param string $email_subject
     * @param array  $headers
     *
     * @return void
     */
    public function send_entry_form( int $club_id, array $template_args, object $club_entry, string $email_from, string $template, string $email_subject, array $headers ): void {
        $club = $this->club_repository->find_by_id( $club_id );
        if ( ! $club ) {
            throw new Club_Not_Found_Exception( Club_Message_Lookup::club_not_found( $club_id ) );
        }
        $match_secretary = $this->player_service->get_match_secretary_details( $club_id );
        $email_to        = $match_secretary->display_name . ' <' . $match_secretary->email . '> ';

        $template_args['organisation']     = $this->racketmanager->site_name;
        $template_args['season']           = $club_entry->season;
        $template_args['competition_name'] = $club_entry->competition->name;
        $template_args['club']             = $club_entry->club_name;
        $template_args['contact_email']    = $email_from;
        $template_args['comments']         = $club_entry->comments;
        $this->notify_service->email_entry_form( $template, $template_args, $email_to, $email_subject, $headers );
    }

    /**
     * Request cup entry for a club
     *
     * @param $request
     *
     * @return bool|WP_Error
     */
    public function request_cup_entry( $request ): bool|WP_Error {
        $validator   = $this->create_competition_entry_validator();
        $club_entry  = new stdClass();
        $competition = null;
        try {
            $competition = $this->competition_service->get_by_id( $request->competition_id );
        } catch ( Competition_Not_Found_Exception $e ) {
            $validator->mark_error( $e->getMessage() );
        }
        if ( empty( $validator->error ) ) {
            $validator         = $validator->season_set( $request->season, $competition->get_seasons() );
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
                $expected_type = Event_Type_Lookup::team_type_for_event( (string) $event->get_type() );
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

        return $this->create_wp_error_from_validator( $validator, 'Invalid cup entry' );
    }

    /**
     * Handle valid cup entry for a club
     *
     * @param int    $club_id club id.
     * @param object $club_entry club cup entry object.
     */
    public function cup_entry_valid( int $club_id, object $club_entry ): void {
        $club = $this->club_repository->find_by_id( $club_id );
        if ( ! $club ) {
            throw new Club_Not_Found_Exception( Club_Message_Lookup::club_not_found( $club_id ) );
        }
        $club_entry->club_name = $club->get_name();

        foreach ( $club_entry->events as $event_entry ) {
            $event_id     = $event_entry->id;
            $team         = $event_entry->team;
            $team_id      = $team->id;
            $league_teams = $this->league_team_repository->find_by_event_id( $event_id, '' === (string) $club_entry->season ? null : (int) $club_entry->season, $team_id );
            if ( ! $league_teams && ( empty( $team->league_id ) || (int) $team->league_id <= 0 ) ) {
                throw new League_Not_Found_Exception( Competition_Message_Lookup::league_not_found_for_event( (int) $event_id ) );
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
                $league_team             = League_Team_Factory::from_object( $league_team );
                $this->league_team_repository->save( $league_team );
            }
            try {
                $this->player_service->update_contact_details( $team->captain_id, $team->telephone, $team->email );
            } catch ( Exception $e ) {
                error_log( __( 'Unable to update contact details', 'racketmanager' ) . ': ' . $e->getMessage() );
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
        $email_from      = $this->option_service->get_confirmation_email( 'cup' );
        $email_subject   = $this->racketmanager->site_name . ' - ' . ucfirst( $club_entry->competition->name ) . ' ' . $club_entry->season . ' ' . __( 'Entry', 'racketmanager' ) . ' - ' . $club->get_shortcode();
        $headers         = array();
        $secretary_email = __( 'Cup Secretary', 'racketmanager' ) . ' <' . $email_from . '>';
        $headers[]       = RACKETMANAGER_FROM_EMAIL . $secretary_email;
        $headers[]       = RACKETMANAGER_CC_EMAIL . $secretary_email;

        $template                     = 'cup-entry';
        $template_args['cup_entries'] = $cup_entries;
        $this->send_entry_form( $club->get_id(), $template_args, $club_entry, $email_from, $template, $email_subject, $headers );
    }

    public function notify_tournament_entry_open( int $tournament_id ): int {
        return $this->notify_tournament_entry( $tournament_id );
    }

    private function notify_tournament_entry( int $tournament_id, string $type = 'open' ): int {
        $tournament = $this->tournament_repository->find_by_id( $tournament_id );
        if ( ! $tournament ) {
            throw new Tournament_Not_Found_Exception( Competition_Message_Lookup::tournament_not_found( $tournament_id ) );
        }
        $from_email = $this->option_service->get_confirmation_email( 'tournament' );
        if ( ! $from_email ) {
            throw new Invalid_Argument_Exception( Competition_Message_Lookup::secretary_email_not_found( 'tournament' ) );
        }
        $url              = rtrim( $this->racketmanager->site_url, '/' ) . '/entry-form/' . Seo_Slug::encode( $tournament->name ) . '-tournament/';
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
                throw new Invalid_Argument_Exception( Competition_Message_Lookup::invalid_notification_type( $type ) );
        }
        $limit   = 2;
        $players = $this->tournament_repository->find_previous_tournament_players_with_optin( $tournament_id, $limit, $entered );

        $tournament_secretary = __( 'Tournament Secretary', 'racketmanager' ) . ' <' . $from_email . '>';

        $headers           = array();
        $messages_sent     = 0;
        $headers[]         = RACKETMANAGER_FROM_EMAIL . $tournament_secretary;
        $headers[]         = RACKETMANAGER_CC_EMAIL . $tournament_secretary;
        $organisation_name = $this->racketmanager->site_name;
        $account_link      = '<a href="' . $this->racketmanager->site_url . '/member-account/" style="text-decoration: none; color: #006800;">' . __( 'link', 'racketmanager' ) . '</a>';
        $email_subject     = $this->racketmanager->site_name . ' - ' . ucwords( $competition_name ) . ' ' . $subject;
        foreach ( $players as $player ) {
            $email_to      = $player->fullname . ' <' . $player->email . '>';
            $action_url    = $url;
            $email_message = $this->racketmanager->shortcodes->load_template(
                'tournament-entry-open',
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
                ),
                'email'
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
                $email_message = $this->racketmanager->shortcodes->load_template(
                    'tournament-entry-open',
                    array(
                        'email_subject'    => $email_subject,
                        'from_email'       => $from_email,
                        'action_url'       => $action_url,
                        'organisation'     => $organisation_name,
                        'tournament'       => $tournament,
                        'tournament_dates' => $this->present_tournament_dates( $tournament ),
                        'addressee'        => $club->match_secretary->display_name,
                        'type'             => 'club',
                    ),
                    'email'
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
                error_log( $e->getMessage() );
            }
        }

        return $messages_sent;
    }

    public function notify_tournament_entry_open_reminder( int $tournament_id ): int {
        return $this->notify_tournament_entry( $tournament_id, 'reminder' );
    }

    public function request_tournament_entry( Tournament_Entry_Request_DTO $request ): Tournament_Entry_Response_DTO|WP_Error {
        $player_id  = $request->player_id;
        $season     = $request->season;
        $validator  = $this->create_tournament_entry_validator();
        $tournament = $this->tournament_repository->find_by_id( $request->tournament_id );
        if ( ! $tournament ) {
            $validator->set_errors( 'event', Competition_Message_Lookup::tournament_not_found( $request->tournament_id ) );
        } else {
            $validator = $validator->tournament_open( $tournament );
            if ( (string) $season !== (string) $tournament->season ) {
                $validator->set_errors( 'season', __( 'Season does not match this tournament', 'racketmanager' ) );
            }
            if ( ! empty( $tournament->competition_id ) ) {
                try {
                    $competition = $this->competition_service->get_by_id( (int) $tournament->competition_id );
                    if ( $competition ) {
                        $seasons = $competition->seasons ?? ( method_exists( $competition, 'get_seasons' ) ? $competition->get_seasons() : null );
                        if ( is_object( $seasons ) && method_exists( $seasons, 'all' ) ) {
                            $seasons = $seasons->all();
                        }
                        $validator = $validator->season_set( $season, $seasons );
                    }
                } catch ( Competition_Not_Found_Exception ) {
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

            $allowed_event_ids   = [];
            $end_date_str        = ! empty( $tournament->date_end ) ? $tournament->date_end : ( ! empty( $tournament->date_start ) ? (string) $tournament->date_start : '' );
            $tournament_end_year = (int) substr( $end_date_str, 0, 4 );
            if ( $player ) {
                try {
                    $tournament_events = $this->tournament_service->get_events_for_tournament( $tournament->get_id() );
                    foreach ( $tournament_events as $t_event ) {
                        if ( $this->is_player_eligible_for_event( $player, $t_event, $tournament_end_year ) ) {
                            $allowed_event_ids[] = (int) $t_event->get_id();
                        }
                    }
                } catch ( Throwable ) {
                }
            }

            $validator         = $validator->events_entry( $request->entries, $tournament->num_entries, $allowed_event_ids );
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
                if ( substr( $event->type, 1, 1 ) === 'D' ) {
                    $entry->is_doubles = true;
                    $err_field         = 'partner-' . $event_id;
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

        return $this->create_wp_error_from_validator( $validator, 'Invalid tournament entry' );
    }

    /**
     * Determine whether a player is eligible for an event.
     *
     * @param object $player Player object.
     * @param object $event Event object.
     * @param int    $tournament_end_year Tournament end year.
     *
     * @return bool
     */
    public function is_player_eligible_for_event( object $player, object $event, int $tournament_end_year ): bool {
        return Event_Eligibility_Policy::check( $player, $event, $tournament_end_year )->is_eligible();
    }

    private function tournament_entry_valid( Tournament $tournament, Player $player, ?Club $club, stdclass $tournament_entry ): Tournament_Entry_Response_DTO|WP_Error {
        $updates       = false;
        $player_id     = $player->get_id();
        $tournament_id = $tournament->get_id();

        $prepared_entries = array();
        foreach ( $tournament_entry->entries as $entry ) {
            if ( empty( $entry->league_id ) || (int) $entry->league_id <= 0 ) {
                return new WP_Error( 'entry_error', __( 'No league configured for event', 'racketmanager' ), array( 'status' => 500 ) );
            }
            $entry_details         = array();
            $delete_league_team_id = null;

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
                        // check if the new team exists.
                        $team_id = $this->team_repository->find_team_by_players( array( $player_id, $partner_id ) );
                    }
                } else {
                    // check if the team exists.
                    $team_id = $this->team_repository->find_team_by_players( array( $player_id, $partner_id ) );
                }
                // if team does not exist create team.
                if ( empty( $team_id ) ) {
                    $team_id = $this->add_team_with_players( array( $player, $entry->partner ), $entry->event_type );
                }
            } elseif ( ! $existing_entry ) {
                // check if the team exists.
                $team_id = $this->team_repository->find_team_by_players( array( $player_id ) );
                // if team does not exist create team.
                if ( ! $team_id ) {
                    $team_id = $this->add_team_with_players( array( $player ), $entry->event_type );
                }
            }

            if ( ! $existing_entry && empty( $team_id ) ) {
                return new WP_Error( 'entry_error', __( 'Unable to create team for entry', 'racketmanager' ), array( 'status' => 500 ) );
            }

            $entry_details['event_name'] = $entry->event_name;

            $prepared_entries[] = (object) array(
                'entry'                 => $entry,
                'team_id'               => $team_id,
                'existing_entry'        => $existing_entry,
                'delete_league_team_id' => $delete_league_team_id,
                'entry_details'         => $entry_details,
            );
        }

        try {
            $this->player_service->handle_tournament_entry_personal_information( $player_id, '' === (string) $tournament_entry->btm ? null : (int) $tournament_entry->btm, $tournament_entry->contactno, $tournament_entry->contactemail );
        } catch ( Exception $e ) {
            error_log( $e->getMessage() );
        }

        if ( ! empty( $tournament_entry->missed_events ) ) {
            $entries_to_withdraw = $this->league_team_repository->find_player_teams_by_player_for_events( $player_id, $tournament_entry->missed_events, (int) $tournament->season );
            foreach ( $entries_to_withdraw as $entry_to_withdraw ) {
                $entry_to_withdraw->set_entered_state( Team_Profile::WITHDRAWN );
                $this->league_team_repository->save( $entry_to_withdraw );
                $updates = true;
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
            $entry_details         = $item->entry_details;

            if ( $delete_league_team_id ) {
                $this->league_team_repository->delete( $delete_league_team_id );
            }

            if ( ! $existing_entry ) {
                if ( empty( $entry->league_id ) || (int) $entry->league_id <= 0 ) {
                    return new WP_Error( 'entry_error', __( 'No league configured for event', 'racketmanager' ), array( 'status' => 500 ) );
                }
                // add team to league team table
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
        $paid_total      = $this->finance_service->get_tournament_paid_total_for_player( $player_id, $tournament_id );
        $invoice_details = new Tournament_Invoice_Details_DTO( $player_id, $player->get_fullname(), $invoice_entries, $fees->event, $fees->competition, $paid_total );
        $fee_due         = $invoice_details->total;
        $this->set_tournament_entry( $tournament_id, $player_id, $club?->get_id(), $fee_due );
        if ( empty( $fee_due ) ) {
            $status = 0;
            $this->finance_service->cancel_player_invoices_by_tournament( $player_id, $tournament );
        } else {
            if ( $fee_due > 0 ) {
                if ( $player_id === get_current_user_id() ) {
                    $status = 1;
                } else {
                    $status = 4;
                }
            } else {
                $status = 2;
            }
            $this->finance_service->cancel_player_invoices_by_tournament( $player_id, $tournament );
            $this->finance_service->add_player_invoice_for_tournament( $tournament, $invoice_details );
        }

        if ( $updates ) {
            $player->set_opt_in( '1' );
            $this->player_service->save_opt_in( (int) $player->id, '1' );
            $tournament_name                     = $tournament->get_name();
            $email_to                            = $player->display_name . ' <' . $player->email . '>';
            $email_from                          = $this->option_service->get_confirmation_email( 'tournament' );
            $email_subject                       = $this->racketmanager->site_name . ' - ' . $tournament_name . ' ' . __( 'Tournament Entry', 'racketmanager' );
            $action_url                          = rtrim( $this->racketmanager->site_url, '/' ) . '/entry-form/' . Seo_Slug::encode( $tournament->name ) . '-tournament/';
            $tournament_link                     = '<a href="' . $this->racketmanager->site_url . '/tournament/' . Seo_Slug::encode( $tournament->name ) . '/">' . $tournament_name . '</a>';
            $headers                             = array();
            $secretary_email                     = __( 'Tournament Secretary', 'racketmanager' ) . ' <' . $email_from . '>';
            $headers[]                           = RACKETMANAGER_FROM_EMAIL . $secretary_email;
            $headers[]                           = RACKETMANAGER_CC_EMAIL . $secretary_email;
            $template                            = 'tournament-entry';
            $template_args['tournament_name']    = $tournament_name;
            $template_args['tournament_link']    = $tournament_link;
            $template_args['action_url']         = $action_url;
            $template_args['tournament_entries'] = $tournament_entries;
            $template_args['organisation']       = $this->racketmanager->site_name;
            $template_args['season']             = $tournament->get_season();
            $template_args['contactno']          = $player->get_contactno();
            $template_args['contactemail']       = $player->get_email();
            $template_args['player']             = $player;
            $template_args['club']               = $club ? $club->get_name() : __( 'No club', 'racketmanager' );
            $template_args['comments']           = $tournament_entry->comments;
            $template_args['contact_email']      = $email_from;
            $this->notify_service->email_entry_form( $template, $template_args, $email_to, $email_subject, $headers );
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

    private function set_tournament_entry( int $tournament_id, int $player_id, ?int $club_id = null, null|int|float|string|Money $payment_required = null ): void {
        if ( ! empty( $club_id ) ) {
            $status = Tournament_Entry::STATUS_CONFIRMED;
        } else {
            $status = Tournament_Entry::STATUS_PENDING;
        }

        $fee_money = null;
        if ( $payment_required instanceof Money ) {
            $fee_money = $payment_required;
        } elseif ( null !== $payment_required && '' !== $payment_required ) {
            if ( is_string( $payment_required ) ) {
                $fee_money = Money::from_string( $payment_required, Currency::GBP );
            } elseif ( is_float( $payment_required ) ) {
                $fee_money = Money::from_float( $payment_required, Currency::GBP );
            } else {
                $fee_money = Money::from_float( (float) $payment_required, Currency::GBP );
            }
        }

        $effective_club_id = ! empty( $club_id ) ? $club_id : null;
        $tournament_entry  = $this->get_tournament_entry_by_tournament_and_player( $tournament_id, $player_id );

        if ( $tournament_entry ) {
            $was_confirmed = $tournament_entry->is_confirmed();
            $tournament_entry->set_club_id( $effective_club_id );

            if ( ! empty( $effective_club_id ) && ! $was_confirmed ) {
                $tournament_entry->submit( $fee_money, $effective_club_id, Tournament_Entry::STATUS_PENDING );
                $tournament_entry->accept( $effective_club_id );
            } else {
                $tournament_entry->submit( $fee_money, $effective_club_id, $status );
            }

            $saved_id = $this->tournament_entry_repository->save( $tournament_entry );
            if ( false !== $saved_id ) {
                if ( empty( $tournament_entry->get_id() ) && is_int( $saved_id ) && $saved_id > 0 ) {
                    $tournament_entry->set_id( $saved_id );
                }
                $this->dispatch_events_for_entry( $tournament_entry );
            }
        } else {
            $tournament_entry = Tournament_Entry::create(
                $tournament_id,
                $player_id,
                $status,
                $fee_money,
                $effective_club_id
            );
            $saved_id         = $this->tournament_entry_repository->save( $tournament_entry );
            if ( false !== $saved_id ) {
                if ( empty( $tournament_entry->get_id() ) && is_int( $saved_id ) && $saved_id > 0 ) {
                    $tournament_entry->set_id( $saved_id );
                }
                $tournament_entry->submit();
                if ( ! empty( $effective_club_id ) ) {
                    $tournament_entry->accept( $effective_club_id );
                }
                $this->dispatch_events_for_entry( $tournament_entry );
            }
        }
    }

    /**
     * Dispatch any uncommitted domain events recorded on a tournament entry.
     *
     * @param Tournament_Entry $tournament_entry Tournament entry aggregate.
     * @return void
     */
    private function dispatch_events_for_entry( Tournament_Entry $tournament_entry ): void {
        if ( null === $this->event_dispatcher || ! $tournament_entry->has_domain_events() ) {
            return;
        }

        foreach ( $tournament_entry->pull_domain_events() as $event ) {
            $this->event_dispatcher->dispatch( $event );
        }
    }

    public function get_tournament_entry_by_tournament_and_player( int $tournament_id, int $player_id ): Tournament_Entry|null {
        return $this->tournament_entry_repository->find_by_tournament_and_player( $tournament_id, $player_id );
    }

    public function validate_tournament_partner( Tournament_Partner_Request_DTO $partner_request, bool $is_modal = true ): bool|WP_Error {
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
            return $this->create_wp_error_from_validator( $validator, 'Invalid partner selection' );
        }

        // Perform age check (Since we didn't return above, we know they are in the same team or no team)
        // if ( isset( $partner ) && $partner->age < $event->min_age) {
        // $validator->set_errors( $err_field, __( 'Partner does not meet the age requirement.', 'racketmanager' ) );
        // }
        return true;
    }

    public function confirm_tournament_withdrawal( ?int $tournament_id, ?int $player_id ): int {
        try {
            $tournament = $this->tournament_service->get_tournament( $tournament_id );
            $player     = $this->player_service->get_player( $player_id );
        } catch ( Tournament_Not_Found_Exception | Player_Not_Found_Exception ) {
            return 0;
        }
        $amount_refund    = 0;
        $updates          = false;
        $tournament_entry = $this->get_tournament_entry_by_tournament_and_player( $tournament_id, $player_id );
        if ( $tournament_entry ) {
            $tournament_entry->withdraw();
            $saved_id = $this->tournament_entry_repository->save( $tournament_entry );
            if ( false !== $saved_id ) {
                $this->dispatch_events_for_entry( $tournament_entry );
            }
        }
        $events = $this->tournament_service->get_events_for_tournament( $tournament_id );
        foreach ( $events as $event ) {
            $entries_to_withdraw = $this->get_player_teams_for_event( $event->get_id(), $player->get_id(), $tournament->get_season() );
            foreach ( $entries_to_withdraw as $entry_to_withdraw ) {
                $entry_to_withdraw->set_entered_state( Team_Profile::WITHDRAWN );
                $this->league_team_repository->save( $entry_to_withdraw );
                $updates = true;
            }
        }
        if ( ! $updates ) {
            return $amount_refund;
        }
        $amount_paid = $this->finance_service->get_tournament_paid_total_for_player( $player_id, $tournament_id );
        $this->finance_service->cancel_player_invoices_by_tournament( $player_id, $tournament );
        if ( $amount_paid ) {
            $amount_refund   = 0 - $amount_paid;
            $invoice_details = new Tournament_Invoice_Details_DTO( $player_id, $player->get_fullname(), array(), 0, 0, $amount_paid );
            $this->finance_service->add_player_invoice_for_tournament( $tournament, $invoice_details );
        }
        $email_to                          = $player->display_name . ' <' . $player->email . '>';
        $email_from                        = $this->option_service->get_confirmation_email( 'tournament' );
        $email_subject                     = $this->racketmanager->site_name . ' - ' . $tournament->name . ' ' . __( 'Tournament Withdrawal', 'racketmanager' );
        $action_url                        = rtrim( $this->racketmanager->site_url, '/' ) . '/entry-form/' . Seo_Slug::encode( $tournament->name ) . '-tournament/';
        $t_link                            = '/tournament/' . Seo_Slug::encode( $tournament->name ) . '/';
        $tournament_link                   = '<a href="' . $this->racketmanager->site_url . $t_link . '">' . $tournament->name . '</a>';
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
        $template_args['organisation']     = $this->racketmanager->site_name;
        $template_args['player']           = $player;
        $template_args['contact_email']    = $email_from;
        $email_message                     = $this->racketmanager->shortcodes->load_template( $template, $template_args, 'email' );
        $this->mailer->send( $email_to, $email_subject, $email_message, $headers );

        return $amount_refund;
    }

    public function get_player_teams_for_event( int $event_id, int $player_id, int $season ): array {
        return $this->league_team_repository->find_player_teams_by_player_for_events( $player_id, array( $event_id ), $season );
    }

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
}
