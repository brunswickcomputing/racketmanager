<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Component;

use Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Action_Policy;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Capability;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Failure_Format;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry;
use Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Auth\Login_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Export\Export_Delivery_Adapter;
use Racketmanager\Infrastructure\Wordpress\Portal\Portal_Page_Router;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Rewrites\Rewrite_Rules;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Club_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Competition_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Email_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Event_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\General_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\League_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Login_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Matches_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Message_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Tournament_Shortcode_Adapter;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Public\Shortcodes;
use Racketmanager\RacketManager;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Rest\Rest_Routes;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Registration_Service;
use Throwable;

/**
 * Coordinates frontend component resolution, REST route setup, and AJAX action registrations.
 */
final readonly class Component_Coordinator implements Component_Coordinator_Interface {

    /**
     * Create the service with its dependency container and AJAX registry.
     *
     * @param Simple_Container       $container     simple container.
     * @param Ajax_Registry          $ajax_registry ajax registry.
     * @param Http_Request_Interface $request       HTTP request abstraction.
     *
     * @return void
     */
    public function __construct(
        private Simple_Container $container,
        private Ajax_Registry $ajax_registry,
        private Http_Request_Interface $request
    ) {}

    /**
     * Initialises the application components, including shortcode adapters, rewrite rules,
     * login handling, optional portal page routing, REST routes, AJAX actions, and exports.
     *
     * @param RacketManager $app Application instance to receive initialized components.
     *
     * @return void
     * @throws Throwable When component initialisation fails.
     */
    public function init_components( RacketManager $app ): void {
        $app->shortcodes_general     = $this->container->get( General_Shortcode_Adapter::class );
        $app->shortcodes_club        = $this->container->get( Club_Shortcode_Adapter::class );
        $app->shortcodes_competition = $this->container->get( Competition_Shortcode_Adapter::class );
        $app->shortcodes_email       = $this->container->get( Email_Shortcode_Adapter::class );
        $app->shortcodes_event       = $this->container->get( Event_Shortcode_Adapter::class );
        $app->shortcodes_league      = $this->container->get( League_Shortcode_Adapter::class );
        $app->shortcodes_login       = $this->container->get( Login_Shortcode_Adapter::class );
        $app->shortcodes_match       = $this->container->get( Matches_Shortcode_Adapter::class );
        $app->shortcodes_message     = $this->container->get( Message_Shortcode_Adapter::class );
        $app->shortcodes_tournament  = $this->container->get( Tournament_Shortcode_Adapter::class );
        $app->shortcodes             = new Shortcodes(
            $app,
            league_query_service: $this->optional( League_Query_Service::class ),
            event_query_service: $this->optional( Event_Query_Service::class ),
            league_repository: $this->optional( League_Repository_Interface::class ),
            event_repository: $this->optional( Event_Repository_Interface::class ),
            club_repository: $this->optional( Club_Repository_Interface::class ),
            general_adapter: $app->shortcodes_general,
            tournament_adapter: $app->shortcodes_tournament,
            registration_service: $this->optional( Registration_Service::class ),
            club_presenter: $this->optional( Club_Presenter::class ),
            player_presenter: $this->optional( Player_Presenter::class ),
        );
        $app->rewrites               = $this->container->get( Rewrite_Rules::class );
        $app->login                  = $this->container->get( Login_Action_Adapter::class );

        if ( $this->container->has_definition( Portal_Page_Router::class ) ) {
            $this->container->get( Portal_Page_Router::class )->register_hooks();
        }

        Rest_Routes::single( $app );
        $this->register_ajax_actions();
        $this->handle_exports( $app );
    }

    /**
     * Register AJAX actions using the centralised registry.
     */
    private function register_ajax_actions(): void {
        $registry   = $this->ajax_registry;
        $controller = $this->container->get( Fixture_Ajax_Controller::class );

        $registry->register(
            'match_card',
            [ $controller, 'print_match_card' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::PUBLIC ], 'security', Ajax_Failure_Format::JSON ),
            true
        );
        $registry->register_with_unauthenticated(
            'match_rubber_status',
            [ $controller, 'rubber_status_options' ],
            [ $controller, 'logged_out_modal' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::MODAL )
        );
        $registry->register_with_unauthenticated(
            'set_rubber_status',
            [ $controller, 'set_rubber_status' ],
            [ $controller, 'logged_out' ],
            new Ajax_Action_Policy( 'match-rubber-status', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'match_status',
            [ $controller, 'fixture_status_options' ],
            [ $controller, 'logged_out_modal' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'set_fixture_status',
            [ $controller, 'set_fixture_status' ],
            [ $controller, 'logged_out' ],
            new Ajax_Action_Policy( 'match-status', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'set_match_status',
            [ $controller, 'set_fixture_status' ],
            [ $controller, 'logged_out' ],
            new Ajax_Action_Policy( 'match-status', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'match_option',
            [ $controller, 'show_fixture_option' ],
            [ $controller, 'logged_out_modal' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::MODAL )
        );
        $registry->register_with_unauthenticated(
            'set_fixture_date',
            [ $controller, 'set_fixture_date' ],
            [ $controller, 'logged_out' ],
            new Ajax_Action_Policy( 'match-option', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::MODAL )
        );
        $registry->register_with_unauthenticated(
            'set_match_date',
            [ $controller, 'set_fixture_date' ],
            [ $controller, 'logged_out' ],
            new Ajax_Action_Policy( 'match-option', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::MODAL )
        );
        $registry->register_with_unauthenticated(
            'switch_home_away',
            [ $controller, 'switch_home_away' ],
            [ $controller, 'logged_out' ],
            new Ajax_Action_Policy( 'match-option', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'reset_fixture_result',
            [ $controller, 'reset_fixture_result' ],
            [ $controller, 'logged_out' ],
            new Ajax_Action_Policy( 'match-option', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'update_fixture_header',
            [ $controller, 'update_fixture_header' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'update_match',
            [ $controller, 'update_fixture_result' ],
            [ $controller, 'logged_out' ],
            new Ajax_Action_Policy( 'scores-match', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'update_rubbers',
            [ $controller, 'update_team_match' ],
            [ $controller, 'logged_out' ],
            new Ajax_Action_Policy( 'rubbers-match', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );

        $this->container->get( Club_Ajax_Controller::class )->register_hooks( $registry );
        $this->container->get( Tournament_Ajax_Controller::class )->register_hooks( $registry );
        $this->container->get( Account_Ajax_Controller::class )->register_hooks( $registry );
        $this->container->get( Finance_Ajax_Controller::class )->register_hooks( $registry );
        $this->container->get( Frontend_Ajax_Controller::class )->register_hooks( $registry );
    }

    /**
     * Resolve an optional service without triggering autowiring.
     *
     * @param class-string $id Service identifier.
     *
     * @return mixed|null
     */
    private function optional( string $id ): mixed {
        return $this->container->has_definition( $id ) ? $this->container->get( $id ) : null;
    }

    /**
     * Handle export requests if present in query parameters.
     *
     * @param RacketManager $app plugin.
     *
     * @throws Throwable When export handling fails.
     */
    public function handle_exports( RacketManager $app ): void {
        if ( $this->request->query_value( 'racketmanager_export' ) !== null ) {
            $controller = $this->container->has_definition( Export_Delivery_Adapter::class )
                ? $this->container->get( Export_Delivery_Adapter::class )
                : new Export_Delivery_Adapter( $this->request, $app );
            $controller->handle_export();
        }
    }
}
