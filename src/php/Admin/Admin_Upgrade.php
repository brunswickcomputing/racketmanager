<?php
declare( strict_types=1 );

namespace Racketmanager\Admin;

use Racketmanager\Admin\Controllers\Upgrade_Admin_Controller;
use Racketmanager\Admin\View_Models\Upgrade_Page_View_Model;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter;
use Racketmanager\Application\Admin\Ports\Admin_Message_Service_Interface;
use Racketmanager\Application\Admin\Ports\Controller_Locator_Interface;

/**
 * Coordinates the admin upgrade page workflow.
 *
 * Resolves the upgrade controller lazily, applies flash messages, delegates request handling, and completes the request by rendering the upgrade screen or performing a Post-Redirect-Get response.
 */
final readonly class Admin_Upgrade {
    use Completes_Admin_Requests;

    /**
     * Constructor.
     *
     * @param Controller_Locator_Interface    $controllers Lazy controller locator.
     * @param Admin_Message_Service_Interface $message_service Message service.
     * @param Admin_Action_Adapter            $actions         POST delivery (PRG).
     * @param Admin_Screen_Presenter          $screens         GET delivery.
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
     * Function to handle administration displays.
     *
     * @return void
     */
    public function handle_display(): void {
        $this->display_upgrade_page();
    }

    /**
     * Display upgrade page, or run the upgrade and redirect (Post-Redirect-Get).
     *
     * @return void
     */
    public function display_upgrade_page(): void {
        $this->screens->apply_flash();

        try {
            /** @var Upgrade_Admin_Controller $controller */
            $controller = $this->controllers->get( Upgrade_Admin_Controller::class );

            // The controller verifies the nonce and capability for mutations.
            $result = $controller->upgrade_page( $this->actions->query(), $this->actions->post() );

            $this->complete_request(
                $result,
                Upgrade_Page_View_Model::class,
                'admin/show-upgrade'
            );
        } catch ( Invalid_Status_Exception $e ) {
            $this->message_service->set_message( $e->getMessage(), true );
            $this->message_service->show_message();
        }
    }
}
