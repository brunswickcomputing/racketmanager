<?php
declare( strict_types=1 );
/**
 * AJAX front-end finance controller
 *
 * @package    RacketManager
 * @subpackage Infrastructure/Wordpress/Ajax
 */

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use JetBrains\PhpStorm\NoReturn;
use Racketmanager\Application\Finance\Commands\Set_Purchase_Order_Handler;
use Racketmanager\Application\General\Queries\Get_Purchase_Order_Handler;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Infrastructure\Security\Security_Service;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Shortcode_View_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Response\Json_Response_Factory;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Services\Finance_Service;
use Racketmanager\RacketManager;

/**
 * WordPress entry point for finance AJAX actions.
 */
class Finance_Ajax_Controller {
    public function __construct(
        private RacketManager $racketmanager,
        private ?Finance_Ajax_Adapter $adapter = null
    ) {}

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

    #[NoReturn]
    public function logged_out_modal(): void {
        $this->send( $this->get_adapter()->logged_out_modal() );
    }

    #[NoReturn]
    public function show_purchase_order_modal(): void {
        $this->send( $this->get_adapter()->show_purchase_order_modal( $this->get_request() ) );
    }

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
        return array_merge( $_GET, $_POST );
    }

    protected function get_adapter(): Finance_Ajax_Adapter {
        if ( $this->adapter !== null ) {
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
        $view_presenter             = $c->has_definition( Shortcode_View_Presenter_Interface::class )
            ? $c->get( Shortcode_View_Presenter_Interface::class )
            : new Shortcode_View_Presenter(
                $c->has_definition( Template_Renderer_Interface::class )
                    ? $c->get( Template_Renderer_Interface::class )
                    : new Shortcode_Template_Renderer(
                        $c->get( View_Renderer_Interface::class ),
                        $c->get( Club_Presenter::class ),
                        $c->get( Player_Presenter::class )
                    )
            );

        return new Finance_Ajax_Adapter(
            $c->has_definition( Security_Service_Interface::class ) ? $c->get( Security_Service_Interface::class ) : new Security_Service(),
            $c->has_definition( Json_Response_Factory::class ) ? $c->get( Json_Response_Factory::class ) : new Json_Response_Factory(),
            $set_purchase_order_handler,
            $get_purchase_order_handler,
            $view_presenter
        );
    }

    #[NoReturn]
    private function send( $response ): void {
        $response->send();
        wp_die();
    }
}
