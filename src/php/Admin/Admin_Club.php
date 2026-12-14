<?php
declare( strict_types=1 );

namespace Racketmanager\Admin;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Racketmanager\Admin\Controllers\Club_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Players_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Roles_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Team_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Teams_Admin_Controller;
use Racketmanager\Admin\Controllers\Clubs_Admin_Controller;
use Racketmanager\Admin\View_Models\Club_Page_View_Model;
use Racketmanager\Admin\View_Models\Club_Players_Page_View_Model;
use Racketmanager\Admin\View_Models\Club_Roles_Page_View_Model;
use Racketmanager\Admin\View_Models\Club_Teams_Page_View_Model;
use Racketmanager\Admin\View_Models\Clubs_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Team_Page_View_Model;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter;
use Racketmanager\Application\Admin\Ports\Admin_Message_Service_Interface;
use Racketmanager\Application\Admin\Ports\Controller_Locator_Interface;
use Throwable;

/**
 * Coordinates club-related administration screens and request handling.
 *
 * The service routes requested admin views to specific controllers, applies pending flash messages,
 * resolves dependencies from the container, completes template responses, and converts selected
 * domain exceptions into user-facing admin messages.
 */
final readonly class Admin_Club {
    use Completes_Admin_Requests;

    /**
     * Initialises the service with its container, messaging, action, and screen dependencies.
     *
     * @param Controller_Locator_Interface    $controllers Lazy controller locator.
     * @param Admin_Message_Service_Interface $message_service Administrative message service.
     * @param Admin_Action_Adapter            $actions Administrative action adapter.
     * @param Admin_Screen_Presenter          $screens Administrative screen presenter.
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
     * Displays the admin page matching the requested view.
     *
     * Defaults to the clubs page when the view is unknown or null, and converts known domain exceptions into user-facing messages instead of rethrowing them.
     *
     * @param string|null $view The requested admin view identifier.
     *
     * @return void
     * @throws Throwable If the selected display callback fails with an uncaught exception.
     */
    public function handle_display( ?string $view ): void {
        $view_map = array(
            'clubs'   => array( $this, 'display_clubs_page' ),
            'club'    => array( $this, 'display_club_page' ),
            'players' => array( $this, 'display_club_players_page' ),
            'teams'   => array( $this, 'display_teams_page' ),
            'team'    => array( $this, 'display_team_page' ),
            'roles'   => array( $this, 'display_roles_page' ),
            'player'  => array( $this, 'display_player_page' ),
        );

        try {
            $callback = $view_map[ $view ] ?? array( $this, 'display_clubs_page' );
            $callback();
        } catch ( Club_Not_Found_Exception | Tournament_Not_Found_Exception | Invalid_Status_Exception | Player_Not_Found_Exception $e ) {
            $this->message_service->set_message( $e->getMessage(), true );
            $this->message_service->show_message();
        }
    }

    /**
     * Displays the admin clubs page.
     *
     * Applies pending flash messages, resolves the clubs admin controller from the container, and completes the request using the clubs page view model and template.
     *
     * @return void
     * @throws Throwable If applying flash messages, resolving dependencies, building the page model, or completing the request fails.
     */
    public function display_clubs_page(): void {
        $this->screens->apply_flash();

        /** @var Clubs_Admin_Controller $controller */
        $controller = $this->controllers->get( Clubs_Admin_Controller::class );

        $this->complete_request(
            $controller->clubs_page( $this->actions->query(), $this->actions->post() ),
            Clubs_Page_View_Model::class,
            'admin/show-clubs'
        );
    }

    /**
     * Displays the club administration page.
     *
     * Applies pending flash messages, resolves the club controller, and completes the request with the generated view model.
     *
     * @return void
     *
     * @throws Throwable If dependency resolution, request handling, or response completion fails.
     */
    public function display_club_page(): void {
        $this->screens->apply_flash();

        /** @var Club_Admin_Controller $controller */
        $controller = $this->controllers->get( Club_Admin_Controller::class );
        $this->complete_request( $controller->club_page( $this->actions->query(), $this->actions->post() ), Club_Page_View_Model::class, 'admin/includes/club' );
    }

    /**
     * Displays the club players administration page.
     *
     * Applies pending flash messages, resolves the club players controller, and completes the request with the generated view model.
     *
     * @return void
     *
     * @throws Throwable If dependency resolution, request handling, or response completion fails.
     */
    public function display_club_players_page(): void {
        $this->screens->apply_flash();

        /** @var Club_Players_Admin_Controller $controller */
        $controller = $this->controllers->get( Club_Players_Admin_Controller::class );
        $this->complete_request( $controller->club_players_page( $this->actions->query(), $this->actions->post() ), Club_Players_Page_View_Model::class, 'admin/club/show-club-players' );
    }

    /**
     * Displays the club teams administration page.
     *
     * Applies pending flash messages, resolves the teams controller, and completes the request with the generated view model.
     *
     * @return void
     *
     * @throws Throwable If dependency resolution, request handling, or response completion fails.
     */
    public function display_teams_page(): void {
        $this->screens->apply_flash();

        /** @var Club_Teams_Admin_Controller $controller */
        $controller = $this->controllers->get( Club_Teams_Admin_Controller::class );
        $this->complete_request( $controller->club_teams_page( $this->actions->query(), $this->actions->post() ), Club_Teams_Page_View_Model::class, 'admin/club/show-teams' );
    }

    /**
     * Displays the tournament team administration page.
     *
     * Applies pending flash messages, resolves the team controller, processes the current query and post data,
     * and completes the request using the team view model with a dynamically selected team template.
     *
     * @return void
     *
     * @throws Throwable If controller resolution, request handling, or response completion fails.
     */
    public function display_team_page(): void {
        $this->screens->apply_flash();

        /** @var Club_Team_Admin_Controller $controller */
        $controller = $this->controllers->get( Club_Team_Admin_Controller::class );

        $this->complete_request(
            $controller->team_page( $this->actions->query(), $this->actions->post() ),
            Tournament_Team_Page_View_Model::class,
            static fn( object $vm ): string => 'admin/includes/teams/' . preg_replace( '/\.php$/', '', $vm->file ),
            strict: false
        );
    }

    /**
     * Displays the club roles administration page.
     *
     * Applies pending flash messages, resolves the club roles controller, and completes the request using the current query and post data.
     *
     * @return void
     *
     * @throws Throwable If applying flash messages, resolving the controller, building the view model, or completing the request fails.
     */
    public function display_roles_page(): void {
        $this->screens->apply_flash();

        /** @var Club_Roles_Admin_Controller $controller */
        $controller = $this->controllers->get( Club_Roles_Admin_Controller::class );
        $this->complete_request( $controller->club_roles_page( $this->actions->query(), $this->actions->post() ), Club_Roles_Page_View_Model::class, 'admin/club/show-roles' );
    }

    /**
     * Displays the player admin page.
     *
     * Resolves the admin player service from the container and delegates request handling for the player page.
     *
     * @return void
     *
     * @throws NotFoundExceptionInterface If the admin player service is not registered.
     * @throws ContainerExceptionInterface If the admin player service cannot be resolved.
     */
    public function display_player_page(): void {
        /** @var Admin_Player $admin_player */
        $admin_player = $this->controllers->get( Admin_Player::class );

        $admin_player->handle_display( 'player' );
    }
}
