<?php
declare( strict_types=1 );
/**
 * Presentation Service Provider
 *
 * Registers presentation layer components, presenters, and template renderers in the container.
 *
 * @package RacketManager
 * @subpackage Presentation
 */

namespace Racketmanager\Presentation;

use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Account\Ports\User_Favourites_Gateway_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\League\Ports\League_Query_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Maintenance_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Manager_Interface;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Details_Handler;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Email_Shortcode_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Invoice_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Message_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Player_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Shortcode_View_Presenter_Interface;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Club_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Email_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Favourite_Presenter;
use Racketmanager\Presentation\Presenters\Fixture_Presenter;
use Racketmanager\Presentation\Presenters\Invoice_Presenter;
use Racketmanager\Presentation\Presenters\League_Archive_Presenter;
use Racketmanager\Presentation\Presenters\League_Standings_Presenter;
use Racketmanager\Presentation\Presenters\Match_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Matches_List_Presenter;
use Racketmanager\Presentation\Presenters\Message_Presenter;
use Racketmanager\Presentation\Presenters\Notification_Presenter;
use Racketmanager\Presentation\Presenters\Order_Of_Play_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Results_Checker_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Presentation\Presenters\Team_Details_Presenter;
use Racketmanager\Presentation\Presenters\Team_Match_Row_Presenter;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\RacketManager;
use Racketmanager\Infrastructure\Wordpress\Response\Logging_Json_Response_Factory;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Services\Container\Providers\Service_Provider_Interface;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Relation_Loader_Interface;
use Racketmanager\Application\Notification\Ports\Notification_Presenter_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;

/**
 * Service provider for Presentation layer.
 */
final readonly class Presentation_Service_Provider implements Service_Provider_Interface {

    /**
     * Presentation_Service_Provider constructor.
     *
     * @param RacketManager|null $app Application instance.
     */
    public function __construct(
        private ?RacketManager $app = null
    ) {}

    /**
     * Registers presentation services in the container.
     *
     * @param Simple_Container $container The service container.
     * @return void
     */
    public function register( Simple_Container $container ): void {
        $this->register_core_presenters( $container );
        $this->register_notification_presenters( $container );
        $this->register_competition_presenters( $container );
        $this->register_fixture_presenters( $container );
        $this->register_shortcode_rendering( $container );
    }

    /**
     * Registers core presenters (club, player, favourite, invoice, message).
     *
     * @param Simple_Container $container The service container.
     * @return void
     */
    private function register_core_presenters( Simple_Container $container ): void {
        $container->set( Club_Presenter::class, fn(): Club_Presenter => new Club_Presenter() );

        $this->bind_interface(
            $container,
            Player_Presenter_Interface::class,
            Player_Presenter::class,
            fn( Simple_Container $c ): Player_Presenter_Interface => new Player_Presenter(
                fn() => $c->get( Competition_Shortcode_Presenter::class ),
                $c->get( Option_Gateway_Interface::class )
            )
        );

        $container->set( Favourite_Presenter::class, fn( Simple_Container $c ): Favourite_Presenter => new Favourite_Presenter( $c->get( User_Favourites_Gateway_Interface::class ) ) );

        $this->bind_interface(
            $container,
            Invoice_Presenter_Interface::class,
            Invoice_Presenter::class,
            fn( Simple_Container $c ): Invoice_Presenter_Interface => new Invoice_Presenter(
                $c->has( Manage_Url_Resolver_Interface::class ) ? $c->get( Manage_Url_Resolver_Interface::class ) : null
            )
        );

        $this->bind_interface(
            $container,
            Message_Presenter_Interface::class,
            Message_Presenter::class,
            fn(): Message_Presenter_Interface => new Message_Presenter()
        );
    }

    /**
     * Registers notification and email shortcode presenters.
     *
     * @param Simple_Container $container The service container.
     * @return void
     */
    private function register_notification_presenters( Simple_Container $container ): void {
        $this->bind_interface(
            $container,
            Notification_Presenter_Interface::class,
            Notification_Presenter::class,
            fn( Simple_Container $c ): Notification_Presenter_Interface => new Notification_Presenter(
                $c->get( Team_Repository_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Tournament_Repository_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Fixture_Link_Service_Interface::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( Fixture_Permission_Service_Interface::class ),
                $this->site_url(),
                $this->site_name(),
                $c->get( League_Query_Service_Interface::class ),
                $c->get( Rubber_Repository_Interface::class ),
                $c->get( Option_Gateway_Interface::class )
            )
        );

        $this->bind_interface(
            $container,
            Email_Shortcode_Presenter_Interface::class,
            Email_Shortcode_Presenter::class,
            fn( Simple_Container $c ): Email_Shortcode_Presenter_Interface => new Email_Shortcode_Presenter(
                tournament_lookup: $c->get( Tournament_Lookup_Interface::class ),
                competition_service: $c->get( Competition_Event_Lookup_Interface::class ),
                team_service: $c->get( Team_Service_Interface::class ),
                fixture_link_service: $c->get( Fixture_Link_Service_Interface::class ),
                permission_service: $c->get( Fixture_Permission_Service_Interface::class ),
                site_url: $this->site_url(),
                site_name: $this->site_name(),
                rubber_repository: $c->get( Rubber_Repository_Interface::class ),
                option_gateway: $c->get( Option_Gateway_Interface::class )
            )
        );
    }

    /**
     * Registers competition, tournament, league and club shortcode presenters.
     *
     * @param Simple_Container $container The service container.
     * @return void
     */
    private function register_competition_presenters( Simple_Container $container ): void {
        $container->set(
            Competition_Shortcode_Presenter::class,
            fn( Simple_Container $c ): Competition_Shortcode_Presenter => new Competition_Shortcode_Presenter(
                $c->get( View_Renderer_Interface::class ),
                $c->get( Club_Presenter::class ),
                $c->get( Player_Presenter_Interface::class ),
                option_gateway: $c->get( Option_Gateway_Interface::class )
            )
        );

        $container->set(
            Tournament_Presenter::class,
            fn( Simple_Container $c ): Tournament_Presenter => new Tournament_Presenter(
                date_format: (string) $c->get( Option_Gateway_Interface::class )->get_option( 'date_format', 'Y-m-d' ),
                fixture_detail_service: $c->get( Fixture_Detail_Service_Interface::class ),
                team_match_row_presenter: $c->get( Team_Match_Row_Presenter::class )
            )
        );

        $container->set(
            League_Archive_Presenter::class,
            fn( Simple_Container $c ): League_Archive_Presenter => new League_Archive_Presenter(
                $c->get( Option_Gateway_Interface::class )
            )
        );

        $container->set(
            League_Standings_Presenter::class,
            fn( Simple_Container $c ): League_Standings_Presenter => new League_Standings_Presenter(
                $c->get( View_Renderer_Interface::class ),
                $c->get( Club_Presenter::class ),
                $c->get( Player_Presenter_Interface::class )
            )
        );

        $container->set(
            Order_Of_Play_Presenter::class,
            fn( Simple_Container $c ): Order_Of_Play_Presenter => new Order_Of_Play_Presenter(
                fixture_repository: $c->get( Fixture_Repository_Interface::class ),
                competition_lookup: $c->get( Competition_Lookup_Interface::class ),
                team_service: $c->get( Team_Service_Interface::class ),
                option_gateway: $c->get( Option_Gateway_Interface::class )
            )
        );

        $container->set(
            Team_Details_Presenter::class,
            fn( Simple_Container $c ): Team_Details_Presenter => new Team_Details_Presenter(
                $c->get( Option_Gateway_Interface::class ),
                $c->get( Settings_Service_Interface::class )
            )
        );

        $container->set(
            Club_Shortcode_Presenter::class,
            fn( Simple_Container $c ): Club_Shortcode_Presenter => new Club_Shortcode_Presenter(
                $c->get( View_Renderer_Interface::class ),
                $c->get( Club_Presenter::class ),
                $c->get( Player_Presenter_Interface::class ),
                $c->get( Favourite_Presenter::class )
            )
        );
    }

    /**
     * Registers fixture and match related presenters and adapters.
     *
     * @param Simple_Container $container The service container.
     * @return void
     */
    private function register_fixture_presenters( Simple_Container $container ): void {
        $container->set(
            Team_Match_Row_Presenter::class,
            fn( Simple_Container $c ): Team_Match_Row_Presenter => new Team_Match_Row_Presenter(
                $c->get( Option_Gateway_Interface::class ),
                $c->get( Fixture_Relation_Loader_Interface::class ),
                $c->get( Fixture_Permission_Service_Interface::class ),
                $c->get( Fixture_Link_Service_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( League_Repository_Interface::class )
            )
        );

        $container->set(
            Fixture_Presenter::class,
            fn( Simple_Container $c ): Fixture_Presenter => new Fixture_Presenter(
                $c->get( Fixture_Link_Service_Interface::class ),
                $c->get( Option_Gateway_Interface::class ),
                $c->get( View_Renderer_Interface::class ),
                $c->get( Team_Match_Row_Presenter::class )
            )
        );

        $container->set(
            Fixture_Ajax_Adapter::class,
            fn( Simple_Container $c ): Fixture_Ajax_Adapter => new Fixture_Ajax_Adapter(
                security_service: $c->get( Security_Service_Interface::class ),
                response_factory: new Logging_Json_Response_Factory( $c->get( Json_Response_Factory_Interface::class ) ),
                fixture_detail_service: $c->get( Fixture_Detail_Service_Interface::class ),
                view_renderer: $c->get( View_Renderer_Interface::class ),
                presenter: $c->get( Fixture_Presenter::class ),
                fixture_details_handler: $c->get( Get_Fixture_Details_Handler::class ),
                fixture_repository: $c->get( Fixture_Repository_Interface::class ),
                rubber_repository: $c->get( Rubber_Repository_Interface::class ),
                league_repository: $c->get( League_Repository_Interface::class ),
                event_repository: $c->get( Event_Repository_Interface::class ),
                fixture_maintenance_service: $c->get( Fixture_Maintenance_Service_Interface::class ),
                fixture_result_manager: $c->get( Fixture_Result_Manager_Interface::class )
            )
        );

        $container->set(
            Results_Checker_Presenter::class,
            fn( Simple_Container $c ): Results_Checker_Presenter => new Results_Checker_Presenter(
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Fixture_Detail_Service_Interface::class )
            )
        );

        $container->set(
            Matches_List_Presenter::class,
            fn( Simple_Container $c ): Matches_List_Presenter => new Matches_List_Presenter(
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( View_Renderer_Interface::class ),
                $c->get( Tournament_Presenter::class ),
                $c->get( Club_Presenter::class ),
                $c->get( Player_Presenter_Interface::class ),
                $c->get( Fixture_Link_Service_Interface::class ),
                $c->get( Fixture_Permission_Service_Interface::class ),
                $c->get( Rubber_Repository_Interface::class )
            )
        );

        $container->set(
            Match_Shortcode_Presenter::class,
            fn( Simple_Container $c ): Match_Shortcode_Presenter => new Match_Shortcode_Presenter(
                $c->get( Shortcode_View_Presenter_Interface::class ),
                $c->get( Fixture_Presenter::class ),
                $c->get( Player_Reader_Interface::class )
            )
        );
    }

    /**
     * Registers the shortcode template renderer and view presenter.
     *
     * @param Simple_Container $container The service container.
     * @return void
     */
    private function register_shortcode_rendering( Simple_Container $container ): void {
        $this->bind_interface(
            $container,
            Template_Renderer_Interface::class,
            Shortcode_Template_Renderer::class,
            fn( Simple_Container $c ): Template_Renderer_Interface => new Shortcode_Template_Renderer(
                $c->get( View_Renderer_Interface::class ),
                $c->get( Club_Presenter::class ),
                $c->get( Player_Presenter_Interface::class ),
                $c->get( Favourite_Presenter::class )
            )
        );

        $this->bind_interface(
            $container,
            Shortcode_View_Presenter_Interface::class,
            Shortcode_View_Presenter::class,
            fn( Simple_Container $c ): Shortcode_View_Presenter_Interface => new Shortcode_View_Presenter(
                $c->get( Template_Renderer_Interface::class )
            )
        );
    }

    /**
     * Registers a factory under an interface ID and aliases the concrete class to it.
     *
     * @param Simple_Container $c         The service container.
     * @param string           $interface_service Interface (service) ID.
     * @param string           $concrete  Concrete class name to alias.
     * @param callable         $factory   Service factory.
     *
     * @return void
     */
    private function bind_interface( Simple_Container $c, string $interface_service, string $concrete, callable $factory ): void {
        $c->set( $interface_service, $factory );
        $c->alias( $concrete, $interface_service );
    }

    /**
     * Returns the site URL from the application, or an empty string.
     *
     * @return string
     */
    private function site_url(): string {
        return $this->app?->site_url ?? '';
    }

    /**
     * Returns the site name from the application, or an empty string.
     *
     * @return string
     */
    private function site_name(): string {
        return $this->app?->site_name ?? '';
    }
}
