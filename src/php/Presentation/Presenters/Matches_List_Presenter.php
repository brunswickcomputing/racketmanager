<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Application\Matches\DTOs\Match_List_Result;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Exceptions\Template_Not_Found_Exception;
use Racketmanager\Presentation\View_Models\Matches_List_View_Model;
use Racketmanager\Presentation\View_Models\Tournament_Match_Card_View_Model;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Public_Api;
use Throwable;

/**
 * Presents match listing results ([dailymatches], [latest_results]) as grouped view models
 * and renders them through the view renderer (theme overrides supported).
 */
readonly class Matches_List_Presenter {
    /**
     * Constructor
     *
     * @param Competition_Event_Lookup_Interface        $competition_service   competition service.
     * @param Team_Service_Interface                    $team_service          team service.
     * @param View_Renderer_Interface                   $renderer              view renderer interface.
     * @param Tournament_Presenter                      $tournament_presenter  tournament presenter.
     * @param Club_Presenter                            $club_presenter        club presenter.
     * @param Player_Presenter                          $player_presenter      player presenter.
     * @param Fixture_Link_Service_Interface|null       $link_service          fixture link service.
     * @param Fixture_Permission_Service_Interface|null $permission_service    fixture permission service.
     * @param Rubber_Repository_Interface|null          $rubber_repository     rubber repository interface.
     */
    public function __construct(
        private Competition_Event_Lookup_Interface $competition_service,
        private Team_Service_Interface $team_service,
        private View_Renderer_Interface $renderer,
        private Tournament_Presenter $tournament_presenter,
        private Club_Presenter $club_presenter,
        private Player_Presenter $player_presenter,
        private ?Fixture_Link_Service_Interface $link_service = null,
        private ?Fixture_Permission_Service_Interface $permission_service = null,
        private ?Rubber_Repository_Interface $rubber_repository = null
    ) {}

    /**
     * @param Match_List_Result $result output of the match list query.
     * @param string            $template template name.
     * @param int               $post_id post ID.
     * @param string            $form_action form action.
     *
     * @return Matches_List_View_Model
     */
    public function present_daily( Match_List_Result $result, string $template, int $post_id = 0, string $form_action = '' ): Matches_List_View_Model {
        return new Matches_List_View_Model(
            template: '' !== $template ? 'matches-' . $template : 'matches-daily',
            matches_list: $this->group_by_league( $result->fixtures ),
            match_date: $result->match_date ?? gmdate( 'Y-m-d' ),
            post_id: $post_id,
            form_action: $form_action
        );
    }

    /**
     * @param Match_List_Result $result output of the match list query.
     * @param string            $template template name.
     * @param int               $header_level header level.
     *
     * @return Matches_List_View_Model
     */
    public function present_latest_results( Match_List_Result $result, string $template, int $header_level ): Matches_List_View_Model {
        return new Matches_List_View_Model(
            template: '' !== $template ? 'matches-' . $template : 'matches-results',
            matches_list: $this->group_by_league( $result->fixtures ),
            header_level: $header_level
        );
    }

    /**
     * @param Matches_List_View_Model $vm view model.
     *
     * @return string
     * @throws Throwable Error rendering the view.
     */
    public function render( Matches_List_View_Model $vm ): string {
        $vars = array_merge(
            [
                'club_presenter'   => $this->club_presenter,
                'player_presenter' => $this->player_presenter,
            ],
            $vm->template_vars()
        );

        $level = ob_get_level();
        try {
            return $this->renderer->render_to_string( $vm->template, $vm, $vars );
        } catch ( Template_Not_Found_Exception ) {
            $this->restore_buffer_level( $level );
            /* translators: %1$s: template %2$s: directory */
            $msg = sprintf( __( 'Could not load template %1$s.php from %2$s directory', 'racketmanager' ), $vm->template, 'templates' );

            return Public_Api::show_alert( $msg, 'danger' );
        } catch ( Throwable $e ) {
            $this->restore_buffer_level( $level );
            throw $e;
        }
    }

    /**
     * Wraps fixtures in presentation adapters (links, permissions, teams) and groups them by league name.
     *
     * @param array $fixtures Fixture entities.
     *
     * @return array<string, array<Fixture_Presentation_Adapter|Tournament_Match_Card_View_Model>>
     */
    public function group_by_league( array $fixtures ): array {
        $matches_list = [];
        foreach ( $fixtures as $fixture ) {
            if ( $fixture instanceof Fixture && $this->tournament_presenter->is_tournament_competition_match( $fixture ) ) {
                $league                 = $fixture->get_league();
                $title                  = $this->league_title( $league );
                $key                    = '' !== $title ? $title : (string) $fixture->get_league_id();
                $matches_list[ $key ][] = $this->tournament_presenter->present_match_card( $fixture, null, null, 'list', false, true );
                continue;
            }

            $match = Fixture_Presentation_Adapter::from_fixture(
                $fixture,
                $this->competition_service,
                $this->team_service,
                $this->link_service,
                $this->permission_service,
                rubber_repository: $this->rubber_repository
            );

            $matches_list[ $this->league_key( $match ) ][] = $match;
        }

        // Tournament fixtures are rendered by templates/tournament/match.php from pre-built match cards.
        foreach ( $matches_list as $key => $matches ) {
            $matches_list[ $key ] = $this->tournament_presenter->present_match_group(
                $key,
                $matches,
                null,
                [
                    'show_header' => false,
                    'matches_key' => 'league',
                ]
            );
        }

        return $matches_list;
    }

    /**
     * @param Fixture_Presentation_Adapter $match match presentation adapter.
     *
     * @return string
     */
    private function league_key( Fixture_Presentation_Adapter $match ): string {
        $title = (string) ( ( isset( $match->league ) && method_exists( $match->league, 'get_name' ) )
        ? $match->league->get_name()
        : ( $match->league->name ?? $match->league->title ?? '' ) );
        if ( '' === $title && ! empty( $match->league_id ) ) {
            $league = $this->competition_service->find_league_by_id( (int) $match->league_id );
            $title  = $this->league_name( $league );
        }

        return $title;
    }

    /**
     * @param int $level buffer level.
     *
     * @return void
     */
    private function restore_buffer_level( int $level ): void {
        while ( ob_get_level() > $level ) {
            ob_end_clean();
        }
    }

    /**
     * Resolve a league display name from a league object (or non-object), falling back to ''.
     *
     * @param mixed $league League entity, legacy object, or null.
     *
     * @return string
     */
    private function league_name( mixed $league ): string {
        if ( ! is_object( $league ) ) {
            return '';
        }
        if ( method_exists( $league, 'get_name' ) ) {
            return (string) $league->get_name();
        }

        return (string) ( $league->name ?? $league->title ?? '' );
    }

    /**
     * League title.
     *
     * @param mixed $league League.
     *
     * @return string
     */
    private function league_title( mixed $league ): string {
        return $this->league_name( $league );
    }
}
