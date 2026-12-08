<?php
declare( strict_types=1 );
/**
 * RacketManager-Admin API: RacketManager-admin-league class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage RacketManager-Admin-League
 */

namespace Racketmanager\Admin;

use Closure;
use Exception;
use LogicException;
use Racketmanager\Admin\Controllers\Admin_Page_Context;
use Racketmanager\Admin\Controllers\Competition_Seasons_Admin_Controller;
use Racketmanager\Admin\Controllers\Contact_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Competitions_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Constitution_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Event_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Match_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Matches_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Overview_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Schedule_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Setup_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Setup_Event_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Standings_Admin_Controller;
use Racketmanager\Admin\Controllers\Teams_Admin_Controller;
use Racketmanager\Admin\View_Models\Admin_League_Schedule_Page_View_Model;
use Racketmanager\Admin\View_Models\Competition_Seasons_Page_View_Model;
use Racketmanager\Admin\View_Models\Competitions_Page_View_Model;
use Racketmanager\Admin\View_Models\Contact_Page_View_Model;
use Racketmanager\Admin\View_Models\League_Constitution_Page_View_Model;
use Racketmanager\Admin\View_Models\League_Event_Page_View_Model;
use Racketmanager\Admin\View_Models\League_Matches_Page_View_Model;
use Racketmanager\Admin\View_Models\League_Overview_Page_View_Model;
use Racketmanager\Admin\View_Models\League_Standings_Page_View_Model;
use Racketmanager\Admin\View_Models\Setup_Page_View_Model;
use Racketmanager\Admin\View_Models\Teams_List_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Fixtures_Page_View_Model;
use Racketmanager\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Exceptions\Fixture_Not_Found_Exception;
use Racketmanager\Exceptions\Invalid_Status_Exception;
use Racketmanager\Exceptions\League_Not_Found_Exception;
use Racketmanager\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter;
use Racketmanager\Services\Admin\Admin_Message_Service;
use Throwable;

/**
 * Bridge for the league administration screens.
 *
 * Routes every view to a dedicated admin controller and completes the request (PRG redirect or render).
 */
final readonly class Admin_League {
    use Completes_Admin_Requests;

    /**
     * Initialises the admin coordinator with services, presenters, and optional screen and controller dependencies.
     *
     * @param Admin_Message_Service                             $message_service Message service used to display admin notices and feedback.
     * @param Admin_Action_Adapter                              $actions Adapter used to register and handle admin actions.
     * @param Admin_Screen_Presenter                            $screens Presenter used to render admin screens.
     * @param League_Competitions_Admin_Controller|Closure|null $competitions_controller Competitions controller instance, factory closure, or null.
     * @param League_Overview_Admin_Controller|Closure|null     $overview_controller Overview controller instance, factory closure, or null.
     * @param League_Setup_Admin_Controller|Closure|null        $setup_controller Setup controller instance, factory closure, or null.
     * @param League_Setup_Event_Admin_Controller|Closure|null  $setup_event_controller Setup event controller instance, factory closure, or null.
     * @param League_Event_Admin_Controller|Closure|null        $event_controller Event controller instance, factory closure, or null.
     * @param League_Constitution_Admin_Controller|Closure|null $constitution_controller Constitution controller instance, factory closure, or null.
     * @param League_Standings_Admin_Controller|Closure|null    $standings_controller Standings controller instance, factory closure, or null.
     * @param League_Matches_Admin_Controller|Closure|null      $matches_controller Matches controller instance, factory closure, or null.
     * @param League_Match_Admin_Controller|Closure|null        $match_controller Match controller instance, factory closure, or null.
     * @param League_Schedule_Admin_Controller|Closure|null     $schedule_controller Schedule controller instance, factory closure, or null.
     * @param Teams_Admin_Controller|Closure|null               $teams_controller Teams controller instance, factory closure, or null.
     * @param Contact_Admin_Controller|Closure|null             $contact_controller Contact controller instance, factory closure, or null.
     * @param Competition_Seasons_Admin_Controller|Closure|null $seasons_controller Seasons controller instance, factory closure, or null.
     * @param Admin_Competition|Closure|null                    $competition_screen Competition screen instance, factory closure, or null.
     * @param Admin_Club|Closure|null                           $club_screen Club screen instance, factory closure, or null.
     * @param Admin_Event|Closure|null                          $event_screen Event screen instance, factory closure, or null.
     *
     * @return void
     */
    public function __construct(
        private Admin_Message_Service $message_service,
        Admin_Action_Adapter $actions,
        Admin_Screen_Presenter $screens,
        private League_Competitions_Admin_Controller|Closure|null $competitions_controller = null,
        private League_Overview_Admin_Controller|Closure|null $overview_controller = null,
        private League_Setup_Admin_Controller|Closure|null $setup_controller = null,
        private League_Setup_Event_Admin_Controller|Closure|null $setup_event_controller = null,
        private League_Event_Admin_Controller|Closure|null $event_controller = null,
        private League_Constitution_Admin_Controller|Closure|null $constitution_controller = null,
        private League_Standings_Admin_Controller|Closure|null $standings_controller = null,
        private League_Matches_Admin_Controller|Closure|null $matches_controller = null,
        private League_Match_Admin_Controller|Closure|null $match_controller = null,
        private League_Schedule_Admin_Controller|Closure|null $schedule_controller = null,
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
     * Resolves a dependency to an instance of the requested class.
     *
     * @template T of object
     *
     * @param object|null $dependency Existing service instance or lazy resolver to validate.
     * @param string      $class_name Required service class name.
     *
     * @return T Resolved service instance.
     *
     * @throws LogicException If the dependency cannot be resolved to the requested class.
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
     * Handle league screen displays.
     *
     * @param string|null $view View name.
     *
     * @return void
     */
    public function handle_display( ?string $view ): void {
        $view_map = array(
            'seasons'      => array( $this, 'display_seasons_page' ),
            'overview'     => array( $this, 'display_overview_page' ),
            'setup'        => array( $this, 'display_setup_page' ),
            'setup-event'  => array( $this, 'display_setup_event_page' ),
            'modify'       => array( $this, 'display_modify_page' ),
            'config'       => array( $this, 'display_config_page' ),
            'event-config' => array( $this, 'display_event_config_page' ),
            'event'        => array( $this, 'display_event_page' ),
            'constitution' => array( $this, 'display_constitution_page' ),
            'league'       => array( $this, 'display_league_page' ),
            'matches'      => array( $this, 'display_matches_page' ),
            'match'        => array( $this, 'display_match_page' ),
            'plan'         => array( $this, 'display_schedule_page' ),
            'teams'        => array( $this, 'display_teams_page' ),
            'team'         => array( $this, 'display_team_page' ),
            'contact'      => array( $this, 'display_contact_page' ),
        );

        try {
            $callback = $view_map[ $view ?? '' ] ?? array( $this, 'display_leagues_page' );
            $callback();
        } catch ( Invalid_Status_Exception | League_Not_Found_Exception | Competition_Not_Found_Exception | Season_Not_Found_Exception | Event_Not_Found_Exception | Fixture_Not_Found_Exception | Tournament_Not_Found_Exception $e ) {
            $this->message_service->set_message( $e->getMessage(), true );
            $this->message_service->show_message();
        }
    }

    /**
     * Displays the leagues administration page using request data and available flash data.
     *
     * @return void
     */
    public function display_leagues_page(): void {
        $flash      = $this->screens->apply_flash();
        $flash_data = is_array( $flash['flash_data'] ?? null ) ? $flash['flash_data'] : array();

        /** @var League_Competitions_Admin_Controller $controller */
        $controller = $this->resolve( $this->competitions_controller, League_Competitions_Admin_Controller::class );
        $this->complete_request( $controller->competitions_page( $_GET, $_POST, $flash_data ), Competitions_Page_View_Model::class, 'admin/show-competitions' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Displays the league overview page through the overview admin controller.
     *
     * @return void
     */
    public function display_overview_page(): void {
        $this->screens->apply_flash();

        /** @var League_Overview_Admin_Controller $controller */
        $controller = $this->resolve( $this->overview_controller, League_Overview_Admin_Controller::class );
        $this->complete_request( $controller->overview_page( $_GET, $_POST ), League_Overview_Page_View_Model::class, 'admin/league/show-season' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Displays the league setup page after applying any pending admin flash messages.
     *
     * @return void
     */
    public function display_setup_page(): void {
        $this->screens->apply_flash();

        /** @var League_Setup_Admin_Controller $controller */
        $controller = $this->resolve( $this->setup_controller, League_Setup_Admin_Controller::class );
        $this->complete_request( $controller->setup_page( $_GET, $_POST ), Setup_Page_View_Model::class, 'admin/includes/setup' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Displays the league setup event page and completes the setup request workflow.
     *
     * @return void
     */
    public function display_setup_event_page(): void {
        $this->screens->apply_flash();

        /** @var League_Setup_Event_Admin_Controller $controller */
        $controller = $this->resolve( $this->setup_event_controller, League_Setup_Event_Admin_Controller::class );
        $this->complete_request( $controller->setup_event_page( $_GET, $_POST ), Setup_Page_View_Model::class, 'admin/includes/setup' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Displays the league event page after applying flash messages and resolving the admin controller.
     *
     * @return void
     */
    public function display_event_page(): void {
        $this->screens->apply_flash();

        /** @var League_Event_Admin_Controller $controller */
        $controller = $this->resolve( $this->event_controller, League_Event_Admin_Controller::class );
        $this->complete_request( $controller->event_page( $_GET, $_POST ), League_Event_Page_View_Model::class, 'admin/event/show-leagues' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Displays the league constitution page through the constitution admin controller.
     *
     * @return void
     * @throws Throwable When the constitution page cannot be displayed.
     */
    public function display_constitution_page(): void {
        $this->screens->apply_flash();

        /** @var League_Constitution_Admin_Controller $controller */
        $controller = $this->resolve( $this->constitution_controller, League_Constitution_Admin_Controller::class );
        $this->complete_request( $controller->constitution_page( $_GET, $_POST ), League_Constitution_Page_View_Model::class, 'admin/league/show-constitution' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Displays the league page through the league standings admin controller.
     *
     * @return void
     * @throws Exception When the league page cannot be displayed.
     */
    public function display_league_page(): void {
        $this->screens->apply_flash();

        /** @var League_Standings_Admin_Controller $controller */
        $controller = $this->resolve( $this->standings_controller, League_Standings_Admin_Controller::class );
        $this->complete_request( $controller->league_page( $_GET, $_POST ), League_Standings_Page_View_Model::class, 'admin/show-league' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Displays the league matches administration page.
     *
     * @return void
     */
    public function display_matches_page(): void {
        $this->screens->apply_flash();

        /** @var League_Matches_Admin_Controller $controller */
        $controller = $this->resolve( $this->matches_controller, League_Matches_Admin_Controller::class );
        $this->complete_request( $controller->matches_page( $_GET, $_POST ), League_Matches_Page_View_Model::class, 'admin/event/show-matches' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Displays the match administration page through the league match controller.
     *
     * @return void
     */
    public function display_match_page(): void {
        $this->screens->apply_flash();

        /** @var League_Match_Admin_Controller $controller */
        $controller = $this->resolve( $this->match_controller, League_Match_Admin_Controller::class );
        $this->complete_request( $controller->match_page( $_GET, $_POST ), Tournament_Fixtures_Page_View_Model::class, 'admin/includes/match' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Displays the league schedule page using request data and available flash data.
     *
     * @return void
     * @throws Throwable When Schedule page cannot be displayed.
     */
    public function display_schedule_page(): void {
        $flash = $this->screens->apply_flash();

        /** @var League_Schedule_Admin_Controller $controller */
        $controller = $this->resolve( $this->schedule_controller, League_Schedule_Admin_Controller::class );
        $flash_data = is_array( $flash['flash_data'] ?? null ) ? $flash['flash_data'] : array();
        $this->complete_request( $controller->schedule_page( $_GET, $_POST, $flash_data ), Admin_League_Schedule_Page_View_Model::class, 'admin/league/show-schedule' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Displays the teams administration page for the league context.
     *
     * @return void
     */
    public function display_teams_page(): void {
        $this->screens->apply_flash();

        /** @var Teams_Admin_Controller $controller */
        $controller = $this->resolve( $this->teams_controller, Teams_Admin_Controller::class );
        $this->complete_request( $controller->teams_page( $_GET, $_POST, Admin_Page_Context::league() ), Teams_List_Page_View_Model::class, 'admin/includes/teams-list' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Displays the contact administration page for the league context.
     *
     * @return void
     */
    public function display_contact_page(): void {
        $this->screens->apply_flash();

        /** @var Contact_Admin_Controller $controller */
        $controller = $this->resolve( $this->contact_controller, Contact_Admin_Controller::class );
        $this->complete_request( $controller->contact_page( $_GET, $_POST, Admin_Page_Context::league() ), Contact_Page_View_Model::class, 'admin/includes/contact' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Displays the competition seasons administration page.
     *
     * Applies pending flash messages, retrieves the seasons admin controller, and
     * completes the request using the seasons page view model and template.
     *
     * @return void
     */
    public function display_seasons_page(): void {
        $this->screens->apply_flash();

        /** @var Competition_Seasons_Admin_Controller $controller */
        $controller = $this->resolve( $this->seasons_controller, Competition_Seasons_Admin_Controller::class );
        $this->complete_request( $controller->seasons_page( $_GET, $_POST ), Competition_Seasons_Page_View_Model::class, 'admin/includes/show-seasons' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Displays the competition modification page through the admin competition screen service.
     *
     * @return void
     */
    public function display_modify_page(): void {
        $this->resolve( $this->competition_screen, Admin_Competition::class )->handle_display( 'modify' );
    }

    /**
     * Displays the competition configuration page through the admin competition screen service.
     *
     * @return void
     */
    public function display_config_page(): void {
        $this->resolve( $this->competition_screen, Admin_Competition::class )->handle_display( 'config' );
    }

    /**
     * Displays the team page through the admin club screen service.
     *
     * @return void
     */
    public function display_team_page(): void {
        $this->resolve( $this->club_screen, Admin_Club::class )->handle_display( 'team' );
    }

    /**
     * Displays the event configuration page through the admin event screen service.
     *
     * @return void
     */
    public function display_event_config_page(): void {
        $this->resolve( $this->event_screen, Admin_Event::class )->display_config_page();
    }
}
