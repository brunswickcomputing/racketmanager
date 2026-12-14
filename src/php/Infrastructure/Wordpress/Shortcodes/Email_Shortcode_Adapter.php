<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Shortcodes;

use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\Event_Factory;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\League_Factory;
use BackedEnum;
use Racketmanager\Application\Fixture\DTO\Fixture_Presentation_Row;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Team\Team_Factory;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Email_Shortcode_Presenter_Interface;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler;
use function __;
use function is_array;
use function is_object;
use function method_exists;
use function shortcode_atts;

/**
 * Driving adapter for Email and Notification template shortcodes.
 */
readonly class Email_Shortcode_Adapter implements Shortcode_Adapter_Interface {
    /**
     * Initialises the email shortcode handler with required repositories, services, presenter, renderer, and optional query vars provider.
     *
     * @param Fixture_Repository_Interface         $fixture_repository Fixture repository.
     * @param Email_Shortcode_Presenter_Interface  $presenter Email shortcode presenter.
     * @param Shortcode_Template_Renderer          $template_renderer Shortcode template renderer.
     * @param Event_Query_Service                  $event_query_service Event query service.
     * @param League_Query_Service                 $league_query_service League query service.
     * @param Team_Repository_Interface            $team_repository Team repository.
     * @param League_Repository_Interface          $league_repository League repository.
     * @param Event_Repository_Interface           $event_repository Event repository.
     * @param Competition_Repository_Interface     $competition_repository Competition repository.
     * @param Get_Fixture_Presentation_Row_Handler $fixture_row_handler Fixture row query handler.
     * @param Tournament_Lookup_Interface          $tournament_lookup Tournament lookup.
     *
     * @return void
     */
    public function __construct(
        private Fixture_Repository_Interface $fixture_repository,
        private Email_Shortcode_Presenter_Interface $presenter,
        private Shortcode_Template_Renderer $template_renderer,
        private Event_Query_Service $event_query_service,
        private League_Query_Service $league_query_service,
        private Team_Repository_Interface $team_repository,
        private League_Repository_Interface $league_repository,
        private Event_Repository_Interface $event_repository,
        private Competition_Repository_Interface $competition_repository,
        private Get_Fixture_Presentation_Row_Handler $fixture_row_handler,
        private Tournament_Lookup_Interface $tournament_lookup
    ) {
    }

    /**
     * Resolve the tournament the presenter needs, when the notification is for a tournament.
     *
     * @param array $args Shortcode arguments.
     *
     * @return object|null Tournament, or null when not a tournament notification.
     * @throws Tournament_Not_Found_Exception Tournament not found.
     */
    private function resolve_tournament_by_type( array $args ): ?object {
        $type = $args['competition_type'] ?? '';
        $type = $type instanceof BackedEnum ? (string) $type->value : (string) $type;

        return 'tournament' === $type ? $this->tournament_lookup->get_tournament( $args['tournament'] ?? false ) : null;
    }

    /**
     * Resolve the tournament for a fixture whose competition is a tournament.
     *
     * @param Fixture_Presentation_Row $row Fixture row.
     *
     * @return object|null Tournament, or null when the fixture is not a tournament match.
     * @throws Tournament_Not_Found_Exception Tournament not found.
     */
    private function resolve_tournament_for_row( Fixture_Presentation_Row $row ): ?object {
        $competition = $row->competition;
        if ( ! $competition || empty( $competition->is_tournament ) ) {
            return null;
        }

        return $this->tournament_lookup->get_tournament( ( $competition->id ?? '' ) . ',' . ( $row->fixture->get_season() ?? '' ), 'shortcode' );
    }

    /**
     * [match-notification match=ID id=ID template=X tournament=ID competition=ID emailfrom=X round=X competition_type=X]
     *
     * @param array|string $atts Shortcode attributes.
     *
     * @return string Rendered match notification email content or alert message.
     */
    public function show_match_notification( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'match'            => '',
                'id'               => '',
                'template'         => '',
                'tournament'       => false,
                'competition'      => '',
                'emailfrom'        => '',
                'round'            => '',
                'competition_type' => '',
            ],
            is_array( $atts ) ? $atts : []
        );

        $fixture = $this->resolve_fixture( $args['match'] ?: $args['id'] );
        if ( ! $fixture ) {
            return $this->template_renderer->render_alert( __( 'Match not found', 'racketmanager' ) );
        }

        try {
            $vars = $this->presenter->present_match_notification( $this->fixture_row_handler->handle( $fixture ), $args, $this->resolve_tournament_by_type( $args ) );
        } catch ( Tournament_Not_Found_Exception $e ) {
            return $this->template_renderer->render_alert( $e->getMessage() );
        }

        $template = ! empty( $args['template'] ) ? $args['template'] : ( $vars['template'] ?? '' );
        $filename = ! empty( $template ) ? 'match-notification-' . $template : 'match-notification';

        return $this->template_renderer->render( $filename, $vars, 'email' );
    }

    /**
     * Resolve fixture entity from shortcode attribute value or identifier.
     *
     * @param mixed $match Fixture entity, object with id, or numeric/string ID.
     *
     * @return Fixture|null Resolved Fixture entity or null if not found.
     */
    private function resolve_fixture( mixed $match ): ?Fixture {
        if ( $match instanceof Fixture ) {
            return $match;
        }

        $match_id = (int) ( is_object( $match ) ? ( $match->id ?? 0 ) : $match );

        return $match_id > 0 ? $this->fixture_repository->find_by_id( $match_id ) : null;
    }

    /**
     * [result-notification match=ID template=X league=X round=X complete=X errors=X match_day=X from_email=X challenge=X]
     *
     * @param array|string $atts shortcode attributes.
     */
    public function show_result_notification( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'match'      => '',
                'id'         => '',
                'template'   => '',
                'league'     => false,
                'round'      => false,
                'complete'   => false,
                'errors'     => false,
                'match_day'  => '',
                'from_email' => false,
                'challenge'  => false,
            ],
            is_array( $atts ) ? $atts : []
        );

        $fixture = $this->resolve_fixture( $args['match'] ?: $args['id'] );
        if ( ! $fixture ) {
            return $this->template_renderer->render_alert( __( 'Match not found', 'racketmanager' ) );
        }

        $vars     = $this->presenter->present_result_notification( $this->fixture_row_handler->handle( $fixture ), $args );
        $filename = ! empty( $args['template'] ) ? 'result-notification-' . $args['template'] : 'result-notification';

        return $this->template_renderer->render( $filename, $vars, 'email' );
    }

    /**
     * [result-notification-captain match=ID template=X outstanding=X time_period=X override=X from_email=X confirmation_required=X confirmation_timeout=X timeout=X penalty=X]
     *
     * @param array|string $atts shortcode attributes.
     */
    public function show_captain_result_notification( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'match'                 => '',
                'id'                    => '',
                'template'              => '',
                'outstanding'           => false,
                'time_period'           => false,
                'override'              => false,
                'from_email'            => false,
                'confirmation_required' => false,
                'confirmation_timeout'  => false,
                'timeout'               => false,
                'penalty'               => false,
            ],
            is_array( $atts ) ? $atts : []
        );

        $fixture = $this->resolve_fixture( $args['match'] ?: $args['id'] );
        if ( ! $fixture ) {
            return $this->template_renderer->render_alert( __( 'Match not found', 'racketmanager' ) );
        }

        $vars     = $this->presenter->present_captain_result_notification( $this->fixture_row_handler->handle( $fixture, false, false, false ), $args );
        $filename = ! empty( $args['template'] ) ? 'result-notification-' . $args['template'] : 'result-notification';

        return $this->template_renderer->render( $filename, $vars, 'email' );
    }


    /**
     * [result-outstanding-notification match=ID template=X time_period=X timeout=X penalty=X from_email=X]
     *
     * @param array|string $atts shortcode attributes.
     */
    public function show_result_outstanding_notification( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'match'       => '',
                'id'          => '',
                'template'    => '',
                'time_period' => false,
                'timeout'     => false,
                'penalty'     => false,
                'from_email'  => null,
            ],
            is_array( $atts ) ? $atts : []
        );

        $fixture = $this->resolve_fixture( $args['match'] ?: $args['id'] );
        if ( ! $fixture ) {
            return $this->template_renderer->render_alert( __( 'Match not found', 'racketmanager' ) );
        }

        try {
            $row  = $this->fixture_row_handler->handle( $fixture );
            $vars = $this->presenter->present_result_outstanding_notification( $row, $args, $this->resolve_tournament_for_row( $row ) );
        } catch ( Tournament_Not_Found_Exception $e ) {
            return $this->template_renderer->render_alert( $e->getMessage() );
        }

        $template = $vars['template'] ?? ( $args['template'] ?? '' );
        $filename = ! empty( $template ) ? 'match-result-pending-' . $template : 'match-result-pending';

        return $this->template_renderer->render( $filename, $vars, 'email' );
    }

    /**
     * [club-player-notification club=X action=X player=X requestor=X btm=X template=X]
     *
     * @param array|string $atts shortcode attributes.
     */
    public function show_club_player_notification( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'club'      => '',
                'action'    => false,
                'player'    => false,
                'requestor' => false,
                'btm'       => false,
                'template'  => '',
            ],
            is_array( $atts ) ? $atts : []
        );

        $vars     = $this->presenter->present_club_player_notification( $args );
        $filename = ! empty( $args['template'] ) ? 'club-player-notification-' . $args['template'] : 'club-player-notification';

        return $this->template_renderer->render( $filename, $vars, 'email' );
    }

    /**
     * [match_date_change_notification match=ID template=X tournament=X competition=X emailfrom=X round=X competition_type=X original_date=X new_date=X delay=X email_subject=X]
     *
     * @param array|string $atts shortcode attributes.
     */
    public function show_match_date_change_notification( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'match'            => '',
                'id'               => '',
                'template'         => '',
                'tournament'       => false,
                'competition'      => '',
                'emailfrom'        => '',
                'round'            => '',
                'competition_type' => '',
                'original_date'    => '',
                'new_date'         => '',
                'delay'            => false,
                'email_subject'    => '',
            ],
            is_array( $atts ) ? $atts : []
        );

        $fixture = $this->resolve_fixture( $args['match'] ?: $args['id'] );
        if ( ! $fixture ) {
            return $this->template_renderer->render_alert( __( 'Match not found', 'racketmanager' ) );
        }

        try {
            $vars = $this->presenter->present_match_date_change_notification( $this->fixture_row_handler->handle( $fixture, false, false, false ), $args, $this->resolve_tournament_by_type( $args ) );
        } catch ( Tournament_Not_Found_Exception $e ) {
            return $this->template_renderer->render_alert( $e->getMessage() );
        }

        $filename = ! empty( $args['template'] ) ? 'match-date-change-notification-' . $args['template'] : 'match-date-change-notification';

        return $this->template_renderer->render( $filename, $vars, 'email' );
    }

    /**
     * [withdrawn-team team=ID league=ID season=X subject=X from=X template=X]
     *
     * @param array|string $atts shortcode attributes.
     */
    public function show_team_withdrawn( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'team'     => false,
                'league'   => false,
                'season'   => false,
                'subject'  => false,
                'from'     => false,
                'template' => '',
            ],
            is_array( $atts ) ? $atts : []
        );

        $context = $this->resolve_team_withdrawn_context( $args );
        if ( is_string( $context ) ) {
            return $this->template_renderer->render_alert( $context );
        }

        [ $team, $league, $season ] = $context;

        if ( method_exists( $league, 'set_season' ) ) {
            $this->league_query_service->set_season( $league, $season );
        }

        $vars     = $this->presenter->present_team_withdrawn_email( $team, $league, $season, $args );
        $filename = ! empty( $args['template'] ) ? 'team-withdrawn-' . $args['template'] : 'team-withdrawn';

        return $this->template_renderer->render( $filename, $vars, 'email' );
    }
    /**
     * Resolves the team, league, and season context for a team withdrawn notification.
     *
     * @param array $args Context arguments containing team, league, and season values.
     *
     * @return array|string Array containing the resolved team, resolved league, and season string, or an error message on failure.
     */
    /**
     * Resolves the team, league, and season context for a team withdrawn notification.
     *
     * @param array $args Context arguments containing team, league, and season values.
     *
     * @return array{0: Team, 1: League, 2: string}|string Array containing the resolved team, resolved league, and season string, or an error message on failure.
     */
    private function resolve_team_withdrawn_context( array $args ): array|string {
        $team   = $args['team'] ? $this->resolve_team( $args['team'] ) : null;
        $league = ( $team && $args['league'] ) ? $this->resolve_league( $args['league'] ) : null;

        $error = match ( true ) {
            ! $args['team']   => __( 'Team not supplied', 'racketmanager' ),
            ! $team           => __( 'Team not found', 'racketmanager' ),
            ! $args['league'] => __( 'League not supplied', 'racketmanager' ),
            ! $league         => __( 'League not found', 'racketmanager' ),
            ! $args['season'] => __( 'Season not supplied', 'racketmanager' ),
            default           => null,
        };

        return $error ?? [ $team, $league, (string) $args['season'] ];
    }


    /**
     * [withdrawn-team-match is_tournament=X event=X emailfrom=X round=X subject=X template=X]
     *
     * @param array|string $atts shortcode attributes.
     */
    public function show_withdrawn_team_match( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'id'            => '',
                'template'      => '',
                'is_tournament' => false,
                'event'         => '',
                'emailfrom'     => '',
                'round'         => '',
                'subject'       => null,
            ],
            is_array( $atts ) ? $atts : []
        );

        $vars     = $this->presenter->present_withdrawn_team_match( $args );
        $filename = ! empty( $args['template'] ) ? 'match-team-withdrawn-' . $args['template'] : 'match-team-withdrawn';

        return $this->template_renderer->render( $filename, $vars, 'email' );
    }

    /**
     * [event-constitution id=ID season=X template=X]
     *
     * @param array|string $atts shortcode attributes.
     */
    public function show_event_constitution( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'id'       => false,
                'season'   => null,
                'template' => '',
            ],
            is_array( $atts ) ? $atts : []
        );

        $event_id = $args['id'];
        $event    = $event_id ? $this->resolve_event( $event_id ) : null;
        if ( ! $event ) {
            return $this->template_renderer->render_alert( __( 'Event not found', 'racketmanager' ) );
        }

        if ( $event instanceof Event ) {
            $event->set_leagues( $this->event_query_service->get_leagues( $event ) );
        }
        if ( method_exists( $event, 'set_season' ) && null !== $args['season'] ) {
            $event->set_season( (string) $args['season'] );
        }

        $vars     = $this->presenter->present_event_constitution( $event );
        $filename = ! empty( $args['template'] ) ? 'constitution-' . $args['template'] : 'constitution';

        return $this->template_renderer->render( $filename, $vars, 'event' );
    }

    /**
     * Resolve a team from a shortcode value (legacy `get_team()` shape): entity passthrough,
     * raw object → Team, id or title → repository.
     *
     * @param mixed $team Shortcode value to resolve as a Team entity.
     *
     * @return ?Team Resolved Team entity or null if not found.
     */
    private function resolve_team( mixed $team ): ?Team {
        if ( $team instanceof Team ) {
            return $team;
        }
        if ( is_object( $team ) ) {
            return Team_Factory::from_object( $team );
        }
        return $this->team_repository->find_by_id( is_numeric( $team ) ? (int) $team : (string) $team );
    }

    /**
     * Resolve a league from a shortcode value (legacy `get_league()` shape): entity passthrough,
     * raw object → League_Factory (+ event via embedded object or event_id, + set_season), id or name → repository.
     *
     * @param mixed $league Shortcode value to resolve as a League entity.
     *
     * @return ?League Resolved League entity or null if not found.
     */
    private function resolve_league( mixed $league ): ?League {
        if ( $league instanceof League ) {
            return $league;
        }
        if ( is_object( $league ) ) {
            $event = null;
            if ( isset( $league->event ) && is_object( $league->event ) ) {
                $event = $league->event instanceof Event ? $league->event : Event_Factory::from_object( $league->event );
            } elseif ( ! empty( $league->event_id ) ) {
                $event = $this->event_repository->find_by_id( (int) $league->event_id );
            }
            $resolved = League_Factory::from_object( $league, $event );
            if ( $resolved ) {
                $this->league_query_service->set_season( $resolved, false, true );
            }
            return $resolved;
        }
        return is_numeric( $league ) ? $this->league_repository->find_by_id( (int) $league ) : $this->league_repository->find_by_name( (string) $league );
    }

    /**
     * Resolve an event from a shortcode value (legacy `get_event()` shape): entity passthrough,
     * raw object → Event, id → repository.
     *
     * @param mixed $event Shortcode value to resolve as an Event entity.
     *
     * @return ?Event Resolved Event entity or null if not found.
     */
    private function resolve_event( mixed $event ): ?Event {
        if ( $event instanceof Event ) {
            return $event;
        }
        if ( is_object( $event ) ) {
            $competition = null;
            if ( isset( $event->competition ) && $event->competition instanceof Competition ) {
                $competition = $event->competition;
            } elseif ( ! empty( $event->competition_id ) ) {
                $competition = $this->competition_repository->find_by_id( (int) $event->competition_id );
            }
            return Event_Factory::from_object( $event, $competition );
        }
        return $this->event_repository->find_by_id( is_numeric( $event ) ? (int) $event : $event );
    }
}
