<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Competition;

use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;
use LogicException;

/**
 * Service for competition notifications.
 */
class Competition_Notification_Service {
    /**
     * Constructor.
     *
     * @param Option_Service                   $option_service      Option service.
     * @param Club_Repository_Interface        $club_repository     Club repository.
     * @param Mailer_Interface                 $mailer              Mailer.
     * @param Event_Repository_Interface|null  $event_repository   Event repository.
     * @param League_Query_Service|null        $league_query_service League query service.
     * @param League_Repository_Interface|null $league_repository League repository.
     */
    public function __construct(
        private Option_Service $option_service,
        private Club_Repository_Interface $club_repository,
        private Mailer_Interface $mailer,
        private ?Event_Repository_Interface $event_repository = null,
        private ?League_Query_Service $league_query_service = null,
        private ?League_Repository_Interface $league_repository = null,
    ) {
    }

    /**
     * Get league query service.
     *
     * @return League_Query_Service
     * @throws LogicException If not configured.
     */
    private function league_query(): League_Query_Service {
        if ( ! $this->league_query_service instanceof League_Query_Service ) {
            throw new LogicException( 'League_Query_Service is required by Competition_Notification_Service but was not configured.' );
        }

        return $this->league_query_service;
    }

    /**
     * Get league repository.
     *
     * @return League_Repository_Interface
     * @throws LogicException If not configured.
     */
    private function league_repository(): League_Repository_Interface {
        if ( ! $this->league_repository instanceof League_Repository_Interface ) {
            throw new LogicException( 'League_Repository_Interface is required by Competition_Notification_Service but was not configured.' );
        }

        return $this->league_repository;
    }

    /**
     * Contact Competition Teams
     *
     * @param Competition $competition Competition.
     * @param string      $season      Season.
     * @param string      $email_message Message.
     * @return bool
     * @throws LogicException If event repository missing.
     */
    public function contact_teams( Competition $competition, string $season, string $email_message ): bool {
        $email_message = str_replace( '\"', '"', $email_message );
        $headers       = [];
        $comp_type     = $competition->get_type();
        $email_from    = $this->option_service->get_confirmation_email( $comp_type );
        $headers[]     = RACKETMANAGER_FROM_EMAIL . ucfirst( $comp_type ) . ' Secretary <' . $email_from . '>';
        $headers[]     = RACKETMANAGER_CC_EMAIL . ucfirst( $comp_type ) . ' Secretary <' . $email_from . '>';
        $site_name     = $this->option_service->get_site_name();
        $email_subject = $site_name . ' - ' . $competition->get_name() . ' ' . $season . ' - Important Message';
        $email_to      = [];

        if ( ! $competition->is_player_entry ) {
            $teams = [];
            if ( null === $this->event_repository ) {
                throw new LogicException( 'Event_Repository_Interface is required to contact competition teams.' );
            }
            $events = $this->event_repository->find_by_competition_id( (int) $competition->get_id() );
            foreach ( $events as $event ) {
                if ( $event ) {
                    $season_args = [ 'season' => $event->current_season['name'] ?? '' ];
                    $event_teams = isset( $event->id )
                        ? $this->event_repository->query_teams( (int) $event->id, $season_args )
                        : [];
                    if ( $event_teams ) {
                        $teams = array_merge( $teams, $event_teams );
                    }
                }
            }
            foreach ( $teams as $team ) {
                $league = empty( $team->league_id ) ? null : $this->league_repository()->find_by_id( (int) $team->league_id );
                if ( $league ) {
                    $team_dtls = $this->league_query()->get_team_dtls( $league, $team->team_id );
                    if ( ! empty( $team_dtls->contactemail ) ) {
                        $headers[] = RACKETMANAGER_BCC_EMAIL . ucwords( $team_dtls->captain ) . ' <' . $team_dtls->contactemail . '>';
                    }
                    if ( ! empty( $team_dtls->club->match_secretary->email ) ) {
                        $headers[] = RACKETMANAGER_BCC_EMAIL . ucwords( $team_dtls->club->match_secretary->display_name ) . ' <' . $team_dtls->club->match_secretary->email . '>';
                    }
                }
            }
        }

        $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
        return true;
    }

    /**
     * Contact League Teams
     *
     * @param League $league League.
     * @param string $season Season.
     * @param string $email_message Message.
     * @return bool
     */
    public function contact_league_teams( League $league, string $season, string $email_message ): bool {
        $message_sent  = false;
        $teams         = $this->league_query()->get_league_teams( $league, [ 'season' => $season ] );
        $email_message = str_replace( '\"', '"', $email_message );
        $headers       = [];
        $raw_type      = $league->event->competition->type ?? 'league';
        $comp_type     = $raw_type instanceof Competition_Type ? $raw_type->value : (string) $raw_type;
        $email_from    = $this->option_service->get_confirmation_email( $comp_type );
        $headers[]     = RACKETMANAGER_FROM_EMAIL . ucfirst( $comp_type ) . ' Secretary <' . $email_from . '>';
        $headers[]     = RACKETMANAGER_CC_EMAIL . ucfirst( $comp_type ) . ' Secretary <' . $email_from . '>';
        $site_name     = $this->option_service->get_site_name();
        $email_subject = $site_name . ' - ' . $league->title . ' ' . $season . ' - Important Message';
        $email_to      = [];

        foreach ( $teams as $team ) {
            $team_dtls = $this->league_query()->get_team_dtls( $league, $team->id );
            if ( ! empty( $team_dtls->contactemail ) ) {
                $email_to[]   = ucwords( $team_dtls->captain ) . ' <' . $team_dtls->contactemail . '>';
                $message_sent = true;
            }
            if ( ! empty( $team_dtls->club->match_secretary->email ) ) {
                $headers[]    = RACKETMANAGER_CC_EMAIL . ucwords( $team_dtls->club->match_secretary->display_name ) . ' <' . $team_dtls->club->match_secretary->email . '>';
                $message_sent = true;
            }
        }

        if ( $message_sent ) {
            $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
        }

        return $message_sent;
    }

    /**
     * Notify League Teams of Withdrawn Team
     *
     * @param League $league League.
     * @param int    $team_id Team id.
     * @param string $season Season.
     * @return bool
     */
    public function notify_withdrawn_team( League $league, int $team_id, string $season ): bool {
        $teams         = $this->league_query()->get_league_teams( $league, [ 'season' => $season ] );
        $raw_type      = $league->event->competition->type ?? 'league';
        $comp_type     = $raw_type instanceof Competition_Type ? $raw_type->value : (string) $raw_type;
        $email_from    = $this->option_service->get_confirmation_email( $comp_type );
        $headers       = [];
        $headers[]     = RACKETMANAGER_FROM_EMAIL . ucfirst( $comp_type ) . ' Secretary <' . $email_from . '>';
        $headers[]     = RACKETMANAGER_CC_EMAIL . ucfirst( $comp_type ) . ' Secretary <' . $email_from . '>';
        $team_obj      = $this->league_query()->get_team_dtls( $league, $team_id );
        $team_title    = $team_obj->title ?? '';
        $email_subject = $league->title . ' ' . $season . ' - ' . __( 'Withdrawn team', 'racketmanager' ) . ' - ' . $team_title;
        $email_to      = [];
        $message_send  = false;

        foreach ( $teams as $team ) {
            $team_dtls = $this->league_query()->get_team_dtls( $league, $team->id );
            if ( ! empty( $team_dtls->contactemail ) ) {
                $email_to[]   = ucwords( $team_dtls->captain ) . ' <' . $team_dtls->contactemail . '>';
                $message_send = true;
            }
            if ( ! empty( $team_dtls->club->match_secretary->email ) ) {
                $headers[]    = RACKETMANAGER_CC_EMAIL . ucwords( $team_dtls->club->match_secretary->display_name ) . ' <' . $team_dtls->club->match_secretary->email . '>';
                $message_send = true;
            }
        }

        if ( $message_send ) {
            $message_args  = [
                'team'    => $team_id,
                'season'  => $season,
                'league'  => $league->id,
                'subject' => $email_subject,
                'from'    => $email_from,
            ];
            $email_message = Template_Tag_Dispatcher::render( 'withdrawn-team', $message_args );
            $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
        }

        return $message_send;
    }

    /**
     * Send Event Constitution Notification
     *
     * @param Event $event Event.
     * @param array $season Season.
     * @return void
     */
    public function send_constitution( Event $event, array $season ): void {
        $raw_type      = $event->competition->type ?? 'league';
        $comp_type     = $raw_type instanceof Competition_Type ? $raw_type->value : (string) $raw_type;
        $email_address = $this->option_service->get_confirmation_email( $comp_type );
        $organisation  = $this->option_service->get_site_name();
        $message_args  = [
            'id'            => $event->id,
            'organisation'  => $organisation,
            'event'         => $event->name,
            'emailfrom'     => $email_address,
            'template_type' => 'email',
        ];
        $email_message = Template_Tag_Dispatcher::render( 'event-constitution', $message_args );
        $headers       = [];
        $headers[]     = RACKETMANAGER_FROM_EMAIL . ucfirst( $comp_type ) . ' Secretary <' . $email_address . '>';
        $headers[]     = RACKETMANAGER_CC_EMAIL . ucfirst( $comp_type ) . ' Secretary <' . $email_address . '>';
        $clubs         = $this->club_repository->find_all( [ 'type' => 'affiliated' ] );
        $clubs         = is_iterable( $clubs ) ? $clubs : [];
        $subject       = $organisation . ' - ' . $event->name . ' ' . $season['name'] . ' - Constitution';

        foreach ( $clubs as $club ) {
            if ( ! empty( $club->match_secretary->email ) ) {
                $headers[] = RACKETMANAGER_BCC_EMAIL . $club->match_secretary->display_name . ' <' . $club->match_secretary->email . '>';
            }
        }

        $this->mailer->send( $email_address, $subject, $email_message, $headers );
    }
}
