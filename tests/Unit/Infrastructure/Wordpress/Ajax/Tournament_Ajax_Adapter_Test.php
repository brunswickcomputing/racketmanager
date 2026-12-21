<?php

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Ajax;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Tournament\Commands\Create_Tournament_Payment_Handler;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Entry_Handler;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Partner_Handler;
use Racketmanager\Application\Tournament\Commands\Withdraw_Tournament_Entry_Handler;
use Racketmanager\Application\Tournament\DTO\Tournament_Entry_Request_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Entry_Response_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Partner_Request_DTO;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Application\Finance\Exceptions\Stripe_API_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception;
use RuntimeException;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Request_Guard;
use Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Controller;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Json_Result;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

class Tournament_Ajax_Adapter_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Stub|Security_Service_Interface $security_service;
    private Competition_Entry_Service|MockObject|Stub $competition_entry_service;
    private Finance_Service|MockObject|Stub $finance_service;
    private Tournament_Ajax_Adapter $adapter;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $this->security_service          = $this->createStub( Security_Service_Interface::class );
        $this->competition_entry_service = $this->createStub( Competition_Entry_Service::class );
        $this->finance_service           = $this->createStub( Finance_Service::class );
        $this->adapter                   = $this->make_adapter();
        $GLOBALS['wp_stubs_get_current_user_id'] = 1;
    }

    protected function tearDown(): void {
        unset(
            $GLOBALS['wp_stubs_get_current_user_id'],
            $GLOBALS['wp_stubs_current_user_id']
        );
        remove_shortcode( 'event-partner' );
        $this->restore_globals();
        parent::tearDown();
    }

    private function make_adapter(
        ?Tournament_Service $tournament_service = null,
        ?Submit_Tournament_Entry_Handler $entry_handler = null,
        ?Withdraw_Tournament_Entry_Handler $withdraw_handler = null,
        ?Submit_Tournament_Partner_Handler $partner_handler = null
    ): Tournament_Ajax_Adapter {
        $response_factory = $this->createStub( Json_Response_Factory_Interface::class );
        $response_factory->method( 'create_success_response' )->willReturnCallback(
            static function ( $data, $status = null ) {
                return new Json_Result( $data, $status ?? 200 );
            }
        );
        $response_factory->method( 'create_error_response' )->willReturnCallback(
            static function ( $data, $status = null ) {
                return new Json_Result( $data, $status ?? 400 );
            }
        );
        $response_factory->method( 'create_raw_response' )->willReturnCallback(
            static function ( $content, $status = null ) {
                return new Json_Result( $content, $status ?? 200 );
            }
        );

        return new Tournament_Ajax_Adapter(
            $this->security_service,
            $response_factory,
            withdraw_tournament_entry_handler: $withdraw_handler ?? new Withdraw_Tournament_Entry_Handler( $this->competition_entry_service ),
            create_tournament_payment_handler: new Create_Tournament_Payment_Handler( $this->finance_service ),
            submit_tournament_partner_handler: $partner_handler ?? new Submit_Tournament_Partner_Handler( $this->competition_entry_service ),
            submit_tournament_entry_handler: $entry_handler ?? new Submit_Tournament_Entry_Handler( $this->competition_entry_service ),
            tournament_service: $tournament_service
        );
    }

    public function test_register_hooks_uses_single_priv_and_nopriv_ownership(): void {
        $controller = new Tournament_Ajax_Controller( $this->createStub( \Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Adapter::class ), new Wp_Http_Request() );
        $guard      = $this->createStub( Ajax_Request_Guard::class );
        $registry   = new Ajax_Registry( $guard );
        $GLOBALS['wp_action_hooks'] = array();
        $controller->register_hooks( $registry );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_tournament_entry', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_tournament_entry'][0] );
        $this->assertSame( array( $controller, 'logged_out' ), $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_tournament_entry'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_tournament_payment_create', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_tournament_payment_create'][0] );
        $this->assertSame( array( $controller, 'logged_out' ), $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_tournament_payment_create'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_tournament_withdrawal', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_tournament_withdrawal'][0] );
        $this->assertSame( array( $controller, 'logged_out_modal' ), $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_tournament_withdrawal'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_confirm_tournament_withdrawal', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_confirm_tournament_withdrawal'][0] );
        $this->assertSame( array( $controller, 'logged_out_modal' ), $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_confirm_tournament_withdrawal'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_team_partner', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_team_partner'][0] );
        $this->assertSame( array( $controller, 'logged_out_modal' ), $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_team_partner'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_validate_partner', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_validate_partner'][0] );
        $this->assertSame( array( $controller, 'logged_out_modal' ), $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_validate_partner'][0] );

        $this->assertCount( 1, $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_tournament_entry'] );
    }

    public function test_tournament_entry_rejects_invalid_nonce(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $post['racketmanager_nonce']    = 'bad';

        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->never() )->method( 'request_tournament_entry' );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->tournament_entry_request( $post ?? [] );
        $data     = $response->get_content();
        $this->assertSame( 403, $response->get_status_code() );
        $this->assertStringContainsString( 'expired or is invalid', $data->msg );
    }

    public function test_tournament_entry_success_maps_request_dto(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $tournament = $this->createStub( Tournament::class );
        $tournament_service = $this->createStub( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $post = array(
            'racketmanager_nonce' => 'valid',
            'tournament_id'       => 8,
            'playerId'            => 3,
            'clubId'              => 2,
            'season'              => '2026',
        );
        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->once() )
            ->method( 'request_tournament_entry' )
            ->with(
                $this->callback(
                    static fn( $request ): bool =>
                    $request instanceof Tournament_Entry_Request_DTO
                    && 8 === $request->tournament_id
                    && 3 === $request->player_id
                    && 2 === $request->club_id
                    && '2026' === $request->season
                )
            )
            ->willReturn( new Tournament_Entry_Response_DTO( 200, 'Entered', 'success', '/pay', true ) );
        $this->adapter = $this->make_adapter( $tournament_service );

        $response = $this->adapter->tournament_entry_request( $post ?? [] );
        $data     = $response->get_content();
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'Entered', $data[0] );
        $this->assertSame( 'success', $data[1] );
        $this->assertTrue( $data[2] );
        $this->assertSame( '/pay', $data[3] );
    }

    public function test_tournament_entry_uses_injected_handler_after_auth_and_event_validation(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $tournament = $this->createStub( Tournament::class );
        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->expects( $this->once() )->method( 'get_tournament' )->with( 8 )->willReturn( $tournament );
        $tournament_service->expects( $this->once() )->method( 'get_unavailable_entry_events' )
            ->with( $tournament, [ 7 ] )->willReturn( [] );
        $service = $this->createMock( Competition_Entry_Service::class );
        $service->expects( $this->once() )->method( 'request_tournament_entry' )
            ->with( $this->callback( static fn( Tournament_Entry_Request_DTO $dto ): bool => isset( $dto->entries[7] ) && 8 === $dto->tournament_id ) )
            ->willReturn( new Tournament_Entry_Response_DTO( 200, 'Entered', 'success', '/pay', true ) );
        $handler = new Submit_Tournament_Entry_Handler( $service );
        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->never() )->method( 'request_tournament_entry' );
        $adapter = $this->make_adapter( $tournament_service, $handler );

        $response = $adapter->tournament_entry_request(
            [
                'racketmanager_nonce' => 'valid',
                'tournament_id' => 8,
                'event' => [ '7' ],
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( [ 'Entered', 'success', true, '/pay' ], $response->get_content() );
    }

    public function test_tournament_entry_missing_nonce_returns_request_error(): void {
        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->never() )->method( 'request_tournament_entry' );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->tournament_entry_request( array() );

        $this->assertSame( 403, $response->get_status_code() );
        $this->assertStringContainsString( 'problem with your request', $response->get_content()->msg );
    }

    public function test_tournament_entry_validation_failure(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $tournament = $this->createStub( Tournament::class );
        $tournament_service = $this->createStub( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $post    = array( 'racketmanager_nonce' => 'valid', 'tournament_id' => 8 );
        $error = new Validation_Failed_Exception( array( 'event' => 'Pick an event' ) );
        $this->competition_entry_service = $this->createStub( Competition_Entry_Service::class );
        $this->competition_entry_service->method( 'request_tournament_entry' )->willThrowException( $error );
        $this->adapter = $this->make_adapter( $tournament_service );

        $response = $this->adapter->tournament_entry_request( $post ?? [] );
        $data     = $response->get_content();
        $this->assertSame( 400, $response->get_status_code() );
        $this->assertSame( 'Errors in tournament entry form', $data->msg );
        $this->assertContains( 'event', $data->err_flds );
    }

    public function test_tournament_entry_coded_failure_maps_codes_to_text_and_keeps_legacy_text(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $tournament         = $this->createStub( Tournament::class );
        $tournament_service = $this->createStub( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $error = new Validation_Failed_Exception(
            array(
                'contactemail' => 'email_used_by',
                'event'        => 'Legacy event text',
                'season'       => 'season_not_found',
            ),
            null,
            400,
            null,
            array(
                'contactemail' => 'email_used_by',
                'season'       => 'season_not_found',
            ),
            array(),
            array( 'contactemail' => array( 'name' => 'Jo Bloggs' ) )
        );
        $this->competition_entry_service = $this->createStub( Competition_Entry_Service::class );
        $this->competition_entry_service->method( 'request_tournament_entry' )->willThrowException( $error );
        $this->adapter = $this->make_adapter( $tournament_service );

        $response = $this->adapter->tournament_entry_request( array( 'racketmanager_nonce' => 'valid', 'tournament_id' => 8 ) );
        $data     = $response->get_content();
        $this->assertSame( 400, $response->get_status_code() );
        $this->assertSame( array( 'contactemail', 'event', 'season' ), $data->err_flds );
        $this->assertSame( array( 'Email address already used by Jo Bloggs', 'Legacy event text', 'Season not found' ), $data->err_msgs );
    }

    public function test_tournament_entry_coded_headline_maps_code_to_text(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $tournament         = $this->createStub( Tournament::class );
        $tournament_service = $this->createStub( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $error = new Validation_Failed_Exception(
            array( 'tournament' => 'not_open_for_entries' ),
            null,
            400,
            null,
            array( 'tournament' => 'not_open_for_entries' )
        );
        $this->competition_entry_service = $this->createStub( Competition_Entry_Service::class );
        $this->competition_entry_service->method( 'request_tournament_entry' )->willThrowException( $error );
        $this->adapter = $this->make_adapter( $tournament_service );

        $response = $this->adapter->tournament_entry_request( array( 'racketmanager_nonce' => 'valid', 'tournament_id' => 8 ) );
        $data     = $response->get_content();
        $this->assertSame( 400, $response->get_status_code() );
        $this->assertSame( 'Tournament not open for entries', $data->msg );
        $this->assertSame( array( 'Tournament not open for entries' ), $data->err_msgs );
    }

    public function test_validate_partner_coded_failure_maps_codes_to_text(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $error = new Validation_Failed_Exception(
            array( 'partner' => 'partner_too_old' ),
            null,
            422,
            null,
            array( 'partner' => 'partner_too_old' )
        );
        $this->competition_entry_service = $this->createStub( Competition_Entry_Service::class );
        $this->competition_entry_service->method( 'validate_tournament_partner' )->willThrowException( $error );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_partner( array( 'racketmanager_nonce' => 'valid', 'partner' => 'Jane', 'partnerId' => 15, 'eventId' => 4 ) );
        $data     = $response->get_content();
        $this->assertSame( 422, $response->get_status_code() );
        $this->assertSame( array( 'Partner is too old' ), $data->err_msgs );
        $this->assertSame( 'Partner is too old', $data->msg );
    }

    public function test_validate_partner_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = array(
            'racketmanager_nonce' => 'valid',
            'modal'               => 'partner-modal',
            'partnerId'           => 15,
            'partner'             => 'Jane Doe',
            'eventId'             => 4,
        );
        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->once() )
            ->method( 'validate_tournament_partner' )
            ->with( $this->isInstanceOf( Tournament_Partner_Request_DTO::class ) )
            ->willReturn( true );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_partner( $post ?? [] );
        $data     = $response->get_content();
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'partner-modal', $data[0] );
        $this->assertSame( 15, $data[1] );
        $this->assertSame( 'Jane Doe', $data[2] );
        $this->assertSame( 4, $data[3] );
    }

    public function test_validate_partner_rejects_missing_and_invalid_nonce_without_calling_handler(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $handler = $this->createMock( Submit_Tournament_Partner_Handler::class );
        $handler->expects( $this->never() )->method( 'handle' );
        $adapter = $this->make_adapter( partner_handler: $handler );

        foreach ( [
            [ [], 'problem with your request' ],
            [ [ 'racketmanager_nonce' => 'invalid' ], 'expired or is invalid' ],
        ] as [ $request, $message ] ) {
            $response = $adapter->validate_partner( $request );
            $data     = $response->get_content();

            $this->assertSame( 403, $response->get_status_code() );
            $this->assertTrue( $data->error );
            $this->assertSame( 403, $data->status );
            $this->assertSame( [], $data->err_flds );
            $this->assertSame( [], $data->err_msgs );
            $this->assertStringContainsString( $message, $data->msg );
        }
    }

    public function test_confirm_withdrawal_rejects_missing_and_invalid_nonce_without_calling_handler(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $handler = $this->createMock( Withdraw_Tournament_Entry_Handler::class );
        $handler->expects( $this->never() )->method( 'handle' );
        $adapter = $this->make_adapter( withdraw_handler: $handler );

        foreach ( [
            [ [], 'problem with your request' ],
            [ [ 'security' => 'invalid' ], 'expired or is invalid' ],
        ] as [ $request, $message ] ) {
            $response = $adapter->confirm_tournament_withdrawal( $request );
            $data     = $response->get_content();

            $this->assertSame( 403, $response->get_status_code() );
            $this->assertTrue( $data->error );
            $this->assertSame( 403, $data->status );
            $this->assertSame( [], $data->err_flds );
            $this->assertSame( [], $data->err_msgs );
            $this->assertStringContainsString( $message, $data->msg );
        }
    }

    public function test_confirm_withdrawal_success_with_refund(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post    = array( 'security' => 'valid', 'tournament_id' => 8, 'playerId' => 3 );
        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->once() )
            ->method( 'confirm_tournament_withdrawal' )
            ->with( 8, 3 )
            ->willReturn( 1.0 );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->confirm_tournament_withdrawal( $post ?? [] );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertStringContainsString( 'refund will be issued', $response->get_content() );
    }

    public function test_confirm_withdrawal_not_found(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post    = array( 'security' => 'valid', 'tournament_id' => 8, 'playerId' => 3 );
        $this->competition_entry_service = $this->createStub( Competition_Entry_Service::class );
        $this->competition_entry_service->method( 'confirm_tournament_withdrawal' )
            ->willThrowException( new Tournament_Not_Found_Exception( 'Missing tournament' ) );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->confirm_tournament_withdrawal( $post ?? [] );
        $this->assertSame( 404, $response->get_status_code() );
        $this->assertContains( 'Missing tournament', $response->get_content()->err_msgs );
    }

    public function test_confirm_withdrawal_maps_withdrawal_failed_exception_to_500(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post    = array( 'security' => 'valid', 'tournament_id' => 8, 'playerId' => 3 );
        $this->competition_entry_service = $this->createStub( Competition_Entry_Service::class );
        $this->competition_entry_service->method( 'confirm_tournament_withdrawal' )
            ->willThrowException( new Tournament_Withdrawal_Failed_Exception( 'Tournament withdrawal could not be saved' ) );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->confirm_tournament_withdrawal( $post ?? [] );
        $this->assertSame( 500, $response->get_status_code() );
        $this->assertContains( 'Tournament withdrawal could not be saved', $response->get_content()->err_msgs );
    }

    public function test_confirm_withdrawal_maps_transaction_runtime_exception_to_500_generic_error(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post    = array( 'security' => 'valid', 'tournament_id' => 8, 'playerId' => 3 );
        $this->competition_entry_service = $this->createStub( Competition_Entry_Service::class );
        $this->competition_entry_service->method( 'confirm_tournament_withdrawal' )
            ->willThrowException( new RuntimeException( 'Database connection dropped during commit' ) );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->confirm_tournament_withdrawal( $post ?? [] );
        $this->assertSame( 500, $response->get_status_code() );
        $this->assertContains( 'Tournament withdrawal could not be processed', $response->get_content()->err_msgs );
        $this->assertNotContains( 'Database connection dropped during commit', (array) $response->get_content()->err_msgs );
    }

    public function test_payment_create_returns_client_secret(): void {
        $post = array( 'invoiceId' => 11, 'tournament_id' => 8, 'playerId' => 3 );
        $this->finance_service = $this->createMock( Finance_Service::class );
        $this->finance_service->expects( $this->once() )
            ->method( 'create_tournament_payment_request' )
            ->with( 8, 3, 11 )
            ->willReturn( 'pi_test_secret' );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->tournament_payment_create( $post ?? [] );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'pi_test_secret', $response->get_content() );
    }

    public function test_payment_create_maps_stripe_error(): void {
        $post = array( 'invoiceId' => 11, 'tournament_id' => 8, 'playerId' => 3 );
        $this->finance_service = $this->createStub( Finance_Service::class );
        $this->finance_service->method( 'create_tournament_payment_request' )
            ->willThrowException( new Stripe_API_Exception( 'card declined' ) );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->tournament_payment_create( $post ?? [] );
        $this->assertSame( 500, $response->get_status_code() );
        $this->assertSame( 'card declined', $response->get_content()['error'] );
    }

    public function test_logged_out_modal_payload(): void {
        $response = $this->adapter->logged_out_modal();
        $data     = $response->get_content();
        $this->assertSame( 401, $response->get_status_code() );
        $this->assertStringContainsString( 'Must be logged in', $data[0] );
        $this->assertStringContainsString( 'alert', $data[1] );
    }

    public function test_tournament_withdrawal_nonce_failure_is_raw_message_with_status_200(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $post    = array( 'security' => 'bad', 'tournamentId' => 8 );

        $response = $this->adapter->tournament_withdrawal( $post ?? [] );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertIsString( $response->get_content() );
        $this->assertStringContainsString( 'expired or is invalid', $response->get_content() );
    }

    public function test_tournament_withdrawal_missing_nonce_message(): void {
        $response = $this->adapter->tournament_withdrawal( array() );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertIsString( $response->get_content() );
        $this->assertStringContainsString( 'problem with your request', $response->get_content() );
    }

    public function test_tournament_withdrawal_modal_success_returns_html(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post    = array( 'security' => 'ok', 'tournamentId' => 8, 'modal' => 'm' );

        $response = $this->adapter->tournament_withdrawal( $post ?? [] );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertStringContainsString( 'tournament-withdrawal', $response->get_content() );
    }

    public function test_team_partner_success_returns_html(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post    = array( 'security' => 'ok', 'eventId' => 4 );

        $response = $this->adapter->team_partner( $post ?? [] );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertStringContainsString( 'event-partner', $response->get_content() );
    }

    public function test_team_partner_nonce_failure_is_alert_html_with_403(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $post    = array( 'security' => 'bad' );

        $response = $this->adapter->team_partner( $post ?? [] );
        $this->assertSame( 403, $response->get_status_code() );
        $this->assertStringContainsString( 'alert', $response->get_content() );
    }

    public function test_validate_partner_preserves_validation_status(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'racketmanager_nonce' => 'valid',
            'partner'             => 'Jane Doe',
            'partnerId'           => 15,
            'eventId'             => 4,
        ];

        $wp_error = new Validation_Failed_Exception( array( 'partner' => 'Partner is not eligible' ), null, 422 );
        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->once() )
            ->method( 'validate_tournament_partner' )
            ->willThrowException( $wp_error );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_partner( $post );
        $this->assertSame( 422, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertTrue( $content->error );
        $this->assertSame( 422, $content->status );
    }

    public function test_team_partner_sanitizes_malicious_season(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $received_args = null;
        $stub = static function ( $args ) use ( &$received_args ) {
            $received_args = $args;
            return 'modal-content';
        };
        add_shortcode( 'event-partner', $stub );

        $post = [
            'security' => 'ok',
            'eventId'  => 4,
            'season'   => '<script>alert(1)</script>',
        ];

        $response = $this->adapter->team_partner( $post );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertNotNull( $received_args );
        $this->assertSame( '', $received_args['season'] );
    }

    public function test_tournament_entry_request_rejects_disallowed_event_and_does_not_call_service(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $tournament = $this->createStub( Tournament::class );

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->expects( $this->once() )
            ->method( 'get_tournament' )
            ->with( 8 )
            ->willReturn( $tournament );
        $tournament_service->expects( $this->once() )
            ->method( 'get_unavailable_entry_events' )
            ->with( $tournament, [ 42, 99 ] )
            ->willReturn( [ 99 ] );

        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->never() )
            ->method( 'request_tournament_entry' );

        $adapter = $this->make_adapter( $tournament_service );

        $post = [
            'racketmanager_nonce' => 'valid',
            'tournament_id'       => 8,
            'tournamentId'        => 999,
            'playerId'            => 3,
            'clubId'              => 1,
            'season'              => '2026',
            'event'               => [ 42, 99 ],
            'eventFee'            => [ 42 => '10.00', 99 => '10.00' ],
        ];

        $response = $adapter->tournament_entry_request( $post );
        $this->assertSame( 422, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertTrue( $content->error );
        $this->assertSame( 422, $content->status );
        $this->assertSame( [ 'event' ], $content->err_flds );
        $this->assertSame( [ 'Event is not open for entry in this tournament' ], $content->err_msgs );
    }

    public function test_tournament_entry_request_allows_valid_event_and_calls_service(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $tournament = $this->createStub( Tournament::class );

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->expects( $this->once() )
            ->method( 'get_tournament' )
            ->with( 8 )
            ->willReturn( $tournament );
        $tournament_service->expects( $this->once() )
            ->method( 'get_unavailable_entry_events' )
            ->with( $tournament, [ 42 ] )
            ->willReturn( [] );

        $entry_response = new Tournament_Entry_Response_DTO(
            200,
            'Entry successful',
            'success',
            '/tournament/8/',
            false
        );

        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->once() )
            ->method( 'request_tournament_entry' )
            ->with(
                $this->callback(
                    static fn( Tournament_Entry_Request_DTO $dto ): bool =>
                    8 === $dto->tournament_id && [ 42 ] === array_keys( $dto->entries )
                )
            )
            ->willReturn( $entry_response );

        $adapter = $this->make_adapter( $tournament_service );

        $post = [
            'racketmanager_nonce' => 'valid',
            'tournament_id'       => 8,
            'tournamentId'        => 999,
            'playerId'            => 3,
            'clubId'              => 1,
            'season'              => '2026',
            'event'               => [ 42 ],
            'eventFee'            => [ 42 => '10.00' ],
        ];

        $response = $adapter->tournament_entry_request( $post );
        $this->assertSame( 200, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertSame( 'Entry successful', $content[0] );
    }

    public function test_tournament_entry_request_rejects_foreign_event_id_with_422_when_service_reports_it_unavailable(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $tournament         = $this->createStub( Tournament::class );
        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $tournament_service->expects( $this->once() )
            ->method( 'get_unavailable_entry_events' )
            ->with( $tournament, [ 1 ] )
            ->willReturn( [ 1 ] );
        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->never() )->method( 'request_tournament_entry' );

        $response = $this->make_adapter( $tournament_service )->tournament_entry_request(
            [
                'racketmanager_nonce' => 'valid',
                'tournament_id'       => 8,
                'playerId'            => 3,
                'clubId'              => 1,
                'season'              => '2026',
                'event'               => [ 1 ],
                'eventFee'            => [ 1 => '10.00' ],
            ]
        );

        $this->assertSame( 422, $response->get_status_code() );
        $this->assertSame( [ 'Event is not open for entry in this tournament' ], $response->get_content()->err_msgs );
    }

    public function test_tournament_entry_request_rejects_unresolved_tournament(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->expects( $this->once() )
            ->method( 'get_tournament' )
            ->with( 8 )
            ->willReturn( null );

        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->never() )
            ->method( 'request_tournament_entry' );

        $adapter = $this->make_adapter( $tournament_service );
        $response = $adapter->tournament_entry_request(
            [
                'racketmanager_nonce' => 'valid',
                'tournament_id'       => 8,
                'playerId'            => 3,
                'event'               => [ 42 ],
                'eventFee'            => [ 42 => '10.00' ],
            ]
        );

        $this->assertSame( 404, $response->get_status_code() );
        $this->assertSame( [ 'tournament' ], $response->get_content()->err_flds );
    }

    public function test_team_partner_sanitizes_wrong_tournament_season_to_null(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $tournament = new Tournament();
        $tournament->set_season( '2026' );
        $tournament_service = $this->createStub( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )
            ->willReturn( $tournament );

        $adapter = $this->make_adapter( $tournament_service );

        $received_args = null;
        $stub = static function ( $args ) use ( &$received_args ) {
            $received_args = $args;
            return 'modal-content';
        };
        add_shortcode( 'event-partner', $stub );

        $post = [
            'security'      => 'ok',
            'tournament_id' => 8,
            'eventId'       => 4,
            'season'        => '2024', // Format-valid but wrong season for 2026 tournament
        ];

        $response = $adapter->team_partner( $post );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertNotNull( $received_args );
        $this->assertSame( '', $received_args['season'] );
    }

    public function test_team_partner_preserves_matching_tournament_season(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $tournament = new Tournament();
        $tournament->set_season( '2026' );
        $tournament_service = $this->createStub( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )
            ->willReturn( $tournament );

        $adapter = $this->make_adapter( $tournament_service );

        $received_args = null;
        $stub = static function ( $args ) use ( &$received_args ) {
            $received_args = $args;
            return 'modal-content';
        };
        add_shortcode( 'event-partner', $stub );

        $post = [
            'security'      => 'ok',
            'tournament_id' => 8,
            'eventId'       => 4,
            'season'        => '2026',
        ];

        $response = $adapter->team_partner( $post );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertNotNull( $received_args );
        $this->assertSame( '2026', $received_args['season'] );
    }

    public function test_tournament_entry_request_success_with_camel_case_form_payload(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $tournament = $this->createStub( Tournament::class );

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->expects( $this->once() )
            ->method( 'get_tournament' )
            ->with( 8 )
            ->willReturn( $tournament );
        $tournament_service->expects( $this->once() )
            ->method( 'get_unavailable_entry_events' )
            ->with( $tournament, [ 42 ] )
            ->willReturn( [] );

        $entry_response = new Tournament_Entry_Response_DTO(
            200,
            'Entry successful',
            'success',
            '/tournament/8/',
            false
        );

        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->once() )
            ->method( 'request_tournament_entry' )
            ->with(
                $this->callback(
                    static function ( Tournament_Entry_Request_DTO $dto ): bool {
                        return 8 === $dto->tournament_id
                        && 3 === $dto->player_id
                        && 2 === $dto->club_id
                        && '2026' === $dto->season
                        && [ 42 ] === array_keys( $dto->entries );
                    }
                )
            )
            ->willReturn( $entry_response );

        $adapter = $this->make_adapter( $tournament_service );

        // Exact camelCase payload serialized from templates/entry/entry-tournament.php
        $post = [
            'racketmanager_nonce' => 'valid',
            'tournamentId'        => 8,
            'playerId'            => 3,
            'clubId'              => 2,
            'season'              => '2026',
            'event'               => [ 42 ],
            'eventFee'            => [ 42 => '10.00' ],
        ];

        $response = $adapter->tournament_entry_request( $post );
        $this->assertSame( 200, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertSame( 'Entry successful', $content[0] );
        $this->assertSame( 'success', $content[1] );
        $this->assertFalse( $content[2] );
        $this->assertSame( '/tournament/8/', $content[3] );
    }

    public function test_validate_partner_with_camel_case_tournament_id(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'racketmanager_nonce' => 'valid',
            'modal'               => 'partner-modal',
            'tournamentId'        => 8,
            'partnerId'           => 15,
            'partner'             => 'Jane Doe',
            'playerId'            => 3,
            'eventId'             => 4,
        ];
        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->once() )
            ->method( 'validate_tournament_partner' )
            ->with(
                $this->callback(
                    static function ( Tournament_Partner_Request_DTO $dto ): bool {
                        return 8 === $dto->tournament_id
                        && 3 === $dto->player_id
                        && 15 === $dto->partner_id
                        && 4 === $dto->event_id
                        && 'Jane Doe' === $dto->partner_name
                        && 'partner-modal' === $dto->modal;
                    }
                )
            )
            ->willReturn( true );
        $adapter = $this->make_adapter();

        $response = $adapter->validate_partner( $post );
        $data     = $response->get_content();
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'partner-modal', $data[0] );
        $this->assertSame( 15, $data[1] );
        $this->assertSame( 'Jane Doe', $data[2] );
        $this->assertSame( 4, $data[3] );
    }

    public function test_payment_create_with_camel_case_payload(): void {
        $post = [
            'invoiceId'    => 11,
            'tournamentId' => 8,
            'playerId'     => 3,
        ];
        $this->finance_service = $this->createMock( Finance_Service::class );
        $this->finance_service->expects( $this->once() )
            ->method( 'create_tournament_payment_request' )
            ->with( 8, 3, 11 )
            ->willReturn( 'pi_test_secret_camel' );
        $adapter = $this->make_adapter();

        $response = $adapter->tournament_payment_create( $post );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'pi_test_secret_camel', $response->get_content() );
    }

    public function test_confirm_withdrawal_with_camel_case_tournament_id(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'security'     => 'valid',
            'tournamentId' => 8,
            'playerId'     => 3,
        ];
        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->once() )
            ->method( 'confirm_tournament_withdrawal' )
            ->with( 8, 3 )
            ->willReturn( 1.0 );
        $adapter = $this->make_adapter();

        $response = $adapter->confirm_tournament_withdrawal( $post );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertStringContainsString( 'refund will be issued', $response->get_content() );
    }

    public function test_confirm_withdrawal_with_fractional_refund_returns_refund_message(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'security'     => 'valid',
            'tournamentId' => 8,
            'playerId'     => 3,
        ];
        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->once() )
            ->method( 'confirm_tournament_withdrawal' )
            ->with( 8, 3 )
            ->willReturn( -0.40 );
        $adapter = $this->make_adapter();

        $response = $adapter->confirm_tournament_withdrawal( $post );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertStringContainsString( 'refund will be issued', $response->get_content() );
    }

    public function test_confirm_withdrawal_with_zero_refund_returns_standard_message(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'security'     => 'valid',
            'tournamentId' => 8,
            'playerId'     => 3,
        ];
        $this->competition_entry_service = $this->createMock( Competition_Entry_Service::class );
        $this->competition_entry_service->expects( $this->once() )
            ->method( 'confirm_tournament_withdrawal' )
            ->with( 8, 3 )
            ->willReturn( 0.0 );
        $adapter = $this->make_adapter();

        $response = $adapter->confirm_tournament_withdrawal( $post );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'Tournament withdrawal successful', $response->get_content() );
        $this->assertStringNotContainsString( 'refund will be issued', $response->get_content() );
    }

    public function test_team_partner_with_camel_case_tournament_id_resolves_season(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $tournament = new Tournament();
        $tournament->set_season( '2026' );
        $tournament_service = $this->createStub( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )
            ->willReturn( $tournament );

        $adapter = $this->make_adapter( $tournament_service );

        $received_args = null;
        $stub = static function ( $args ) use ( &$received_args ) {
            $received_args = $args;
            return 'modal-content';
        };
        add_shortcode( 'event-partner', $stub );

        $post = [
            'security'     => 'ok',
            'tournamentId' => 8,
            'eventId'      => 4,
            'season'       => '2026',
        ];

        $response = $adapter->team_partner( $post );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertNotNull( $received_args );
        $this->assertSame( '8', $received_args['tournament_id'] );
        $this->assertSame( '2026', $received_args['season'] );
    }
}
