<?php
declare( strict_types=1 );

namespace Racketmanager\Services;

use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Domain\Result\Result;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Notifier_Interface;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Infrastructure\Wordpress\User_Favourite_Lookup;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;

/**
 * Coordinates fixture result processing and result-related notifications.
 *
 * Applies submitted results to fixtures, determines confirmation status according
 * to competition options and permissions, persists fixture changes, dispatches
 * recorded domain events, and notifies users who have favourited related leagues,
 * competitions, teams, or clubs.
 *
 * League-dependent behaviour is performed only when a league repository is
 * available and the fixture can be resolved to a league.
 */
class Result_Service implements Fixture_Result_Notifier_Interface {
    /**
     * @var Fixture_Repository_Interface
     */
    private Fixture_Repository_Interface $fixture_repository;

    /**
     * @var Team_Repository_Interface
     */
    private Team_Repository_Interface $team_repository;

    /**
     * @var Mailer_Interface
     */
    private Mailer_Interface $mailer;

    /**
     * League lookups by fixture league id; without a repository no league can be resolved.
     *
     * @var ?League_Repository_Interface
     */
    private ?League_Repository_Interface $league_repository;

    /**
     * @var Option_Service
     */
    private Option_Service $option_service;

    /**
     * @var Template_Renderer_Interface
     */
    private Template_Renderer_Interface $template_renderer;

    /**
     * Initialise the service with repositories, configuration, rendering, mailing, and optional event dispatching dependencies.
     *
     * @param Fixture_Repository_Interface           $fixture_repository Repository used to access fixture data.
     * @param Team_Repository_Interface              $team_repository Repository used to access team data.
     * @param Option_Service                         $option_service Service used to access option values.
     * @param Template_Renderer_Interface            $template_renderer Renderer used to generate message content from templates.
     * @param Mailer_Interface                       $mailer Mailer used to send generated messages.
     * @param Clock_Interface                        $clock Clock.
     * @param League_Repository_Interface|null       $league_repository Optional repository used to access league data.
     * @param Domain_Event_Dispatcher_Interface|null $event_dispatcher Optional dispatcher used to emit domain events.
     *
     * @return void
     */
    public function __construct(
        Fixture_Repository_Interface $fixture_repository,
        Team_Repository_Interface $team_repository,
        Option_Service $option_service,
        Template_Renderer_Interface $template_renderer,
        Mailer_Interface $mailer,
        private readonly Clock_Interface $clock,
        ?League_Repository_Interface $league_repository = null,
        private readonly ?Domain_Event_Dispatcher_Interface $event_dispatcher = null
    ) {
        $this->league_repository  = $league_repository;
        $this->fixture_repository = $fixture_repository;
        $this->team_repository    = $team_repository;
        $this->option_service     = $option_service;
        $this->template_renderer  = $template_renderer;
        $this->mailer             = $mailer;
    }

    /**
     * Find the league associated with a fixture.
     *
     * @param Fixture $fixture Fixture used to determine the league identifier.
     *
     * @return League|null League when found, or null when no valid league is available.
     */
    private function find_league( Fixture $fixture ): ?League {
        $league_id = (int) $fixture->get_league_id();
        if ( $league_id <= 0 || null === $this->league_repository ) {
            return null;
        }
        return $this->league_repository->find_by_id( $league_id );
    }

    /**
     * Applies a result to a fixture, determines confirmation status, persists the fixture, and dispatches related events.
     *
     * @param Fixture     $fixture Fixture to update with the result.
     * @param Result      $result Result details to apply to the fixture.
     * @param string|null $confirmed Optional confirmation status override.
     *
     * @return void
     * @throws Database_Operation_Exception When the aggregate persist rolls back or otherwise fails.
     */
    public function apply_to_fixture( Fixture $fixture, Result $result, ?string $confirmed = null ): void {
        $league              = $this->find_league( $fixture );
        $raw_type            = $league?->event?->competition?->type ?? 'league';
        $competition_type    = $raw_type instanceof Competition_Type ? $raw_type->value : (string) $raw_type;
        $rm_options          = $this->option_service->get_options();
        $result_confirmation = $rm_options[ $competition_type ]['resultConfirmation'] ?? 'manual';

        // Handle auto-confirmation and admin override.
        if ( null === $confirmed ) {
            $confirmed = $fixture->get_confirmed() ?: 'P';
        }

        // Only auto-confirm if it's an admin OR if we are updating an already actioned match.
        $is_already_actioned = 'Y' === $fixture->get_confirmed();
        $is_admin            = current_user_can( 'manage_racketmanager' );

        if ( ! $result->is_reset() && ( $is_admin || ( 'auto' === $result_confirmation && $is_already_actioned ) ) ) {
            $confirmed = 'Y';
        }

        if ( $result->is_reset() ) {
            $confirmed = null;
        }

        // 1. Update the fixture object with the result details.
        $fixture->record_result( $result, $this->clock->now() );
        $fixture->confirm_result( $confirmed, 'Y' === $confirmed ? current_time( 'mysql' ) : null );

        // 2. Persist to database (via Repository)
        $saved = $this->fixture_repository->save_with_rubbers( $fixture );
        if ( false === $saved ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is not HTML output.
            throw new Database_Operation_Exception( __( 'Unable to save result', 'racketmanager' ) );
        }
        $this->dispatch_events_for_fixture( $fixture );
    }

    /**
     * Dispatch domain events recorded by the fixture.
     *
     * @param Fixture $fixture Fixture whose pending domain events should be dispatched.
     *
     * @return void
     */
    private function dispatch_events_for_fixture( Fixture $fixture ): void {
        if ( null === $this->event_dispatcher || ! $fixture->has_domain_events() ) {
            return;
        }

        foreach ( $fixture->pull_domain_events() as $event ) {
            $this->event_dispatcher->dispatch( $event );
        }
    }

    /**
     * Notifies users who have favourited the fixture's related league, competition, teams, or clubs about a result.
     *
     * @param Fixture $fixture Fixture used to determine the league, teams, clubs, and notification content.
     *
     * @return void
     */
    public function notify_favourites( Fixture $fixture ): void {
        $league = $this->find_league( $fixture );
        if ( ! $league ) {
            return;
        }

        $home_team = $this->team_repository->find_by_id( (int) $fixture->get_home_team() );
        $away_team = $this->team_repository->find_by_id( (int) $fixture->get_away_team() );

        $favourited_users = $this->get_favourited_users( $league, $home_team, $away_team );
        if ( empty( $favourited_users ) ) {
            return;
        }

        $this->send_favourite_notifications( $favourited_users, $fixture, $league, $home_team, $away_team );
    }

    /**
     * Collects unique user IDs who have favourited the league, competition, teams, or clubs.
     *
     * @param League    $league    The league entity.
     * @param Team|null $home_team The home team entity, if available.
     * @param Team|null $away_team The away team entity, if available.
     *
     * @return array List of unique user IDs.
     */
    private function get_favourited_users( League $league, ?Team $home_team, ?Team $away_team ): array {
        $user_ids = array_merge(
            User_Favourite_Lookup::find_user_ids( 'league', (string) $league->id ),
            User_Favourite_Lookup::find_user_ids( 'competition', (string) $league->event->id ),
            $this->get_team_and_club_favourite_users( $home_team ),
            $this->get_team_and_club_favourite_users( $away_team )
        );

        return array_values( array_unique( $user_ids, SORT_REGULAR ) );
    }

    /**
     * Collects user IDs who have favourited a team and its parent club.
     *
     * @param Team|null $team The team entity, or null if not found.
     *
     * @return array List of user IDs.
     */
    private function get_team_and_club_favourite_users( ?Team $team ): array {
        if ( ! $team ) {
            return [];
        }

        $users = User_Favourite_Lookup::find_user_ids( 'team', (string) $team->get_id() );
        if ( $team->get_club_id() ) {
            $users = array_merge( $users, User_Favourite_Lookup::find_user_ids( 'club', (string) $team->get_club_id() ) );
        }

        return $users;
    }

    /**
     * Sends favourite result notification emails to each recipient.
     *
     * @param array     $user_ids  List of favourited user IDs.
     * @param Fixture   $fixture   The fixture whose result was recorded.
     * @param League    $league    The league associated with the fixture.
     * @param Team|null $home_team The home team entity.
     * @param Team|null $away_team The away team entity.
     *
     * @return void
     */
    private function send_favourite_notifications(
        array $user_ids,
        Fixture $fixture,
        League $league,
        ?Team $home_team,
        ?Team $away_team
    ): void {
        $raw_type         = $league->event->competition->type ?? 'league';
        $competition_type = $raw_type instanceof Competition_Type ? $raw_type->value : (string) $raw_type;
        $from_email       = $this->option_service->get_confirmation_email( $competition_type );
        $headers          = [ RACKETMANAGER_FROM_EMAIL . ucfirst( $competition_type ) . ' Secretary <' . $from_email . '>' ];

        $site_name     = $this->option_service->get_site_name();
        $site_url      = $this->option_service->get_site_url();
        $email_subject = $site_name . ' - ' . $league->title . ' Result Notification';
        $favourite_url = $site_url . '/member-account/favourites';
        $match_url     = $site_url . '/fixture/' . $fixture->get_id();

        foreach ( $user_ids as $user ) {
            $user_details = get_userdata( $user );
            if ( ! $user_details ) {
                continue;
            }

            $email_to      = $user_details->display_name . ' <' . $user_details->user_email . '>';
            $email_message = $this->template_renderer->render(
                'favourite-notification',
                [
                    'email_subject' => $email_subject,
                    'from_email'    => $from_email,
                    'match_url'     => $match_url,
                    'favourite_url' => $favourite_url,
                    'organisation'  => $site_name,
                    'user'          => $user_details,
                    'fixture'       => $fixture,
                    'league'        => $league,
                    'home_team'     => $home_team,
                    'away_team'     => $away_team,
                ],
                'email'
            );

            $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
        }
    }
}
