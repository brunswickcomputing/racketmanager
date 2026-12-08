<?php
declare( strict_types=1 );
/**
 * RacketManager-Admin API: RacketManager-admin-tournament class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage RacketManager-Admin-Tournament
 */

namespace Racketmanager\Admin;

use Closure;
use LogicException;
use Racketmanager\Admin\Controllers\Admin_Page_Context;
use Racketmanager\Admin\Controllers\Contact_Admin_Controller;
use Racketmanager\Admin\Controllers\Teams_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Competition_Config_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Competitions_Admin_Controller;
use Racketmanager\Application\Admin\Ports\Tournament_Draw_Admin_Controller_Interface;
use Racketmanager\Admin\Controllers\Tournament_Fixtures_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Information_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Overview_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Plan_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Setup_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Setup_Event_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Team_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Tournaments_Admin_Controller;
use Racketmanager\Admin\View_Models\Competitions_Page_View_Model;
use Racketmanager\Admin\View_Models\Contact_Page_View_Model;
use Racketmanager\Services\Admin\Admin_Message_Service;
use Racketmanager\Admin\View_Models\Tournament_Draw_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Information_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Fixtures_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Modify_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Overview_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Plan_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Setup_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Competition_Config_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Team_Page_View_Model;
use Racketmanager\Admin\View_Models\Teams_List_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Tournaments_Page_View_Model;
use Racketmanager\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Exceptions\Invalid_Status_Exception;
use Racketmanager\Exceptions\League_Not_Found_Exception;
use Racketmanager\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter;

/**
 * RacketManager administration functions
 * Class to implement RacketManager Administration panel
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage RacketManagerAdmin
 */
final readonly class Admin_Tournament {
    use Completes_Admin_Requests;

    /**
     * Initialise the admin controller with required services and collaborators.
     *
     * @param Admin_Message_Service                                          $message_service Service for handling admin messages.
     * @param Admin_Action_Adapter                                           $actions Adapter for executing admin actions.
     * @param Admin_Screen_Presenter                                         $screens Presenter for preparing admin screen data.
     * @param Teams_Admin_Controller|Closure|null                            $teams_controller
     * @param Tournament_Competition_Config_Admin_Controller|Closure|null    $competition_config_controller
     * @param Admin_Event|Closure|null                                       $event_screen
     * @param Tournament_Team_Admin_Controller|Closure|null                  $team_controller
     * @param Tournament_Tournaments_Admin_Controller|Closure|null           $tournaments_controller
     * @param Tournament_Competitions_Admin_Controller|Closure|null          $competitions_controller
     * @param Tournament_Overview_Admin_Controller|Closure|null              $overview_controller
     * @param Tournament_Draw_Admin_Controller_Interface|Closure|null        $draw_controller
     * @param Tournament_Setup_Admin_Controller|Closure|null                 $setup_controller
     * @param Tournament_Setup_Event_Admin_Controller|Closure|null           $setup_event_controller
     * @param Tournament_Admin_Controller|Closure|null                       $tournament_controller
     * @param Tournament_Plan_Admin_Controller|Closure|null                  $plan_controller
     * @param Tournament_Fixtures_Admin_Controller|Closure|null              $fixtures_controller
     * @param Contact_Admin_Controller|Closure|null                          $contact_controller
     * @param Tournament_Information_Admin_Controller|Closure|null           $information_controller
     *
     * @return void
     */
    public function __construct(
        private Admin_Message_Service $message_service,
        Admin_Action_Adapter $actions,
        Admin_Screen_Presenter $screens,
        private Teams_Admin_Controller|Closure|null $teams_controller = null,
        private Tournament_Competition_Config_Admin_Controller|Closure|null $competition_config_controller = null,
        private Admin_Event|Closure|null $event_screen = null,
        private Tournament_Team_Admin_Controller|Closure|null $team_controller = null,
        private Tournament_Tournaments_Admin_Controller|Closure|null $tournaments_controller = null,
        private Tournament_Competitions_Admin_Controller|Closure|null $competitions_controller = null,
        private Tournament_Overview_Admin_Controller|Closure|null $overview_controller = null,
        private Tournament_Draw_Admin_Controller_Interface|Closure|null $draw_controller = null,
        private Tournament_Setup_Admin_Controller|Closure|null $setup_controller = null,
        private Tournament_Setup_Event_Admin_Controller|Closure|null $setup_event_controller = null,
        private Tournament_Admin_Controller|Closure|null $tournament_controller = null,
        private Tournament_Plan_Admin_Controller|Closure|null $plan_controller = null,
        private Tournament_Fixtures_Admin_Controller|Closure|null $fixtures_controller = null,
        private Contact_Admin_Controller|Closure|null $contact_controller = null,
        private Tournament_Information_Admin_Controller|Closure|null $information_controller = null,
    ) {
        $this->actions = $actions;
        $this->screens = $screens;
    }

    /**
     * Resolves an injected controller or screen dependency, invoking its factory closure if needed.
     *
     * @template T of object
     * @param T|Closure():T|null $dependency
     * @param class-string<T> $class
     * @return T
     */
    private function resolve( ?object $dependency, string $class ): object {
        if ( $dependency instanceof $class ) {
            return $dependency;
        }
        if ( $dependency instanceof Closure ) {
            $resolved = $dependency();
            if ( $resolved instanceof $class ) {
                return $resolved;
            }
        }
        throw new LogicException( esc_attr( "Service '$class' is not available." ) );
    }

    /**
     * Handle display routing for the requested tournament admin view.
     *
     * @param string|null $view Requested view key used to select the page display callback.
     *
     * @return void
     */
    public function handle_display( ?string $view ): void {
        $view_map = [
            'tournament'   => [ $this, 'display_tournament_overview_page' ],
            'modify'       => [ $this, 'display_tournament_page' ],
            'competitions' => [ $this, 'display_competitions_page' ],
            'plan'         => [ $this, 'display_plan_page' ],
            'draw'         => [ $this, 'display_draw_page' ],
            'setup'        => [ $this, 'display_setup_page' ],
            'setup-event'  => [ $this, 'display_setup_event_page' ],
            'fixtures'     => [ $this, 'display_fixtures_page' ],
            'fixture'      => [ $this, 'display_fixtures_page' ],
            'teams'        => [ $this, 'display_teams_list' ],
            'contact'      => [ $this, 'display_contact_page' ],
            'information'  => [ $this, 'display_information_page' ],
            // Views handled by new dedicated controllers.
            'config'       => [ $this, 'display_competition_config_page' ],
            'event-config' => [ $this, 'display_event_config_page' ],
            'team'         => [ $this, 'display_team_page' ],
        ];

        try {
            $callback = $view_map[ $view ] ?? [ $this, 'display_tournaments_page' ];
            $callback();
        } catch ( Tournament_Not_Found_Exception | League_Not_Found_Exception | Competition_Not_Found_Exception | Invalid_Status_Exception $e ) {
            $this->message_service->set_message( $e->getMessage(), true );
            $this->message_service->show_message();
        }
    }

    /**
     * Display the teams list page for the tournament admin context.
     *
     * @return void
     */
    public function display_teams_list(): void {
        $this->screens->apply_flash();

        $controller = $this->resolve( $this->teams_controller, Teams_Admin_Controller::class );

        $this->complete_request(
            $controller->teams_page( $_GET, $_POST, Admin_Page_Context::tournament() ), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
            Teams_List_Page_View_Model::class,
            'admin/includes/teams-list'
        );
    }

    /**
     * Display the competition configuration page and apply any queued flash messages.
     *
     * @return void
     */
    public function display_competition_config_page(): void {
        $this->screens->apply_flash();

        $controller = $this->resolve( $this->competition_config_controller, Tournament_Competition_Config_Admin_Controller::class );

        $this->complete_request(
            $controller->handle(),
            Tournament_Competition_Config_Page_View_Model::class,
            'admin/includes/competition-config',
            strict: false
        );
    }

    /**
     * Display event config page.
     *
     * @return void
     */
    public function display_event_config_page(): void {
        $this->resolve( $this->event_screen, Admin_Event::class )->display_config_page();
    }

    /**
     * Display team page.
     *
     * @return void
     */
    public function display_team_page(): void {
        $this->screens->apply_flash();

        $controller = $this->resolve( $this->team_controller, Tournament_Team_Admin_Controller::class );

        $this->complete_request(
            $controller->handle( $_GET ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            Tournament_Team_Page_View_Model::class,
            static fn( object $vm ): string => 'admin/includes/teams/' . preg_replace( '/\.php$/', '', $vm->file ),
            strict: false
        );
    }

    /**
     * Display tournaments page (read-only list: no flash, no PRG redirect).
     */
    public function display_tournaments_page(): void {
        $controller = $this->resolve( $this->tournaments_controller, Tournament_Tournaments_Admin_Controller::class );

        $this->complete_request(
            $controller->tournaments_page( $_GET, $_POST ), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
            Tournament_Tournaments_Page_View_Model::class,
            'admin/show-tournaments',
            redirect: false
        );
    }

    /**
     * Display tournament competitions page (add and manage tournament competitions).
     */
    public function display_competitions_page(): void {
        $flash      = $this->screens->apply_flash();
        $flash_data = is_array( $flash['flash_data'] ?? null ) ? $flash['flash_data'] : array();

        /** @var Tournament_Competitions_Admin_Controller $controller */
        $controller = $this->resolve( $this->competitions_controller, Tournament_Competitions_Admin_Controller::class );

        $this->complete_request(
            $controller->competitions_page( $_GET, $_POST, $flash_data ), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
            Competitions_Page_View_Model::class,
            'admin/show-competitions'
        );
    }

    /**
     * Display tournament overview (no PRG redirect).
     */
    public function display_tournament_overview_page(): void {
        $this->screens->apply_flash();

        $controller = $this->resolve( $this->overview_controller, Tournament_Overview_Admin_Controller::class );

        $this->complete_request(
            $controller->overview_page( $_GET, $_POST ), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
            Tournament_Overview_Page_View_Model::class,
            'admin/tournament/show-tournament',
            redirect: false
        );
    }

    /**
     * Display tournament draw
     */
    public function display_draw_page(): void {
        $this->screens->apply_flash();

        $controller = $this->resolve( $this->draw_controller, Tournament_Draw_Admin_Controller_Interface::class );

        $this->complete_request(
            $controller->draw_page( $_GET, $_POST ), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
            Tournament_Draw_Page_View_Model::class,
            'admin/tournament/draw',
            post_only: true
        );
    }

    /**
     * Display tournament setup
     */
    public function display_setup_page(): void {
        $this->screens->apply_flash();

        $controller = $this->resolve( $this->setup_controller, Tournament_Setup_Admin_Controller::class );

        $this->complete_request(
            $controller->setup_page( $_GET, $_POST ), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
            Tournament_Setup_Page_View_Model::class,
            'admin/tournament/setup',
            post_only: true
        );
    }

    /**
     * Display tournament setup event
     */
    public function display_setup_event_page(): void {
        $this->screens->apply_flash();

        $controller = $this->resolve( $this->setup_event_controller, Tournament_Setup_Event_Admin_Controller::class );

        $this->complete_request(
            $controller->setup_event_page( $_GET, $_POST ), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
            Tournament_Setup_Page_View_Model::class,
            'admin/tournament/setup-event',
            post_only: true
        );
    }

    /**
     * Display tournament page
     */
    public function display_tournament_page(): void {
        $this->screens->apply_flash();

        $controller = $this->resolve( $this->tournament_controller, Tournament_Admin_Controller::class );

        $this->complete_request(
            $controller->modify_page( $_GET, $_POST ), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
            Tournament_Modify_Page_View_Model::class,
            'admin/tournament-edit'
        );
    }

    /**
     * Display tournament plan page
     */
    public function display_plan_page(): void {
        $this->screens->apply_flash();

        $controller = $this->resolve( $this->plan_controller, Tournament_Plan_Admin_Controller::class );

        $this->complete_request(
            $controller->plan_page( $_GET, $_POST ), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
            Tournament_Plan_Page_View_Model::class,
            'admin/tournament/plan'
        );
    }

    /**
     * Display tournament fixtures or single fixture page
     */
    public function display_fixtures_page(): void {
        $this->screens->apply_flash();

        $controller = $this->resolve( $this->fixtures_controller, Tournament_Fixtures_Admin_Controller::class );

        $this->complete_request(
            $controller->fixtures_page( $_GET, $_POST ), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
            Tournament_Fixtures_Page_View_Model::class,
            'admin/includes/match'
        );
    }

    /**
     * Display tournament contact page
     */
    public function display_contact_page(): void {
        $this->screens->apply_flash();

        $controller = $this->resolve( $this->contact_controller, Contact_Admin_Controller::class );

        $this->complete_request(
            $controller->contact_page( $_GET, $_POST, Admin_Page_Context::tournament() ), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
            Contact_Page_View_Model::class,
            'admin/includes/contact'
        );
    }

    /**
     * Display tournament information page
     */
    public function display_information_page(): void {
        $this->screens->apply_flash();

        $controller = $this->resolve( $this->information_controller, Tournament_Information_Admin_Controller::class );

        $this->complete_request(
            $controller->information_page( $_GET, $_POST ), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
            Tournament_Information_Page_View_Model::class,
            'admin/tournament/information'
        );
    }
}
