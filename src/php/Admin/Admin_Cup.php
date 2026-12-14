<?php
declare( strict_types=1 );

namespace Racketmanager\Admin;

use Closure;
use LogicException;
use Racketmanager\Admin\Controllers\Admin_Page_Context;
use Racketmanager\Admin\Controllers\Competition_Seasons_Admin_Controller;
use Racketmanager\Admin\Controllers\Contact_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Competitions_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Draw_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Match_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Matches_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Overview_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Plan_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Setup_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Setup_Event_Admin_Controller;
use Racketmanager\Admin\Controllers\Teams_Admin_Controller;
use Racketmanager\Admin\View_Models\Competition_Seasons_Page_View_Model;
use Racketmanager\Admin\View_Models\Competitions_Page_View_Model;
use Racketmanager\Admin\View_Models\Contact_Page_View_Model;
use Racketmanager\Admin\View_Models\Cup_Draw_Page_View_Model;
use Racketmanager\Admin\View_Models\Cup_Overview_Page_View_Model;
use Racketmanager\Admin\View_Models\Cup_Plan_Page_View_Model;
use Racketmanager\Admin\View_Models\Setup_Page_View_Model;
use Racketmanager\Admin\View_Models\Teams_List_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Fixtures_Page_View_Model;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter;
use Racketmanager\Application\Admin\Ports\Admin_Message_Service_Interface;
use Throwable;

/**
 * Bridge for the cup administration screens.
 *
 * Routes every view to a dedicated admin controller and completes the request (PRG redirect or render).
 */
final readonly class Admin_Cup {
    use Completes_Admin_Requests;

    /**
     * Initialises the cup administration coordinator with its services, presenters, and optional controllers.
     *
     * @param Admin_Message_Service_Interface                   $message_service Handles admin-facing messages.
     * @param Admin_Action_Adapter                              $actions Provides access to current admin request actions and data.
     * @param Admin_Screen_Presenter                            $screens Presents admin screen state and flash messages.
     * @param Cup_Competitions_Admin_Controller|Closure|null    $competitions_controller Cup competitions controller or lazy factory.
     * @param Cup_Overview_Admin_Controller|Closure|null        $overview_controller Cup overview controller or lazy factory.
     * @param Cup_Setup_Admin_Controller|Closure|null           $setup_controller Cup setup controller or lazy factory.
     * @param Cup_Setup_Event_Admin_Controller|Closure|null     $setup_event_controller Cup setup event controller or lazy factory.
     * @param Cup_Draw_Admin_Controller|Closure|null            $draw_controller Cup draw controller or lazy factory.
     * @param Cup_Matches_Admin_Controller|Closure|null         $matches_controller Cup matches controller or lazy factory.
     * @param Cup_Match_Admin_Controller|Closure|null           $match_controller Cup match controller or lazy factory.
     * @param Cup_Plan_Admin_Controller|Closure|null            $plan_controller Cup plan controller or lazy factory.
     * @param Teams_Admin_Controller|Closure|null               $teams_controller Teams controller or lazy factory.
     * @param Contact_Admin_Controller|Closure|null             $contact_controller Contact controller or lazy factory.
     * @param Competition_Seasons_Admin_Controller|Closure|null $seasons_controller Competition seasons controller or lazy factory.
     * @param Admin_Competition|Closure|null                    $competition_screen Competition admin screen or lazy factory.
     * @param Admin_Club|Closure|null                           $club_screen Club admin screen or lazy factory.
     * @param Admin_Event|Closure|null                          $event_screen Event admin screen or lazy factory.
     *
     * @return void
     */
    public function __construct(
        private Admin_Message_Service_Interface $message_service,
        Admin_Action_Adapter $actions,
        Admin_Screen_Presenter $screens,
        private Cup_Competitions_Admin_Controller|Closure|null $competitions_controller = null,
        private Cup_Overview_Admin_Controller|Closure|null $overview_controller = null,
        private Cup_Setup_Admin_Controller|Closure|null $setup_controller = null,
        private Cup_Setup_Event_Admin_Controller|Closure|null $setup_event_controller = null,
        private Cup_Draw_Admin_Controller|Closure|null $draw_controller = null,
        private Cup_Matches_Admin_Controller|Closure|null $matches_controller = null,
        private Cup_Match_Admin_Controller|Closure|null $match_controller = null,
        private Cup_Plan_Admin_Controller|Closure|null $plan_controller = null,
        private Teams_Admin_Controller|Closure|null $teams_controller = null,
        private Contact_Admin_Controller|Closure|null $contact_controller = null,
        private Competition_Seasons_Admin_Controller|Closure|null $seasons_controller = null,
        private Admin_Competition|Closure|null $competition_screen = null,
        private Admin_Club|Closure|null $club_screen = null,
        private Admin_Event|Closure|null $event_screen = null,
    ) {
        $this->actions = $actions;
        $this->screens = $screens;
    }

    /**
     * Resolves a dependency instance for the requested class.
     *
     * Invokes a closure dependency as a factory when a concrete instance was not provided,
     * and rejects any missing or incompatible service with a logic error.
     *
     * @template T of object
     *
     * @param object|null $dependency The dependency instance or factory to resolve.
     * @param string      $class_name The expected service class name.
     *
     * @return T The resolved dependency instance.
     *
     * @throws LogicException When the dependency is missing or does not match the expected class.
     */
    private function resolve( ?object $dependency, string $class_name ): object {
        if ( $dependency instanceof $class_name ) {
            return $dependency;
        }
        if ( $dependency instanceof Closure ) {
            $resolved = $dependency();
            if ( $resolved instanceof $class_name ) {
                return $resolved;
            }
        }
        throw new LogicException( esc_attr( "Service '$class_name' is not available." ) );
    }

    /**
     * Handle cup screen displays.
     *
     * @param string|null $view View name.
     *
     * @return void
     */
    public function handle_display( ?string $view ): void {
        $view_map = array(
            'seasons'      => array( $this, 'display_seasons_page' ),
            'overview'     => array( $this, 'display_cup_overview_page' ),
            'setup'        => array( $this, 'display_cup_setup_page' ),
            'setup-event'  => array( $this, 'display_setup_event_page' ),
            'modify'       => array( $this, 'display_modify_page' ),
            'config'       => array( $this, 'display_config_page' ),
            'event'        => array( $this, 'display_event_config_page' ),
            'event-config' => array( $this, 'display_event_config_page' ),
            'draw'         => array( $this, 'display_cup_draw_page' ),
            'matches'      => array( $this, 'display_cup_matches_page' ),
            'match'        => array( $this, 'display_cup_match_page' ),
            'plan'         => array( $this, 'display_cup_plan_page' ),
            'teams'        => array( $this, 'display_teams_list' ),
            'team'         => array( $this, 'display_team_page' ),
            'contact'      => array( $this, 'display_contact_page' ),
        );

        try {
            $callback = $view_map[ $view ?? '' ] ?? array( $this, 'display_cups_page' );
            $callback();
        } catch ( Invalid_Status_Exception | League_Not_Found_Exception | Competition_Not_Found_Exception | Season_Not_Found_Exception | Event_Not_Found_Exception | Fixture_Not_Found_Exception | Tournament_Not_Found_Exception | Club_Not_Found_Exception $e ) {
            $this->message_service->set_message( $e->getMessage(), true );
            $this->message_service->show_message();
        }
    }

    /**
     * Displays the cup competitions admin page using the current request data and any available flash data.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_cups_page(): void {
        $flash      = $this->screens->apply_flash();
        $flash_data = is_array( $flash['flash_data'] ?? null ) ? $flash['flash_data'] : array();

        /** @var Cup_Competitions_Admin_Controller $controller */
        $controller = $this->resolve( $this->competitions_controller, Cup_Competitions_Admin_Controller::class );
        $this->complete_request( $controller->competitions_page( $this->actions->query(), $this->actions->post(), $flash_data ), Competitions_Page_View_Model::class, 'admin/show-competitions' );
    }

    /**
     * Displays the cup overview admin page and completes the request with the generated view model.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_cup_overview_page(): void {
        $this->screens->apply_flash();

        /** @var Cup_Overview_Admin_Controller $controller */
        $controller = $this->resolve( $this->overview_controller, Cup_Overview_Admin_Controller::class );
        $this->complete_request( $controller->overview_page( $this->actions->query(), $this->actions->post() ), Cup_Overview_Page_View_Model::class, 'admin/cup/show-season' );
    }

    /**
     * Displays the cup setup administration page.
     *
     * Applies pending screen flash messages, resolves the cup setup controller,
     * handles the current request data, and renders the cup setup page view.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_cup_setup_page(): void {
        $this->screens->apply_flash();

        /** @var Cup_Setup_Admin_Controller $controller */
        $controller = $this->resolve( $this->setup_controller, Cup_Setup_Admin_Controller::class );
        $this->complete_request( $controller->setup_page( $this->actions->query(), $this->actions->post() ), Setup_Page_View_Model::class, 'admin/cup/setup' );
    }

    /**
     * Displays the setup event admin page, applying flash messages and completing the setup page request.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_setup_event_page(): void {
        $this->screens->apply_flash();

        /** @var Cup_Setup_Event_Admin_Controller $controller */
        $controller = $this->resolve( $this->setup_event_controller, Cup_Setup_Event_Admin_Controller::class );
        $this->complete_request( $controller->setup_event_page( $this->actions->query(), $this->actions->post() ), Setup_Page_View_Model::class, 'admin/cup/setup' );
    }

    /**
     * Displays the cup draw administration page.
     *
     * Applies any pending screen flash messages, resolves the cup draw controller,
     * processes the current request data, and renders the cup draw page view.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_cup_draw_page(): void {
        $this->screens->apply_flash();

        /** @var Cup_Draw_Admin_Controller $controller */
        $controller = $this->resolve( $this->draw_controller, Cup_Draw_Admin_Controller::class );
        $this->complete_request( $controller->draw_page( $this->actions->query(), $this->actions->post() ), Cup_Draw_Page_View_Model::class, 'admin/cup/draw' );
    }

    /**
     * Displays the cup matches administration page.
     *
     * Applies any pending screen flash messages, resolves the cup matches controller,
     * processes the current request data, and renders the tournament fixtures match view.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_cup_matches_page(): void {
        $this->screens->apply_flash();

        /** @var Cup_Matches_Admin_Controller $controller */
        $controller = $this->resolve( $this->matches_controller, Cup_Matches_Admin_Controller::class );
        $this->complete_request( $controller->matches_page( $this->actions->query(), $this->actions->post() ), Tournament_Fixtures_Page_View_Model::class, 'admin/includes/match' );
    }

    /**
     * Displays the cup match administration page.
     *
     * Applies any pending screen flash messages, resolves the cup match controller,
     * processes the current request data, and renders the match fixtures view.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_cup_match_page(): void {
        $this->screens->apply_flash();

        /** @var Cup_Match_Admin_Controller $controller */
        $controller = $this->resolve( $this->match_controller, Cup_Match_Admin_Controller::class );
        $this->complete_request( $controller->match_page( $this->actions->query(), $this->actions->post() ), Tournament_Fixtures_Page_View_Model::class, 'admin/includes/match' );
    }

    /**
     * Displays the cup plan administration page.
     *
     * Applies pending screen flash messages, extracts flash data when available, resolves the cup plan controller,
     * processes the current request data, and renders the cup plan page view.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_cup_plan_page(): void {
        $flash = $this->screens->apply_flash();

        /** @var Cup_Plan_Admin_Controller $controller */
        $controller = $this->resolve( $this->plan_controller, Cup_Plan_Admin_Controller::class );
        $flash_data = is_array( $flash['flash_data'] ?? null ) ? $flash['flash_data'] : array();
        $this->complete_request( $controller->plan_page( $this->actions->query(), $this->actions->post(), $flash_data ), Cup_Plan_Page_View_Model::class, 'admin/cup/plan' );
    }

    /**
     * Displays the teams list administration page.
     *
     * Applies pending screen flash messages, resolves the teams controller, processes
     * the current cup administration request data, and renders the teams list view.
     *
     * @return void
     *
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_teams_list(): void {
        $this->screens->apply_flash();

        /** @var Teams_Admin_Controller $controller */
        $controller = $this->resolve( $this->teams_controller, Teams_Admin_Controller::class );
        $this->complete_request( $controller->teams_page( $this->actions->query(), $this->actions->post(), Admin_Page_Context::cup() ), Teams_List_Page_View_Model::class, 'admin/includes/teams-list' );
    }

    /**
     * Displays the contact administration page.
     *
     * Applies any pending screen flash messages, resolves the contact controller,
     * processes the current request data within the cup administration context,
     * and renders the contact page view.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_contact_page(): void {
        $this->screens->apply_flash();

        /** @var Contact_Admin_Controller $controller */
        $controller = $this->resolve( $this->contact_controller, Contact_Admin_Controller::class );
        $this->complete_request( $controller->contact_page( $this->actions->query(), $this->actions->post(), Admin_Page_Context::cup() ), Contact_Page_View_Model::class, 'admin/includes/contact' );
    }

    /**
     * Displays the competition seasons administration page.
     *
     * Applies any pending screen flash messages, resolves the competition seasons
     * controller, processes the current request data, and renders the seasons page view.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_seasons_page(): void {
        $this->screens->apply_flash();

        /** @var Competition_Seasons_Admin_Controller $controller */
        $controller = $this->resolve( $this->seasons_controller, Competition_Seasons_Admin_Controller::class );
        $this->complete_request( $controller->seasons_page( $this->actions->query(), $this->actions->post() ), Competition_Seasons_Page_View_Model::class, 'admin/includes/show-seasons' );
    }

    /**
     * Displays the competition modification administration page.
     *
     * Resolves the competition admin screen service and delegates rendering of the
     * modify screen to its display handler.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_modify_page(): void {
        $this->resolve( $this->competition_screen, Admin_Competition::class )->handle_display( 'modify' );
    }

    /**
     * Displays the competition configuration administration page.
     *
     * Resolves the competition administration screen service and delegates rendering
     * of the configuration screen to it.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_config_page(): void {
        $this->resolve( $this->competition_screen, Admin_Competition::class )->handle_display( 'config' );
    }

    /**
     * Displays the team administration page.
     *
     * Resolves the admin club screen service and delegates rendering for the team view.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_team_page(): void {
        $this->resolve( $this->club_screen, Admin_Club::class )->handle_display( 'team' );
    }

    /**
     * Displays the event configuration administration page.
     *
     * Resolves the admin event screen service from the container and delegates
     * rendering of the configuration page to it.
     *
     * @return void
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function display_event_config_page(): void {
        $this->resolve( $this->event_screen, Admin_Event::class )->display_config_page();
    }
}
