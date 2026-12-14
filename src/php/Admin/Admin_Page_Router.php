<?php
declare( strict_types=1 );

namespace Racketmanager\Admin;

use Racketmanager\Admin\View_Models\Documentation_Page_View_Model;
use Racketmanager\Admin\View_Models\Overview_Page_View_Model;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Application\Admin\Ports\Controller_Locator_Interface;

/**
 * Class Admin_Page_Router
 *
 * Coordinates top-level WordPress admin menu page routing, version verification,
 * and documentation presentation.
 */
final readonly class Admin_Page_Router {

    /**
     * @param Controller_Locator_Interface $controllers    Lazy controller locator.
     * @param Option_Service               $option_service   Option service.
     * @param Admin_Screen_Presenter       $screen_presenter Screen presenter for GET rendering.
     * @param Http_Request_Interface       $request          HTTP request source.
     */
    public function __construct(
        private Controller_Locator_Interface $controllers,
        private Option_Service $option_service,
        private Admin_Screen_Presenter $screen_presenter,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * Dispatch the current admin page request to its corresponding screen bridge or documentation view.
     */
    public function display(): void {
        $options = $this->option_service->get_options();
        $options = is_array( $options ) ? $options : array();

        // Update Plugin Version.
        if ( ! isset( $options['version'] ) || RACKETMANAGER_VERSION !== $options['version'] ) {
            flush_rewrite_rules();
            $options['version'] = RACKETMANAGER_VERSION;
            $this->option_service->update_plugin_options( $options );
        }

        // Update database.
        if ( ! isset( $options['dbversion'] ) || RACKETMANAGER_DBVERSION !== $options['dbversion'] ) {
            $admin_upgrade = $this->controllers->get( Admin_Upgrade::class );
            $admin_upgrade->handle_display();
            return;
        }

        $page_val = $this->request->query_value( 'page' );
        $view_val = $this->request->query_value( 'view' );
        $page     = is_string( $page_val ) ? sanitize_text_field( wp_unslash( $page_val ) ) : '';
        $view     = is_string( $view_val ) ? sanitize_text_field( wp_unslash( $view_val ) ) : '';

        switch ( $page ) {
            case 'racketmanager-overview':
                $this->screen_presenter->present(
                    array( 'view_model' => new Overview_Page_View_Model() ),
                    Overview_Page_View_Model::class,
                    'portal/overview'
                );
                break;
            case 'racketmanager-documentation':
            case 'racketmanager-doc':
                $this->screen_presenter->present(
                    array( 'view_model' => new Documentation_Page_View_Model() ),
                    Documentation_Page_View_Model::class,
                    'admin/documentation'
                );
                break;
            case 'racketmanager-leagues':
                $admin_league = $this->controllers->get( Admin_League::class );
                $admin_league->handle_display( $view );
                break;
            case 'racketmanager-cups':
                $admin_cup = $this->controllers->get( Admin_Cup::class );
                $admin_cup->handle_display( $view );
                break;
            case 'racketmanager-tournaments':
                $admin_tournament = $this->controllers->get( Admin_Tournament::class );
                $admin_tournament->handle_display( $view );
                break;
            case 'racketmanager-clubs':
                $admin_club = $this->controllers->get( Admin_Club::class );
                $admin_club->handle_display( $view );
                break;
            case 'racketmanager-results':
                $admin_results = $this->controllers->get( Admin_Result::class );
                $admin_results->handle_display( $view );
                break;
            case 'racketmanager-seasons':
                $admin_seasons = $this->controllers->get( Admin_Season::class );
                $admin_seasons->handle_display( $view );
                break;
            case 'racketmanager-players':
                $admin_players = $this->controllers->get( Admin_Player::class );
                $admin_players->handle_display( $view );
                break;
            case 'racketmanager-finances':
                $admin_finances = $this->controllers->get( Admin_Finances::class );
                $admin_finances->handle_display( $view );
                break;
            case 'racketmanager-settings':
                $admin_options = $this->controllers->get( Admin_Options::class );
                $admin_options->handle_display( $view );
                break;
            case 'racketmanager-import':
                $admin_import = $this->controllers->get( Admin_Import::class );
                $admin_import->handle_display( $view );
                break;
            case 'racketmanager':
            default:
                $admin_index = $this->controllers->get( Admin_Index::class );
                $admin_index->display_index_page();
                break;
        }
    }
}
