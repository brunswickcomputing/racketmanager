<?php
declare( strict_types=1 );
/**
 * AJAX front-end account controller
 *
 * @package    RacketManager
 * @subpackage Infrastructure/Wordpress/Ajax
 */

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use JetBrains\PhpStorm\NoReturn;
use Racketmanager\RacketManager;

/**
 * WordPress entry point for account AJAX actions.
 */
class Account_Ajax_Controller {
    public function __construct(
        private RacketManager $racketmanager,
        private ?Account_Ajax_Adapter $adapter = null
    ) {}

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

    #[NoReturn]
    public function logged_out(): void {
        $this->send( $this->get_adapter()->logged_out() );
    }

    #[NoReturn]
    public function login(): void {
        $this->send( $this->get_adapter()->login( $this->get_request() ) );
    }

    #[NoReturn]
    public function add_favourite(): void {
        $this->send( $this->get_adapter()->add_favourite( $this->get_request() ) );
    }

    #[NoReturn]
    public function get_user_message(): void {
        $this->send( $this->get_adapter()->get_user_message( $this->get_request() ) );
    }

    #[NoReturn]
    public function delete_message(): void {
        $this->send( $this->get_adapter()->delete_message( $this->get_request() ) );
    }

    #[NoReturn]
    public function delete_messages(): void {
        $this->send( $this->get_adapter()->delete_messages( $this->get_request() ) );
    }

    #[NoReturn]
    public function reset_password(): void {
        $this->send( $this->get_adapter()->reset_password( $this->get_request() ) );
    }

    #[NoReturn]
    public function update_account(): void {
        $this->send( $this->get_adapter()->update_account( $this->get_request() ) );
    }

    /**
     * Get merged request parameters with POST precedence.
     *
     * @return array
     */
    public function get_request(): array {
        return array_merge( $_GET, $_POST );
    }

    protected function get_adapter(): Account_Ajax_Adapter {
        if ( $this->adapter !== null ) {
            return $this->adapter;
        }

        return $this->racketmanager->container->get( Account_Ajax_Adapter::class );
    }

    #[NoReturn]
    private function send( $response ): void {
        $response->send();
        wp_die();
    }
}
