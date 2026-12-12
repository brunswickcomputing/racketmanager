<?php
declare( strict_types=1 );
/**
 * AJAX front-end tournament controller
 *
 * @package    RacketManager
 * @subpackage Infrastructure/Wordpress/Ajax
 */

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Infrastructure\Wordpress\Response\Response;
use JetBrains\PhpStorm\NoReturn;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\RacketManager;
use Throwable;

/**
 * WordPress entry point for tournament AJAX actions.
 */
readonly class Tournament_Ajax_Controller {
    /**
     * Creates a tournament AJAX controller with its required services.
     *
     * @param RacketManager                $racketmanager Manager responsible for racket-related tournament operations.
     * @param Http_Request_Interface       $request HTTP request abstraction used to read incoming request data.
     * @param Tournament_Ajax_Adapter|null $adapter Optional adapter for tournament AJAX interactions.
     *
     * @return void
     */
    public function __construct(
        private RacketManager $racketmanager,
        private Http_Request_Interface $request,
        private ?Tournament_Ajax_Adapter $adapter = null
    ) {}

    /**
     * Retrieves the current request input data.
     *
     * @return array<string, mixed>
     *
     * @throws Throwable If the underlying request input retrieval fails.
     */
    public function get_request(): array {
        return $this->request->input();
    }

    /**
     * Registers tournament-related Ajax hooks with authenticated and unauthenticated handlers.
     *
     * This method mutates the supplied registry by adding action callbacks, logged-out fallbacks, nonce policies, capability requirements, and failure response formats.
     *
     * @param Ajax_Registry $registry Ajax registry used to register the tournament action handlers.
     *
     * @return void
     *
     * @throws Throwable If an Ajax action policy cannot be created or the registry fails to register a hook.
     */
    public function register_hooks( Ajax_Registry $registry ): void {
        $registry->register_with_unauthenticated(
            'tournament_entry',
            [ $this, 'tournament_entry_request' ],
            [ $this, 'logged_out' ],
            new Ajax_Action_Policy( 'racketmanager_tournament-entry', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'tournament_payment_create',
            [ $this, 'tournament_payment_create' ],
            [ $this, 'logged_out' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'tournament_withdrawal',
            [ $this, 'tournament_withdrawal' ],
            [ $this, 'logged_out_modal' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::MODAL )
        );
        $registry->register_with_unauthenticated(
            'confirm_tournament_withdrawal',
            [ $this, 'confirm_tournament_withdrawal' ],
            [ $this, 'logged_out_modal' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'team_partner',
            [ $this, 'team_partner' ],
            [ $this, 'logged_out_modal' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::MODAL )
        );
        $registry->register_with_unauthenticated(
            'validate_partner',
            [ $this, 'validate_partner' ],
            [ $this, 'logged_out_modal' ],
            new Ajax_Action_Policy( 'racketmanager_team-partner', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
    }

    /**
     * Sends the logged-out response and terminates execution.
     *
     * @return void
     *
     * @throws Throwable If creating or sending the logged-out response fails.
     */
    #[NoReturn]
    public function logged_out(): void {
        $this->send( $this->get_adapter()->logged_out() );
    }

    /**
     * Sends the logged-out modal response and terminates execution.
     *
     * @return void
     *
     * @throws Throwable If the adapter cannot create the modal response or the response dispatch fails.
     */
    #[NoReturn]
    public function logged_out_modal(): void {
        $this->send( $this->get_adapter()->logged_out_modal() );
    }

    /**
     * Handles a tournament entry request and terminates execution after sending the response.
     *
     * @return void
     *
     * @throws Throwable If retrieving the request or adapter, processing the tournament entry request, or sending the response fails.
     */
    #[NoReturn]
    public function tournament_entry_request(): void {
        $this->send( $this->get_adapter()->tournament_entry_request( $this->get_request() ) );
    }

    /**
     * Creates a tournament payment and sends the adapter response.
     *
     * This method does not return because the response is dispatched through send(), which terminates execution.
     *
     * @return void
     *
     * @throws Throwable If retrieving the adapter or request, creating the payment, or sending the response fails.
     */
    #[NoReturn]
    public function tournament_payment_create(): void {
        $this->send( $this->get_adapter()->tournament_payment_create( $this->get_request() ) );
    }

    /**
     * Handles a tournament withdrawal request and terminates execution.
     *
     * The method delegates the current request to the adapter, sends the resulting response, and does not return.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, adapter handling, or response sending fails.
     */
    #[NoReturn]
    public function tournament_withdrawal(): void {
        $this->send( $this->get_adapter()->tournament_withdrawal( $this->get_request() ) );
    }

    /**
     * Confirms the tournament withdrawal and sends the resulting response.
     *
     * This method does not return because the response dispatch path terminates execution.
     *
     * @return void
     *
     * @throws Throwable If the request retrieval, adapter resolution, withdrawal confirmation, or response dispatch fails.
     */
    #[NoReturn]
    public function confirm_tournament_withdrawal(): void {
        $this->send( $this->get_adapter()->confirm_tournament_withdrawal( $this->get_request() ) );
    }

    /**
     * Sends the team partner response and terminates execution.
     *
     * @return void
     *
     * @throws Throwable If the request, adapter, response creation, or send operation fails.
     */
    #[NoReturn]
    public function team_partner(): void {
        $this->send( $this->get_adapter()->team_partner( $this->get_request() ) );
    }

    /**
     * Validates the current partner request and sends the validation response.
     *
     * This method terminates execution after sending the response.
     *
     * @return void
     *
     * @throws Throwable If request retrieval, adapter validation, or response sending fails.
     */
    #[NoReturn]
    public function validate_partner(): void {
        $this->send( $this->get_adapter()->validate_partner( $this->get_request() ) );
    }

    /**
     * Retrieves the tournament AJAX adapter instance.
     *
     * @return Tournament_Ajax_Adapter The cached adapter or the adapter resolved from the container.
     *
     * @throws ContainerExceptionInterface If the container fails to resolve the adapter.
     * @throws NotFoundExceptionInterface If the adapter service is not registered in the container.
     */
    protected function get_adapter(): Tournament_Ajax_Adapter {
        if ( null !== $this->adapter ) {
            return $this->adapter;
        }

        return $this->racketmanager->container->get( Tournament_Ajax_Adapter::class );
    }

    /**
     * Sends the response and terminates execution.
     *
     * This method does not return because it calls wp_die() after dispatching the response.
     *
     * @param object $response Response object that exposes a send() method.
     *
     * @return void
     *
     * @throws Throwable If the response send operation fails.
     */
    #[NoReturn]
    private function send( object $response ): void {
        Response::from_result( $response )->send();
        wp_die();
    }
}
