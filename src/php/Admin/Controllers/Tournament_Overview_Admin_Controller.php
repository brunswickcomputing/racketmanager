<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Entry_Link_Presenter;
use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Tournament_Overview_Page_View_Model;
use Racketmanager\Domain\DTO\Admin\Overview\Tournament_Overview_Action_Request_DTO;
use Racketmanager\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Services\Admin\Overview\Tournament_Overview_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Tournament_Service;

/**
 * Builds the tournament overview admin page response.
 *
 * Coordinates tournament lookup, overview data assembly, submitted overview actions, entry categorisation,
 * and admin message mapping before returning the view model payload for the tournament overview screen.
 */
final readonly class Tournament_Overview_Admin_Controller {

    /**
     * Initialises the instance with the services required to handle tournament overview actions.
     *
     * @param Tournament_Service                    $tournament_service Provides tournament-related operations.
     * @param Tournament_Overview_Action_Dispatcher $dispatcher Dispatches overview actions.
     * @param Action_Guard_Interface                $action_guard Validates whether actions may be performed.
     * @param Admin_Entry_Link_Presenter            $entry_link_presenter Builds admin entry links.
     *
     * @return void
     */
    public function __construct(
        private Tournament_Service $tournament_service,
        private Tournament_Overview_Action_Dispatcher $dispatcher,
        private Action_Guard_Interface $action_guard,
        private Admin_Entry_Link_Presenter $entry_link_presenter,
    ) {
    }

    /**
     * Builds the tournament overview page data from request input.
     *
     * Dispatches any submitted overview action before composing the view model, which may mutate tournament-related state.
     *
     * @param array<string, mixed> $query Query parameters, including an optional `tournament` identifier.
     * @param array<string, mixed> $post Submitted form data used to process overview actions.
     *
     * @return array{view_model: Tournament_Overview_Page_View_Model, message?: string, message_type?: string} Page data for rendering the overview.
     *
     * @throws Tournament_Not_Found_Exception If the requested tournament cannot be found.
     */
    public function overview_page( array $query, array $post ): array {
        $tournament_id = isset( $query['tournament'] ) ? intval( $query['tournament'] ) : null;

        try {
            $tournament = $this->tournament_service->get_tournament( $tournament_id );
            $overview   = $this->tournament_service->get_tournament_overview( $tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }

        $dto           = new Tournament_Overview_Action_Request_DTO( $tournament_id, $post );
        $action_result = $this->dispatcher->handle( $dto );
        $message       = $action_result->message;
        $message_type  = Admin_Message_Mapper::to_legacy( $action_result->message_type );

        $events = $this->tournament_service->get_leagues_by_event_for_tournament( $tournament_id );
        $tab    = 'overview';

        $categorized_entries = $this->tournament_service->get_categorized_players_for_tournament( $tournament_id );
        $player_entry_urls   = $this->entry_link_presenter->player_entry_urls( $tournament, $categorized_entries );

        $vm = new Tournament_Overview_Page_View_Model(
            tournament: $tournament,
            overview: $overview,
            events: $events,
            tab: $tab,
            confirmed_entries: $categorized_entries['confirmed'],
            unpaid_entries: $categorized_entries['unpaid'],
            pending_entries: $categorized_entries['pending'],
            withdrawn_entries: $categorized_entries['withdrawn'],
            player_entry_urls: $player_entry_urls,
            refund_entries: $categorized_entries['refund'],
        );

        $result = array(
            'view_model' => $vm,
        );

        if ( null !== $message ) {
            $result['message']      = $message;
            $result['message_type'] = $message_type;
        }

        return $result;
    }
}
