<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Infrastructure\Wordpress\Response\Response;
use JetBrains\PhpStorm\NoReturn;
use Racketmanager\Application\Finance\Commands\Set_Purchase_Order_Handler;
use Racketmanager\Application\General\Queries\Get_Purchase_Order_Handler;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Infrastructure\Security\Security_Service;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Shortcode_View_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Response\Json_Response_Factory;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Services\Finance_Service;
use Racketmanager\RacketManager;
use Throwable;

/**
 * WordPress entry point for finance AJAX actions.
 */
readonly class Finance_Ajax_Controller {
    /**
     * Initialises the service with its required dependencies.
     *
     * @param RacketManager             $racketmanager The racket manager used to coordinate racket-related operations.
     * @param Http_Request_Interface    $request The current HTTP request abstraction.
     * @param Finance_Ajax_Adapter|null $adapter Optional adapter for finance AJAX operations.
     *
     * @return void
     */
    public function __construct(
        private RacketManager $racketmanager,
        private Http_Request_Interface $request,
        private ?Finance_Ajax_Adapter $adapter = null
    ) {}

    /**
     * Registers purchase order AJAX hooks with authenticated and unauthenticated handlers.
     *
     * This method mutates the provided registry by adding handlers for displaying and updating purchase order data.
     *
     * @param Ajax_Registry $registry The AJAX registry that receives the purchase order action registrations.
     *
     * @return void
     *
     * @throws Throwable If an AJAX action cannot be registered.
     */
    public function register_hooks( Ajax_Registry $registry ): void {
        $registry->register_with_unauthenticated(
            'purchase_order_modal',
            [ $this, 'show_purchase_order_modal' ],
            [ $this, 'logged_out_modal' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::MODAL )
        );
        $registry->register_with_unauthenticated(
            'set_purchase_order',
            [ $this, 'set_purchase_order' ],
            [ $this, 'logged_out_modal' ],
            new Ajax_Action_Policy( 'purchase-order-update', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
    }

    /**
     * Sends the logged-out modal response and terminates the current request.
     *
     * This method does not return because the response is passed to the request-terminating sender.
     *
     * @return void
     *
     * @throws Throwable If retrieving the adapter, creating the modal response, or sending the response fails.
     */
    #[NoReturn]
    public function logged_out_modal(): void {
        $this->send( $this->get_adapter()->logged_out_modal() );
    }

    /**
     * Displays the purchase order modal response and terminates the current request.
     *
     * This method delegates modal rendering to the configured adapter, sends the resulting response,
     * and does not return because the response sender terminates execution.
     *
     * @return void
     *
     * @throws Throwable If retrieving the request or adapter, rendering the modal, or sending the response fails.
     */
    #[NoReturn]
    public function show_purchase_order_modal(): void {
        $this->send( $this->get_adapter()->show_purchase_order_modal( $this->get_request() ) );
    }

    /**
     * Sets the purchase order through the active adapter and sends the response.
     *
     * This method terminates the current request while sending the adapter response and therefore does not return.
     *
     * @return void
     *
     * @throws Throwable If the request, adapter operation, or response sending fails.
     */
    #[NoReturn]
    public function set_purchase_order(): void {
        $this->send( $this->get_adapter()->set_purchase_order( $this->get_request() ) );
    }

    /**
     * Get merged request parameters with POST precedence.
     *
     * @return array
     */
    public function get_request(): array {
        return $this->request->input();
    }

    /**
     * Resolves the finance AJAX adapter.
     *
     * @return Finance_Ajax_Adapter The resolved or newly constructed finance AJAX adapter.
     *
     * @throws Throwable If required services cannot be resolved or adapter dependencies fail to initialize.
     */
    protected function get_adapter(): Finance_Ajax_Adapter {
        if ( null !== $this->adapter ) {
            return $this->adapter;
        }

        $c = $this->racketmanager->container;
        if ( $c->has_definition( Finance_Ajax_Adapter::class ) ) {
            return $c->get( Finance_Ajax_Adapter::class );
        }

        $finance_service            = $c->get( Finance_Service::class );
        $set_purchase_order_handler = $c->has_definition( Set_Purchase_Order_Handler::class )
            ? $c->get( Set_Purchase_Order_Handler::class )
            : new Set_Purchase_Order_Handler( $finance_service );
        $get_purchase_order_handler = $c->has_definition( Get_Purchase_Order_Handler::class )
            ? $c->get( Get_Purchase_Order_Handler::class )
            : new Get_Purchase_Order_Handler( $finance_service );
        $view_presenter             = $this->resolve_view_presenter( $c );

        return new Finance_Ajax_Adapter(
            $c->has_definition( Security_Service_Interface::class ) ? $c->get( Security_Service_Interface::class ) : new Security_Service(),
            $c->has_definition( Json_Response_Factory::class ) ? $c->get( Json_Response_Factory::class ) : new Json_Response_Factory(),
            $set_purchase_order_handler,
            $get_purchase_order_handler,
            $view_presenter
        );
    }

    /**
     * Resolves the shortcode view presenter from the container or creates a fallback instance.
     *
     * @param object $container Container instance to resolve dependencies from.
     *
     * @return Shortcode_View_Presenter_Interface
     */
    private function resolve_view_presenter( object $container ): Shortcode_View_Presenter_Interface {
        if ( $container->has_definition( Shortcode_View_Presenter_Interface::class ) ) {
            return $container->get( Shortcode_View_Presenter_Interface::class );
        }

        return new Shortcode_View_Presenter( $this->resolve_template_renderer( $container ) );
    }

    /**
     * Resolves the template renderer from the container or instantiates a default shortcode template renderer.
     *
     * @param object $container Container instance to resolve dependencies from.
     *
     * @return Template_Renderer_Interface
     */
    private function resolve_template_renderer( object $container ): Template_Renderer_Interface {
        if ( $container->has_definition( Template_Renderer_Interface::class ) ) {
            return $container->get( Template_Renderer_Interface::class );
        }

        return new Shortcode_Template_Renderer(
            $container->get( View_Renderer_Interface::class ),
            $container->get( Club_Presenter::class ),
            $container->get( Player_Presenter::class )
        );
    }

    /**
     * Sends the response and terminates the current request.
     *
     * This method does not return because it calls wp_die() after sending the response.
     *
     * @param object $response The response instance to send; must provide a send() method.
     *
     * @return void
     */
    #[NoReturn]
    private function send( object $response ): void {
        Response::from_result( $response )->send();
        wp_die();
    }
}
