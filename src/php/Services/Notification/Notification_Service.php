<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Notification;

use BackedEnum;
use Closure;
use LogicException;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Notification\Ports\Notification_Presenter_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\Final_Round_Lookup;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Result\Results_Checker;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Application\Notification\DTO\Notification_Fixture_Data;
use Racketmanager\Application\Notification\Queries\Get_Notification_Fixture_Data_Handler;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Settings_Service;

/**
 * Service for handling fixture-related notifications.
 */
class Notification_Service {

    /**
     * Constructor.
     *
     * @param League_Repository_Interface           $league_repository      League repository.
     * @param League_Team_Repository_Interface      $league_team_repository League team repository.
     * @param Team_Repository_Interface             $team_repository        Team repository.
     * @param Player_Repository_Interface           $player_repository      Player repository.
     * @param Club_Repository_Interface             $club_repository        Club repository.
     * @param Event_Repository_Interface            $event_repository       Event repository.
     * @param Settings_Service                      $settings_service       Settings service.
     * @param Notification_Presenter_Interface      $presenter              Presenter.
     * @param View_Renderer_Interface               $view_renderer          View renderer.
     * @param Mailer_Interface                      $mailer                 Mailer.
     * @param Option_Service                        $option_service         Option service.
     * @param Get_Notification_Fixture_Data_Handler $fixture_data_handler Fixture notification data handler.
     * @param Event_Query_Service|null              $event_query_service    Event query service.
     * @param League_Query_Service|Closure|null     $league_query_service  League query service.
     */
    public function __construct(
        private readonly League_Repository_Interface $league_repository,
        private readonly League_Team_Repository_Interface $league_team_repository,
        private readonly Team_Repository_Interface $team_repository,
        private readonly Player_Repository_Interface $player_repository,
        private readonly Club_Repository_Interface $club_repository,
        private readonly Event_Repository_Interface $event_repository,
        private readonly Settings_Service $settings_service,
        private readonly Notification_Presenter_Interface $presenter,
        private readonly View_Renderer_Interface $view_renderer,
        private readonly Mailer_Interface $mailer,
        private readonly Option_Service $option_service,
        private readonly Get_Notification_Fixture_Data_Handler $fixture_data_handler,
        private ?Event_Query_Service $event_query_service = null,
        private League_Query_Service|Closure|null $league_query_service = null
    ) {
    }

    /**
     * Assemble the notification read model for a fixture.
     *
     * @param Fixture $fixture Fixture.
     * @param array   $args Message args.
     * @param bool    $use_search Whether to honour `tournament_search`; the date-change email always looked the tournament up by id.
     * @param bool    $for_match Whether this is the match notification (withdrawn flags, placeholder titles).
     */
    private function fixture_data( Fixture $fixture, array $args, bool $use_search = true, bool $for_match = false ): Notification_Fixture_Data {
        $tournament = $args['tournament'] ?? null;
        $search     = $use_search ? (string) ( $args['tournament_search'] ?? 'id' ) : 'id';

        return $this->fixture_data_handler->handle( $fixture, $tournament ? $tournament : null, $search, $for_match );
    }

    /**
     * Titles of the teams of a fixture row, keyed by team id.
     *
     * @param object|array $match Fixture row.
     *
     * @return array<int, string>
     */
    private function team_titles( object|array $match ): array {
        $titles = array();
        $teams  = is_array( $match ) ? ( $match['teams'] ?? null ) : ( $match->teams ?? null );
        if ( ! empty( $teams ) ) {
            return $titles;
        }
        foreach ( array( 'home_team', 'away_team' ) as $field ) {
            $id = is_array( $match ) ? ( $match[ $field ] ?? null ) : ( $match->$field ?? null );
            if ( is_numeric( $id ) && (int) $id > 0 && ! isset( $titles[ (int) $id ] ) ) {
                $team = $this->team_repository->find_by_id( (int) $id );
                if ( $team ) {
                    $titles[ (int) $id ] = (string) $team->title;
                }
            }
        }

        return $titles;
    }

    /**
     * Build the From header for the current user.
     *
     * @return string
     */
    private function get_from_user_email(): string {
        return 'From: ' . wp_get_current_user()->display_name . ' <' . $this->option_service->get_admin_email() . '>';
    }

    /**
     * Get the event query service instance, initialising it when needed.
     *
     * @return Event_Query_Service
     */
    private function event_query(): Event_Query_Service {
        if ( null === $this->event_query_service ) {
            $this->event_query_service = new Event_Query_Service(
                $this->event_repository,
                null,
                null,
                $this->league_repository
            );
        }

        return $this->event_query_service;
    }

    /**
     * Get the configured league query service instance.
     *
     * @return League_Query_Service
     *
     * @throws LogicException If the league query service has not been configured.
     */
    private function league_query(): League_Query_Service {
        if ( $this->league_query_service instanceof Closure ) {
            $this->league_query_service = ( $this->league_query_service )();
        }
        if ( ! $this->league_query_service instanceof League_Query_Service ) {
            throw new LogicException( 'League_Query_Service is required by Notification_Service but was not configured.' );
        }

        return $this->league_query_service;
    }

    /**
     * Send a result notification email for a fixture.
     *
     * @param Fixture      $fixture Fixture associated with the result notification.
     * @param string       $fixture_status Current fixture status.
     * @param string       $fixture_message Message describing the fixture result update.
     * @param string|false $fixture_updated_by User or source that updated the fixture, or false if unavailable.
     *
     * @return void
     */
    public function send_result_notification( Fixture $fixture, string $fixture_status, string $fixture_message, string|false $fixture_updated_by = false ): void {
        $league = $this->league_repository->find_by_id( $fixture->get_league_id() );
        if ( ! $league ) {
            return;
        }

        $comp_type   = $this->get_competition_type_string( $league->event->competition->type ?? 'league' );
        $admin_email = $this->option_service->get_confirmation_email( $comp_type );
        if ( empty( $admin_email ) ) {
            return;
        }

        $options               = $this->settings_service->get_category( $comp_type );
        $result_notification   = $options['resultNotification'] ?? 'none';
        $confirmation_required = $options['confirmationRequired'] ?? false;
        $confirmation_timeout  = $options['confirmationTimeout'] ?? 0;

        $message_args               = array();
        $message_args['email_from'] = $admin_email;
        $message_args['league']     = $league->id;

        if ( $league->is_championship ) {
            $message_args['round'] = $fixture->get_final();
        } else {
            $message_args['matchday'] = $fixture->get_match_day();
        }

        $headers = array();
        // Fixture title construction.
        $home_team     = $this->team_repository->find_by_id( (int) $fixture->get_home_team() );
        $away_team     = $this->team_repository->find_by_id( (int) $fixture->get_away_team() );
        $fixture_title = $this->get_fixture_title( $home_team, $away_team );

        $subject = $this->option_service->get_site_name() . ' - ' . $this->get_league_name( $league ) . ' - ' . $fixture_title . ' - ' . $fixture_message;

        $confirmation_email = $this->get_confirmation_email( $fixture, $fixture_status, (string) $fixture_updated_by, $result_notification );

        if ( $confirmation_email ) {
            $email_to  = $confirmation_email;
            $headers[] = $this->get_from_user_email();
            $headers[] = RACKETMANAGER_CC_EMAIL . ucfirst( $comp_type ) . ' Secretary <' . $admin_email . '>';

            if ( $confirmation_required ) {
                $subject .= ' - ' . __( 'Confirmation required', 'racketmanager' );
            }

            $message_args['confirmation_required'] = $confirmation_required;
            $message_args['confirmation_timeout']  = $confirmation_timeout;
        } else {
            $email_to  = $admin_email;
            $headers[] = $this->get_from_user_email();

            if ( 'Y' === $fixture_status ) {
                // To replace has_result_check(), we'd need to migrate that logic too.
                // For now, let's see if we can use the fixture status or similar.
                // In legacy, it checked a separate results_checker table.
                $message_args['complete'] = true;
                $subject                 .= ' - ' . __( 'Fixture complete', 'racketmanager' );
            } elseif ( 'C' === $fixture_status ) {
                $message_args['challenge'] = true;
            }
        }
        $vars    = $this->presenter->present_result_notification( $fixture, $this->fixture_data( $fixture, $message_args ), $message_args );
        $message = $this->view_renderer->render_to_string( 'email/result-notification', $vars );

        $this->mailer->send( $email_to, $subject, $message, $headers );
    }

    /**
     * Gets the confirmation email address for the opponent team based on match status and notification settings.
     *
     * @param Fixture $fixture Fixture used to determine opponent team, league, and season details.
     * @param string  $match_status Current match status used to determine whether confirmation is required.
     * @param string  $match_updated_by Team side that updated the match result, or 'both' when both teams updated it.
     * @param string  $result_notification_setting Recipient type for the confirmation email, such as 'captain' or 'secretary'.
     *
     * @return string|null Confirmation email address for the configured opponent recipient, or null when no email should be sent.
     */
    private function get_confirmation_email( Fixture $fixture, string $match_status, string $match_updated_by, string $result_notification_setting ): ?string {
        if ( 'P' !== $match_status && 'both' !== $match_updated_by ) {
            return null;
        }

        $opponent_team_id = 'home' === $match_updated_by ? (int) $fixture->get_away_team() : (int) $fixture->get_home_team();

        return match ( $result_notification_setting ) {
            'captain' => $this->get_team_captain_email( $opponent_team_id, (int) $fixture->get_league_id(), (int) $fixture->get_season() ),
            'secretary' => $this->get_club_secretary_email( $opponent_team_id ),
            default => null,
        };
    }

    /**
     * Retrieves the email address of the captain for a team in a specific league and season.
     *
     * @param int $team_id Team identifier used to locate the league team record.
     * @param int $league_id League identifier used to locate the league team record.
     * @param int $season_id Season identifier used to locate the league team record.
     *
     * @return string|null Captain email address when available, or null if no captain or email is found.
     */
    private function get_team_captain_email( int $team_id, int $league_id, int $season_id ): ?string {
        $league_team = $this->league_team_repository->find_by_team_league_and_season( $team_id, $league_id, $season_id );
        if ( $league_team && $league_team->get_captain() ) {
            $captain = $this->player_repository->find( $league_team->get_captain() );

            return $captain?->get_email();
        }

        return null;
    }

    /**
     * Retrieves the match secretary email address for the club associated with a team.
     *
     * @param int $team_id Team ID used to locate the league team and associated club.
     *
     * @return string|null Match secretary email address, or null if the team, club, or email is unavailable.
     */
    private function get_club_secretary_email( int $team_id ): ?string {
        $league_team = $this->league_team_repository->find_by_id( $team_id );
        if ( $league_team ) {
            $club = $this->club_repository->find_by_id( $league_team->club_id );

            return $club?->match_secretary->email ?? null;
        }

        return null;
    }

    /**
     * Builds the fixture title from the home and away team names.
     *
     * @param object|null $home_team Home team object used to retrieve the home team name.
     * @param object|null $away_team Away team object used to retrieve the away team name.
     *
     * @return string Fixture title in home versus away format, or an empty string when either team is missing.
     */
    private function get_fixture_title( ?object $home_team, ?object $away_team ): string {
        return ( $home_team && $away_team ) ? $home_team->get_name() . ' v ' . $away_team->get_name() : '';
    }

    /**
     * Send a result error notification for a fixture and applied penalty.
     *
     * @param Results_Checker $checker Result checker containing the error description.
     * @param Fixture         $fixture Fixture whose result has been flagged.
     * @param float           $penalty Penalty points applied for the result error.
     *
     * @return void
     */
    public function send_result_error_notification( Results_Checker $checker, Fixture $fixture, float $penalty ): void {
        $organisation_name = $this->option_service->get_site_name();
        $league            = $this->league_repository->find_by_id( $fixture->get_league_id() );
        if ( ! $league ) {
            return;
        }

        $comp_type  = $this->get_competition_type_string( $league->event->competition->type ?? 'league' );
        $email_from = $this->option_service->get_confirmation_email( $comp_type );
        $headers    = array( 'From: ' . $organisation_name . ' <' . $email_from . '>' );

        $subject = sprintf( /* translators: 1: organisation name, 2: fixture title */ __( '[%1$s] Result Error: %2$s', 'racketmanager' ), $organisation_name, $fixture->fixture_title );

        $message = sprintf( /* translators: 1: fixture title, 2: description, 3: penalty */ __( "The result for %1\$s has been flagged with the following error:\n\n%2\$s\n\nA penalty of %3\$s points has been applied.", 'racketmanager' ), $fixture->fixture_title, $checker->description, $penalty );

        $emails  = array();
        $team_id = (int) $fixture->get_home_team();
        if ( $team_id > 0 ) {
            $captain_email = $this->get_team_captain_email( $team_id, (int) $league->id, (int) $fixture->get_season() );
            if ( $captain_email ) {
                $emails[] = $captain_email;
            }

            $league_team = $this->league_team_repository->find_by_id( $team_id );
            if ( $league_team ) {
                $club = $this->club_repository->find_by_id( $league_team->club_id );
                if ( $club && isset( $club->match_secretary->email ) ) {
                    $headers[] = RACKETMANAGER_CC_EMAIL . $club->match_secretary->display_name . ' <' . $club->match_secretary->email . '>';
                }
            }
        }

        if ( empty( $emails ) && ! empty( $fixture->home_captain ) ) {
            $user_info = get_userdata( $fixture->home_captain );
            if ( $user_info ) {
                $emails[] = $user_info->user_email;
            }
        }

        if ( ! empty( $emails ) ) {
            $this->mailer->send( $emails, $subject, $message, $headers );
        }
    }

    /**
     * Sends a chase notification for a fixture result that is still pending.
     *
     * @param Fixture $fixture Fixture requiring a pending result notification.
     * @param array   $args Additional arguments used to prepare and render the notification.
     *
     * @return void
     */
    public function send_chase_result_notification( Fixture $fixture, array $args ): void {
        $data = $this->prepare_chase_notification( $fixture, $args );
        if ( ! $data ) {
            return;
        }

        $email_to = array();
        if ( $data['home_team'] ) {
            $captain_email = $this->get_team_captain_email( (int) $data['home_team']->get_id(), (int) $data['league']->id, (int) $fixture->get_season() );
            if ( $captain_email ) {
                $email_to[] = $captain_email;
            }

            $club = $this->club_repository->find_by_id( (int) $data['home_team']->get_club_id() );
            if ( $club && isset( $club->match_secretary->email ) ) {
                $data['headers'][] = RACKETMANAGER_CC_EMAIL . $club->match_secretary->display_name . ' <' . $club->match_secretary->email . '>';
            }
        }

        if ( ! empty( $email_to ) ) {
            $email_subject = __( 'Fixture result pending', 'racketmanager' ) . ' - ' . $data['fixture_title'] . ' - ' . $this->get_league_name( $data['league'] );
            $vars          = $this->presenter->present_result_outstanding_notification( $fixture, $this->fixture_data( $fixture, $args ), $args );
            $email_message = $this->view_renderer->render_to_string( 'email/match-result-pending', $vars );
            $this->mailer->send( $email_to, $email_subject, $email_message, $data['headers'] );
        }
    }

    /**
     * Prepare the data required to send a chase notification for a fixture.
     *
     * @param Fixture $fixture Fixture to prepare the chase notification for.
     * @param array   $args Optional notification arguments, including a from_email override.
     *
     * @return array|null Notification data, or null when the league or admin email cannot be resolved.
     */
    private function prepare_chase_notification( Fixture $fixture, array $args ): ?array {
        $league = $this->league_repository->find_by_id( $fixture->get_league_id() );
        if ( ! $league ) {
            return null;
        }

        $comp_type   = $this->get_competition_type_string( $league->event->competition->type ?? 'league' );
        $admin_email = $args['from_email'] ?? $this->option_service->get_confirmation_email( $comp_type );
        if ( empty( $admin_email ) ) {
            return null;
        }

        $headers   = array();
        $headers[] = $this->get_from_user_email();
        $headers[] = RACKETMANAGER_CC_EMAIL . ucfirst( $comp_type ) . ' Secretary <' . $admin_email . '>';

        $home_team     = $this->team_repository->find_by_id( (int) $fixture->get_home_team() );
        $away_team     = $this->team_repository->find_by_id( (int) $fixture->get_away_team() );
        $fixture_title = $this->get_fixture_title( $home_team, $away_team );

        return array(
            'league'        => $league,
            'admin_email'   => $admin_email,
            'headers'       => $headers,
            'home_team'     => $home_team,
            'away_team'     => $away_team,
            'fixture_title' => $fixture_title,
        );
    }

    /**
     * Send a fixture result approval chase notification to the opposing team captain.
     *
     * @param Fixture $fixture Fixture requiring result approval.
     * @param array   $args Notification context and presentation arguments.
     *
     * @return void
     */
    public function send_chase_approval_notification( Fixture $fixture, array $args ): void {
        $data = $this->prepare_chase_notification( $fixture, $args );
        if ( ! $data ) {
            return;
        }

        $email_to           = array();
        $fixture_updated_by = $fixture->get_updated_by();
        $opponent_team_id   = 'home' === $fixture_updated_by ? (int) $fixture->get_away_team() : (int) $fixture->get_home_team();
        $opponent_team      = $this->team_repository->find_by_id( $opponent_team_id );

        if ( $opponent_team ) {
            $captain_email = $this->get_team_captain_email( (int) $opponent_team->get_id(), (int) $data['league']->id, (int) $fixture->get_season() );
            if ( $captain_email ) {
                $email_to[] = $captain_email;
            }

            $club = $this->club_repository->find_by_id( (int) $opponent_team->get_club_id() );
            if ( $club && isset( $club->match_secretary->email ) ) {
                $data['headers'][] = RACKETMANAGER_CC_EMAIL . $club->match_secretary->display_name . ' <' . $club->match_secretary->email . '>';
            }
        }

        if ( ! empty( $email_to ) ) {
            $email_subject = __( 'Fixture result approval', 'racketmanager' ) . ' - ' . $data['fixture_title'] . ' - ' . $this->get_league_name( $data['league'] );
            $vars          = $this->presenter->present_captain_result_approval_notification( $fixture, $this->fixture_data( $fixture, $args ), $args );
            $email_message = $this->view_renderer->render_to_string( 'email/result-notification', $vars );
            $this->mailer->send( $email_to, $email_subject, $email_message, $data['headers'] );
        }
    }

    /**
     * Sends the next fixture notification email for the specified fixture.
     *
     * @param Fixture $fixture Fixture used to build notification data, render the email message, and determine subject details.
     *
     * @return bool True when the notification email is prepared and sent, false when required notification data or fixture host is missing.
     */
    public function send_next_fixture_notification( Fixture $fixture ): bool {
        $base_data = $this->prepare_notification_base_data( $fixture );
        if ( ! $base_data ) {
            return false;
        }

        if ( ! $fixture->get_host() ) {
            return false;
        }

        $league      = $base_data['league'];
        $email_to    = $base_data['email_to'];
        $admin_email = $base_data['admin_email'];
        $headers     = $base_data['headers'];

        $comp_type = $this->get_competition_type_string( $league->event->competition->type ?? 'league' );

        $message_args = array(
            'competition_type' => $comp_type,
            'competition'      => $league->event->competition->name,
            'emailfrom'        => $admin_email,
        );

        if ( 'tournament' === $comp_type ) {
            $message_args['tournament']        = $league->event->competition_id . ',' . $fixture->get_season();
            $message_args['tournament_search'] = 'shortcode';
        }

        if ( empty( $fixture->get_final() ) ) {
            $round_name = '';
        } else {
            $round_name            = Final_Round_Lookup::name( $fixture->get_final(), '__' );
            $message_args['round'] = $round_name;
        }

        $vars          = $this->presenter->present_match_notification( $fixture, $this->fixture_data( $fixture, $message_args, true, true ), $message_args );
        $template      = $vars['template'] ? : 'match-notification';
        $email_message = $this->view_renderer->render_to_string( 'email/' . $template, $vars );
        $subject       = __( 'Fixture Details', 'racketmanager' ) . ( empty( $round_name ) ? '' : ' - ' . $round_name );

        if ( $fixture->get_leg() ) {
            $subject .= ' - ' . __( 'Leg', 'racketmanager' ) . ' ' . $fixture->get_leg();
        }
        $subject .= ' - ' . $this->get_league_name( $league );

        $this->mailer->send( $email_to, $subject, $email_message, $headers );

        return true;
    }

    /**
     * Prepares the base data required to send fixture notifications.
     *
     * @param Fixture $fixture Fixture used to resolve league details, recipients, sender address, and email headers.
     *
     * @return array|null Notification base data containing the league, recipient emails, admin email, and headers, or null when required data is unavailable.
     */
    private function prepare_notification_base_data( Fixture $fixture ): ?array {
        $league   = $this->league_repository->find_by_id( $fixture->get_league_id() );
        $email_to = $this->get_fixture_emails( $fixture );

        if ( ! $league || empty( $email_to ) || - 1 === (int) $fixture->get_home_team() || - 1 === (int) $fixture->get_away_team() ) {
            return null;
        }

        $comp_type       = $this->get_competition_type_string( $league->event->competition->type ?? 'league' );
        $email_from      = $this->option_service->get_confirmation_email( $comp_type );
        $secretary_email = ucfirst( $comp_type ) . ' ' . __( 'Secretary', 'racketmanager' ) . ' <' . $email_from . '>';
        $headers         = array(
            RACKETMANAGER_FROM_EMAIL . $secretary_email,
            RACKETMANAGER_CC_EMAIL . $secretary_email,
        );

        return [
            'league'      => $league,
            'email_to'    => $email_to,
            'admin_email' => $email_from,
            'headers'     => $headers,
        ];
    }

    /**
     * Retrieves the unique email addresses associated with the selected fixture team target.
     *
     * @param Fixture $fixture Fixture used to determine the league, competition type, and team email recipients.
     * @param string  $target Team target to retrieve emails for: 'home', 'away', or 'both'.
     *
     * @return array Unique list of email addresses for the requested fixture team target.
     */
    public function get_fixture_emails( Fixture $fixture, string $target = 'both' ): array {
        $league        = $this->league_repository->find_by_id( (int) $fixture->get_league_id() );
        $is_tournament = $league && 'tournament' === $league->get_competition_type();
        $emails        = [];

        if ( 'home' === $target || 'both' === $target ) {
            $emails = array_merge( $emails, $this->get_team_emails( (int) $fixture->get_home_team(), $fixture, $is_tournament ) );
        }

        if ( 'away' === $target || 'both' === $target ) {
            $emails = array_merge( $emails, $this->get_team_emails( (int) $fixture->get_away_team(), $fixture, $is_tournament ) );
        }

        return array_unique( $emails );
    }

    /**
     * Retrieves email recipients for a team based on the fixture competition type.
     *
     * @param int     $team_id Team identifier used to retrieve the relevant recipients.
     * @param Fixture $fixture Fixture used to determine league and season context for non-tournament captain lookup.
     * @param bool    $is_tournament Whether the fixture belongs to a tournament competition.
     *
     * @return array List of team player emails for tournaments, or the team captain email for non-tournament fixtures when available.
     */
    private function get_team_emails( int $team_id, Fixture $fixture, bool $is_tournament ): array {
        if ( $is_tournament ) {
            return $this->get_team_player_emails( $team_id );
        }

        $email = $this->get_team_captain_email( $team_id, (int) $fixture->get_league_id(), (int) $fixture->get_season() );

        return $email ? [ $email ] : [];
    }

    /**
     * Retrieves email addresses for players assigned to the specified team.
     *
     * @param int $team_id Team identifier used to find assigned players.
     *
     * @return array List of player email addresses for the team.
     */
    private function get_team_player_emails( int $team_id ): array {
        $players = $this->player_repository->find_by_team( $team_id );
        $emails  = [];

        foreach ( $players as $player ) {
            $email = $player->get_email();
            if ( $email ) {
                $emails[] = $email;
            }
        }

        return $emails;
    }

    /**
     * Sends an email notification when a fixture date has changed.
     *
     * @param Fixture $fixture Fixture containing the updated and original date details used to build the notification.
     *
     * @return void
     */
    public function send_date_change_notification( Fixture $fixture ): void {
        $base_data = $this->prepare_notification_base_data( $fixture );
        if ( ! $base_data ) {
            return;
        }

        $league      = $base_data['league'];
        $email_to    = $base_data['email_to'];
        $admin_email = $base_data['admin_email'];
        $headers     = $base_data['headers'];

        $round_name = '';
        if ( $league->is_championship && $league->championship ) {
            $round_name = $league->championship->finals[ $fixture->get_final() ]['name'] ?? '';
        }

        if ( empty( $round_name ) && ! empty( $fixture->get_final() ) ) {
            $round_name = Final_Round_Lookup::name( $fixture->get_final(), '__' ) ? : '';
        }

        $comp_type = $this->get_competition_type_string( $league->event->competition->type ?? 'league' );

        $message_args = array(
            'fixture'          => $fixture->get_id(),
            'round'            => $round_name,
            'new_date'         => $fixture->get_date(),
            'original_date'    => $fixture->get_date_original(),
            'competition_type' => $comp_type,
            'emailfrom'        => $admin_email,
        );

        if ( 'tournament' === $comp_type ) {
            $message_args['tournament']        = $league->event->competition_id . ',' . $fixture->get_season();
            $message_args['tournament_search'] = 'shortcode';
        } elseif ( 'cup' === $comp_type || 'league' === $comp_type ) {
            $message_args['competition'] = $league->event->competition->name;
        }

        $delay = false;
        if ( $league->event->competition->is_tournament && $fixture->get_date() > $fixture->get_date_original() ) {
            $message_args['delay'] = true;
            $delay                 = true;
        }

        $subject = __( 'Fixture Date Change', 'racketmanager' );
        if ( $delay ) {
            $subject .= ' ' . __( 'DELAY', 'racketmanager' );
        }
        if ( $round_name ) {
            $subject .= ' - ' . $round_name;
        }
        if ( $fixture->get_leg() ) {
            $subject .= ' - ' . __( 'Leg', 'racketmanager' ) . ' ' . $fixture->get_leg();
        }
        $subject .= ' - ' . $this->get_league_name( $league );

        $message_args['email_subject'] = $subject;
        $vars                          = $this->presenter->present_date_change_notification( $fixture, $this->fixture_data( $fixture, $message_args, false ), $message_args );
        $email_message                 = $this->view_renderer->render_to_string( 'email/match-date-change-notification', $vars );

        $this->mailer->send( $email_to, $subject, $email_message, $headers );
    }

    /**
     * Notifies the opposing team captain when a team withdraws from a fixture.
     *
     * @param Fixture $fixture Fixture containing the league, season, and home and away team details.
     * @param int     $team_id ID of the team that has withdrawn from the fixture.
     * @param string  $actor_name Display name for the From header; falls back to the current user when empty.
     *
     * @return void
     */
    public function notify_team_withdrawal( Fixture $fixture, int $team_id, string $actor_name = '' ): void {
        $league = $this->league_repository->find_by_id( $fixture->get_league_id() );
        if ( ! $league ) {
            return;
        }

        $comp_type   = $this->get_competition_type_string( $league->event->competition->type ?? 'league' );
        $admin_email = $this->option_service->get_confirmation_email( $comp_type );
        if ( empty( $admin_email ) ) {
            return;
        }

        $home_team = $this->team_repository->find_by_id( (int) $fixture->get_home_team() );
        $away_team = $this->team_repository->find_by_id( (int) $fixture->get_away_team() );

        if ( ! $home_team || ! $away_team ) {
            return;
        }

        $fixture_title = $home_team->get_name() . ' v ' . $away_team->get_name();
        $subject       = $this->option_service->get_site_name() . ' - ' . $this->get_league_name( $league ) . ' - ' . $fixture_title . ' - ' . __( 'Team withdrawn', 'racketmanager' );
        $headers       = array();
        $headers[]     = '' !== $actor_name ? 'From: ' . $actor_name . ' <' . $this->option_service->get_admin_email() . '>' : $this->get_from_user_email();
        $headers[]     = RACKETMANAGER_CC_EMAIL . ucfirst( $comp_type ) . ' Secretary <' . $admin_email . '>';

        $message_args = array(
            'fixture' => $fixture->get_id(),
            'team_id' => $team_id,
        );

        // Determine who to notify (the opponent of the withdrawn team).
        if ( $home_team->get_id() === $team_id ) {
            $email_to = $this->get_team_captain_email( (int) $away_team->get_id(), (int) $fixture->get_league_id(), (int) $fixture->get_season() );
        } else {
            $email_to = $this->get_team_captain_email( (int) $home_team->get_id(), (int) $fixture->get_league_id(), (int) $fixture->get_season() );
        }

        if ( ! empty( $email_to ) ) {
            $vars    = $this->presenter->present_team_withdrawn_notification( $fixture, $this->fixture_data( $fixture, $message_args ), $message_args );
            $message = $this->view_renderer->render_to_string( 'email/match-team-withdrawn', $vars );
            $this->mailer->send( $email_to, $subject, $message, $headers );
        }
    }

    /**
     * Sends fixture emails for all teams in the leagues associated with an event.
     *
     * @param Event $event Event containing competition details and league associations used to build fixture notifications.
     *
     * @return bool True if at least one fixture email was sent, false otherwise.
     */
    public function send_event_fixtures( Event $event ): bool {
        $message_sent      = false;
        $comp_type         = $this->get_competition_type_string( $event->competition->type ?? 'league' );
        $from_email        = $this->option_service->get_confirmation_email( $comp_type );
        $organisation_name = $this->option_service->get_site_name();
        $leagues           = $this->event_query()->get_leagues( $event );

        foreach ( $leagues as $league_item ) {
            $league = $this->league_repository->find_by_id( (int) $league_item->id );
            if ( ! $league ) {
                continue;
            }

            $teams = $this->league_query()->get_league_teams( $league, [ 'get_details' => true ] );

            foreach ( $teams as $team ) {
                if ( empty( $team->contactemail ) ) {
                    continue;
                }

                $matches = $this->league_query()->get_matches(
                    $league,
                    [
                        'final'   => '',
                        'team_id' => $team->id,
                    ]
                );

                $headers       = [];
                $headers[]     = 'From: ' . ucfirst( $comp_type ) . ' Secretary <' . $from_email . '>';
                $headers[]     = 'cc: ' . ucfirst( $comp_type ) . ' Secretary <' . $from_email . '>';
                $league_name   = $this->get_league_name( $league );
                $email_subject = $organisation_name . ' - ' . $league_name . ' - Season ' . ( $team->season ?? '' ) . ' - Fixtures - ' . ( $team->title ?? '' );
                $captain_name  = (string) ( $team->captain_name ?? '' );
                $email_to      = $captain_name . ' <' . $team->contactemail . '>';

                $club = isset( $team->club_id ) ? $this->club_repository->find_by_id( (int) $team->club_id ) : null;
                if ( isset( $club->match_secretary->email ) ) {
                    $headers[] = 'cc: ' . $club->match_secretary->display_name . ' <' . $club->match_secretary->email . '>';
                }

                $league_title_slug = Seo_Slug::encode( $league_name );
                $team_title_slug   = Seo_Slug::encode( $team->title ?? '' );
                $team_label        = __( 'team', 'racketmanager' );
                $action_url        = ( $this->option_service->get_site_url() ) . '/' . $comp_type . '/' . $league_title_slug . '/' . ( $team->season ?? '' ) . '/' . $team_label . '/' . $team_title_slug;

                $presented_matches = [];
                foreach ( $matches as $m ) {
                    $presented_matches[] = $this->presenter->present_send_fixtures_match( $m, (int) $team->id, $this->team_titles( $m ) );
                }

                $vars = [
                    'competition'   => $event->name ?? '',
                    'captain'       => $captain_name,
                    'season'        => $team->season ?? '',
                    'matches'       => $presented_matches,
                    'team'          => $team,
                    'action_url'    => $action_url,
                    'organisation'  => $organisation_name,
                    'site_url'      => $this->option_service->get_site_url(),
                    'contact_email' => $from_email,
                ];

                $email_message = $this->view_renderer->render_to_string( 'email/send-fixtures', $vars );

                $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
                $message_sent = true;
            }
        }

        return $message_sent;
    }

    /**
     * Normalise the competition type to string value.
     *
     * @param Competition_Type|string|null $type Competition type.
     * @return string
     */
    private function get_competition_type_string( mixed $type ): string {
        if ( $type instanceof BackedEnum ) {
            return (string) $type->value;
        }

        return (string) ( $type ?? 'league' );
    }

    /**
     * Retrieves the league name from an object or array value.
     *
     * @param mixed $league League data source containing a name or title value.
     *
     * @return string League name, or an empty string when no name can be determined.
     */
    private function get_league_name( mixed $league ): string {
        if ( is_object( $league ) ) {
            $league_name = method_exists( $league, 'get_name' ) ? (string) $league->get_name() : '';
            if ( '' === $league_name ) {
                $league_name = $league->name ?? $league->title ?? '';
            }

            return $league_name;
        }
        if ( is_array( $league ) ) {
            return (string) ( $league['name'] ?? $league['title'] ?? '' );
        }

        return '';
    }
}
