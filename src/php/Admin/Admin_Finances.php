<?php
declare( strict_types=1 );

namespace Racketmanager\Admin;

use Racketmanager\Admin\Controllers\Finances_Charge_Admin_Controller;
use Racketmanager\Admin\Controllers\Finances_Charges_Admin_Controller;
use Racketmanager\Admin\Controllers\Finances_Home_Admin_Controller;
use Racketmanager\Admin\Controllers\Finances_Invoice_Admin_Controller;
use Racketmanager\Admin\Controllers\Finances_Invoices_Admin_Controller;
use Racketmanager\Admin\View_Models\Finances_Charge_Page_View_Model;
use Racketmanager\Admin\View_Models\Finances_Charges_Page_View_Model;
use Racketmanager\Admin\View_Models\Finances_Invoice_Page_View_Model;
use Racketmanager\Admin\View_Models\Finances_Invoices_Page_View_Model;
use Racketmanager\Domain\Finance\Exceptions\Charge_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter;
use Racketmanager\Application\Admin\Ports\Admin_Message_Service_Interface;
use Racketmanager\Application\Admin\Ports\Controller_Locator_Interface;
use Throwable;

/**
 * RacketManager finances administration functions
 * Class to implement RacketManager Administration Finances panel
 */
final readonly class Admin_Finances {
    use Completes_Admin_Requests;

    /**
     * Initialise the admin controller dependencies.
     *
     * @param Controller_Locator_Interface    $controllers Lazy controller locator.
     * @param Admin_Message_Service_Interface $message_service Admin message service.
     * @param Admin_Action_Adapter            $actions Admin action adapter.
     * @param Admin_Screen_Presenter          $screens Admin screen presenter.
     *
     * @return void
     */
    public function __construct(
        private Controller_Locator_Interface $controllers,
        private Admin_Message_Service_Interface $message_service,
        Admin_Action_Adapter $actions,
        Admin_Screen_Presenter $screens,
    ) {
        $this->actions = $actions;
        $this->screens = $screens;
    }

    /**
     * Displays the requested finances view.
     *
     * Maps known view keys to their display handlers, falls back to the main finances page, and shows a user-facing error message for handled domain exceptions.
     *
     * @param string|null $view The requested view key, or null to display the default finances page.
     *
     * @return void
     *
     * @throws Throwable If an unexpected error occurs while displaying the selected view or showing an error message.
     */
    public function handle_display( ?string $view ): void {
        $view_map = array(
            'charges'         => array( $this, 'display_charges_page' ),
            'club-invoices'   => array( $this, 'display_club_invoices_page' ),
            'player-invoices' => array( $this, 'display_player_invoices_page' ),
            'invoice'         => array( $this, 'display_invoice_page' ),
            'charge'          => array( $this, 'display_charge_page' ),
        );

        try {
            $callback = $view_map[ $view ] ?? array( $this, 'display_finances_page' );
            call_user_func( $callback );
        } catch ( Invalid_Status_Exception | Charge_Not_Found_Exception | Invoice_Not_Found_Exception $e ) {
            $this->message_service->set_message( $e->getMessage(), true );
            $this->message_service->show_message();
        }
    }

    /**
     * Display finances page
     */
    public function display_finances_page(): void {
        $this->screens->apply_flash();

        /** @var Finances_Home_Admin_Controller $controller */
        $controller = $this->controllers->get( Finances_Home_Admin_Controller::class );
        $this->complete_request(
            $controller->home_page( $this->actions->query(), $this->actions->post() ),
            Finances_Charges_Page_View_Model::class,
            'admin/finances/show-charges'
        );
    }

    /**
     * Display charges page
     */
    public function display_charges_page(): void {
        $this->screens->apply_flash();

        /** @var Finances_Charges_Admin_Controller $controller */
        $controller = $this->controllers->get( Finances_Charges_Admin_Controller::class );
        $this->complete_request(
            $controller->charges_page( $this->actions->query(), $this->actions->post() ),
            Finances_Charges_Page_View_Model::class,
            'admin/finances/show-charges'
        );
    }

    /**
     * Displays the club invoices page.
     *
     * Delegates rendering to the club invoices page template/key.
     *
     * @return void
     *
     * @throws Throwable If rendering the invoices page fails.
     */
    public function display_club_invoices_page(): void {
        $this->render_invoices_page( 'club-invoices' );
    }

    /**
     * Displays the player invoices page.
     *
     * Delegates rendering to the player invoices page template/key.
     *
     * @return void
     *
     * @throws Throwable If rendering the invoices page fails.
     */
    public function display_player_invoices_page(): void {
        $this->render_invoices_page( 'player-invoices' );
    }

    /**
     * Shared render logic for club and player invoices pages
     *
     * @param string $tab 'club-invoices'|'player-invoices'.
     *
     * @throws Throwable If an error occurs during rendering.
     */
    private function render_invoices_page( string $tab ): void {
        $this->screens->apply_flash();

        /** @var Finances_Invoices_Admin_Controller $controller */
        $controller = $this->controllers->get( Finances_Invoices_Admin_Controller::class );
        $this->complete_request(
            $controller->invoices_page( $this->actions->query(), $this->actions->post(), $tab ),
            Finances_Invoices_Page_View_Model::class,
            'admin/finances/show-invoices'
        );
    }

    /**
     * Display charge edit/add page
     */
    public function display_charge_page(): void {
        $flash      = $this->screens->apply_flash();
        $flash_data = $flash['flash_data'] ?? array();

        /** @var Finances_Charge_Admin_Controller $controller */
        $controller = $this->controllers->get( Finances_Charge_Admin_Controller::class );
        $this->complete_request(
            $controller->charge_page( $this->actions->query(), $this->actions->post(), $flash_data ),
            Finances_Charge_Page_View_Model::class,
            'admin/finances/charge'
        );
    }

    /**
     * Displays the single invoice administration page.
     *
     * Applies any pending flash data, resolves the invoice controller, and completes the request using the invoice page view model and template.
     *
     * @return void
     *
     * @throws Throwable If flash handling, controller resolution, invoice page generation, or rendering fails.
     */
    public function display_invoice_page(): void {
        $flash      = $this->screens->apply_flash();
        $flash_data = $flash['flash_data'] ?? array();

        /** @var Finances_Invoice_Admin_Controller $controller */
        $controller = $this->controllers->get( Finances_Invoice_Admin_Controller::class );
        $this->complete_request(
            $controller->invoice_page( $this->actions->query(), $this->actions->post(), $flash_data ),
            Finances_Invoice_Page_View_Model::class,
            'admin/finances/invoice'
        );
    }
}
