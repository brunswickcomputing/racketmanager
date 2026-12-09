<?php
declare( strict_types=1 );
/**
 * AJAX front-end tournament controller
 *
 * @package    RacketManager
 * @subpackage Infrastructure/Wordpress/Ajax
 */

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use JetBrains\PhpStorm\NoReturn;
use Racketmanager\RacketManager;

/**
 * WordPress entry point for tournament AJAX actions.
 */
class Tournament_Ajax_Controller {
    public function __construct(
        private RacketManager $racketmanager,
        private ?Tournament_Ajax_Adapter $adapter = null
    ) {}

    public function get_request(): array {
        return array_merge( $_GET, $_POST );
    }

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

    #[NoReturn]
    public function logged_out(): void {
        $this->send( $this->get_adapter()->logged_out() );
    }

    #[NoReturn]
    public function logged_out_modal(): void {
        $this->send( $this->get_adapter()->logged_out_modal() );
    }

    #[NoReturn]
    public function tournament_entry_request(): void {
        $this->send( $this->get_adapter()->tournament_entry_request( $this->get_request() ) );
    }

    #[NoReturn]
    public function tournament_payment_create(): void {
        $this->send( $this->get_adapter()->tournament_payment_create( $this->get_request() ) );
    }

    #[NoReturn]
    public function tournament_withdrawal(): void {
        $this->send( $this->get_adapter()->tournament_withdrawal( $this->get_request() ) );
    }

    #[NoReturn]
    public function confirm_tournament_withdrawal(): void {
        $this->send( $this->get_adapter()->confirm_tournament_withdrawal( $this->get_request() ) );
    }

    #[NoReturn]
    public function team_partner(): void {
        $this->send( $this->get_adapter()->team_partner( $this->get_request() ) );
    }

    #[NoReturn]
    public function validate_partner(): void {
        $this->send( $this->get_adapter()->validate_partner( $this->get_request() ) );
    }

    protected function get_adapter(): Tournament_Ajax_Adapter {
        if ( $this->adapter !== null ) {
            return $this->adapter;
        }

        return $this->racketmanager->container->get( Tournament_Ajax_Adapter::class );
    }

    #[NoReturn]
    private function send( $response ): void {
        $response->send();
        wp_die();
    }
}
