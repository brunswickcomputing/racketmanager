<?php
declare( strict_types=1 );
/**
 * Finances Charges Admin Controller
 *
 * Handles display and bulk deletion of charges.
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Finances_Charges_Page_View_Model;
use Racketmanager\Presentation\Presenters\Invoice_Presenter;
use Racketmanager\Application\Admin\Ports\Finance_Charge_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Finder_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Competition\Ports\Season_Service_Interface;

/**
 * Finances Charges Admin Controller.
 */
final readonly class Finances_Charges_Admin_Controller {

    /**
     * Construct.
     *
     * @param Charge_Service_Interface                   $charge_service Charge service.
     * @param Invoice_Query_Service_Interface            $invoice_service Invoice query service.
     * @param Competition_Finder_Interface               $competition_finder Competition finder.
     * @param Season_Service_Interface                   $season_service Season service.
     * @param Finance_Charge_Action_Dispatcher_Interface $finance_charge_dispatcher Finance charge dispatcher.
     * @param Action_Guard_Interface                     $action_guard Action guard.
     * @param Invoice_Presenter                          $invoice_presenter Invoice presenter.
     */
    public function __construct(
        private Charge_Service_Interface $charge_service,
        private Invoice_Query_Service_Interface $invoice_service,
        private Competition_Finder_Interface $competition_finder,
        private Season_Service_Interface $season_service,
        private Finance_Charge_Action_Dispatcher_Interface $finance_charge_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Invoice_Presenter $invoice_presenter,
    ) {
    }

    /**
     * @param array<string, mixed> $query Query.
     * @param array<string, mixed> $post Post.
     *
     * @return array{view_model?: Finances_Charges_Page_View_Model, redirect?: string, message?: string, message_type?: bool|string, flash_data?: array<string, mixed>}
     */
    public function charges_page( array $query, array $post ): array {
        if ( isset( $post['doChargesDel'] ) && isset( $post['action'] ) && 'delete' === $post['action'] ) {
            $result = $this->finance_charge_dispatcher->handle( $query, $post );

            $extra_args = array();
            if ( null !== $result->tab_override && '' !== $result->tab_override ) {
                $extra_args['tab'] = $result->tab_override;
            }
            $extra_args = array_merge( $extra_args, $result->query_params );

            $redirect = Admin_Redirect_Url_Builder::finances_screen( $query, $extra_args );

            return array(
                'redirect'     => $redirect,
                'message'      => $result->message,
                'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
                'flash_data'   => $result->flash_data,
            );
        }

        $this->action_guard->assert_capability( 'edit_leagues' );

        $competition_id = isset( $query['competition'] ) ? intval( $query['competition'] ) : null;
        $season         = isset( $query['season'] ) ? intval( $query['season'] ) : null;

        $args = array();
        if ( $competition_id ) {
            $args['competition'] = $competition_id;
        }
        if ( $season ) {
            $args['season'] = $season;
        }

        $finance_charges = $this->charge_service->get_charges_by_criteria( $args );
        $competitions    = $this->competition_finder->get_all();
        $seasons         = $this->season_service->get_all_seasons();

        $currency_code = $this->invoice_service->get_currency()->value;
        $vm            = $this->invoice_presenter->present_admin_charges_list(
            charges: $finance_charges,
            competitions: $competitions,
            seasons: $seasons,
            competition_id: $competition_id,
            season: $season ? (string) $season : null,
            tab: 'charges',
            currency_code: $currency_code,
        );

        return array(
            'view_model' => $vm,
        );
    }
}
