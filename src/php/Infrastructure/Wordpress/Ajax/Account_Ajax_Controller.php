<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Infrastructure\Wordpress\Response\Response;
use JetBrains\PhpStorm\NoReturn;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Throwable;

/**
 * WordPress entry point for account AJAX actions.
 */
readonly class Account_Ajax_Controller {
    /**
     * Initialises the account AJAX handler with its required dependencies.
     *
     * @param Account_Ajax_Adapter   $adapter Handles account AJAX operations.
     * @param Http_Request_Interface $request Provides the current HTTP request data.
     *
     * @return void
     */
    public function __construct(
        private Account_Ajax_Adapter $adapter,
        private Http_Request_Interface $request
    ) {}

    /**
     * Registers account-related AJAX hooks with the provided registry.
     *
     * This method mutates the registry by adding authenticated and unauthenticated handlers with their nonce, capability, and failure-format policies.
     *
     * @param Ajax_Registry $registry Registers AJAX actions and their associated callbacks.
     *
     * @return void
     *
     * @throws Throwable If an AJAX policy cannot be created or a hook cannot be registered.
     */
    public function register_hooks( Ajax_Registry $registry ): void {
        $registry->register(
            'add_favourite',
            [ $this, 'add_favourite' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'get_message',
            [ $this, 'get_user_message' ],
            [ $this, 'logged_out' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'delete_message',
            [ $this, 'delete_message' ],
            [ $this, 'logged_out' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register(
            'delete_messages',
            [ $this, 'delete_messages' ],
            new Ajax_Action_Policy( 'racketmanager_delete-messages', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_unauthenticated(
            'deletes_message',
            [ $this, 'logged_out' ],
            new Ajax_Action_Policy( 'racketmanager_delete-messages', [ Ajax_Capability::PUBLIC ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_unauthenticated(
            'reset_password',
            [ $this, 'reset_password' ],
            new Ajax_Action_Policy( 'reset_password', [ Ajax_Capability::PUBLIC ], 'racketmanager_nonce', Ajax_Failure_Format::JSON )
        );
        $registry->register_unauthenticated(
            'login',
            [ $this, 'login' ],
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::PUBLIC ], 'security', Ajax_Failure_Format::JSON )
        );
        $registry->register_with_unauthenticated(
            'update_account',
            [ $this, 'update_account' ],
            [ $this, 'login' ],
            new Ajax_Action_Policy( 'member_account', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce', Ajax_Failure_Format::JSON ),
            new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::PUBLIC ], 'security', Ajax_Failure_Format::JSON )
        );
    }

    /**
     * Sends the logged-out response and terminates execution.
     *
     * @return void
     *
     * @throws Throwable If the logged-out response cannot be created, or sending fails.
     */
    #[NoReturn]
    public function logged_out(): void {
        $this->send( $this->adapter->logged_out() );
    }

    /**
     * Handles the current login request and sends the adapter response.
     *
     * This method does not return to the caller after sending the response.
     *
     * @return void
     *
     * @throws Throwable When retrieving the request, logging in, or sending the response fails.
     */
    #[NoReturn]
    public function login(): void {
        $this->send( $this->adapter->login( $this->get_request() ) );
    }

    /**
     * Adds the current request's favourite item and sends the adapter response.
     *
     * This method terminates execution through the response sender and is not expected to return.
     *
     * @return void
     *
     * @throws Throwable If retrieving the request, adding the favourite, or sending the response fails.
     */
    #[NoReturn]
    public function add_favourite(): void {
        $this->send( $this->adapter->add_favourite( $this->get_request() ) );
    }

    /**
     * Sends the current user's message response and terminates execution.
     *
     * @return void
     *
     * @throws Throwable If retrieving the request, generating the user message, or sending the response fails.
     */
    #[NoReturn]
    public function get_user_message(): void {
        $this->send( $this->adapter->get_user_message( $this->get_request() ) );
    }

    /**
     * Deletes the requested message and terminates the current request.
     *
     * Dispatches the delete operation through the configured adapter, sends the resulting response, and does not return control to the caller.
     *
     * @return void
     *
     * @throws Throwable If resolving the request, deleting the message, or sending the response fails.
     */
    #[NoReturn]
    public function delete_message(): void {
        $this->send( $this->adapter->delete_message( $this->get_request() ) );
    }

    /**
     * Deletes messages for the current request and terminates the current request.
     *
     * Dispatches the current request to the adapter and sends its response, so this
     * method does not return to the caller.
     *
     * @return void
     *
     * @throws Throwable If the request cannot be resolved, deletion fails, or the response cannot be sent.
     */
    #[NoReturn]
    public function delete_messages(): void {
        $this->send( $this->adapter->delete_messages( $this->get_request() ) );
    }

    /**
     * Resets the password and terminates the current request with the adapter response.
     *
     * @return void
     *
     * @throws Throwable If retrieving the request, resetting the password, or sending the response fails.
     */
    #[NoReturn]
    public function reset_password(): void {
        $this->send( $this->adapter->reset_password( $this->get_request() ) );
    }

    /**
     * Updates the account through the adapter and sends the response.
     *
     * This method terminates the current request after dispatching the adapter response.
     *
     * @return void
     *
     * @throws Throwable If retrieving the request, updating the account, or sending the response fails.
     */
    #[NoReturn]
    public function update_account(): void {
        $this->send( $this->adapter->update_account( $this->get_request() ) );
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
     * Sends the response and terminates the current request.
     *
     * @param object $response Response-like object that provides a send method.
     *
     * @return void
     */
    #[NoReturn]
    private function send( object $response ): void {
        Response::from_result( $response )->send();
        wp_die();
    }
}
