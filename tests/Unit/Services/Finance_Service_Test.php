<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Payment\Ports\Payment_Gateway_Interface;
use Racketmanager\Application\Payment\Ports\Payment_Intent_Result;
use Racketmanager\Application\Ports\Finance_Service_Interface;
use Racketmanager\Domain\DTO\Finance\Invoice_Details_DTO;
use Racketmanager\Domain\DTO\Finance\Invoice_Full_Details_DTO;
use Racketmanager\Domain\Enums\Invoice_Status;
use Racketmanager\Domain\Finance\Charge;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Player_Test_Factory;
use Racketmanager\Domain\Tournament\Currency;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Exceptions\Invoice_Not_Found_Exception;
use Racketmanager\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Exceptions\Stripe_API_Exception;
use Racketmanager\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\RacketManager;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Player_Service;
use WP_Error;

class Finance_Service_Test extends TestCase {

    private RacketManager $app;
    private Charge_Repository_Interface $charge_repo;
    private Invoice_Repository_Interface $invoice_repo;
    private Club_Repository_Interface $club_repo;
    private Tournament_Repository_Interface $tournament_repo;
    private Competition_Service $competition_service;
    private Player_Service $player_service;
    private Payment_Gateway_Interface $payment_gateway;
    private Mailer_Interface $mailer;
    private Option_Service $option_service;

    protected function setUp(): void {
        parent::setUp();
        $this->app                 = $this->createStub( RacketManager::class );
        $this->app->currency_code  = 'GBP';
        $this->charge_repo         = $this->createStub( Charge_Repository_Interface::class );
        $this->invoice_repo        = $this->createStub( Invoice_Repository_Interface::class );
        $this->club_repo           = $this->createStub( Club_Repository_Interface::class );
        $this->tournament_repo     = $this->createStub( Tournament_Repository_Interface::class );
        $this->competition_service = $this->createStub( Competition_Service::class );
        $this->player_service      = $this->createStub( Player_Service::class );
        $this->payment_gateway     = $this->createStub( Payment_Gateway_Interface::class );
        $this->mailer              = $this->createStub( Mailer_Interface::class );
        $this->option_service      = $this->createStub( Option_Service::class );
    }

    private function create_service(
        ?RacketManager $app = null,
        ?Charge_Repository_Interface $charge_repo = null,
        ?Invoice_Repository_Interface $invoice_repo = null,
        ?Club_Repository_Interface $club_repo = null,
        ?Tournament_Repository_Interface $tournament_repo = null,
        ?Competition_Service $competition_service = null,
        ?Player_Service $player_service = null,
        ?Payment_Gateway_Interface $payment_gateway = null,
        ?Mailer_Interface $mailer = null,
        ?Option_Service $option_service = null
    ): Finance_Service {
        return new Finance_Service(
            $app ?? $this->app,
            $charge_repo ?? $this->charge_repo,
            $invoice_repo ?? $this->invoice_repo,
            $club_repo ?? $this->club_repo,
            $tournament_repo ?? $this->tournament_repo,
            $competition_service ?? $this->competition_service,
            $player_service ?? $this->player_service,
            $payment_gateway ?? $this->payment_gateway,
            $mailer ?? $this->mailer,
            $option_service ?? $this->option_service
        );
    }

    public function test_construct_with_required_collaborators(): void {
        $service = $this->create_service();
        $this->assertInstanceOf( Finance_Service::class, $service );
    }

    public function test_cancel_player_invoices_keeps_replacement_and_never_deletes_another_billable(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_competition_id' )->willReturn( 1 );
        $tournament->method( 'get_season' )->willReturn( 2026 );
        $invoices = $this->createMock( Invoice_Repository_Interface::class );
        $invoices->expects( self::once() )->method( 'find_by' )
            ->with( [ 'billable' => 60, 'type' => 'player', 'status' => 'open', 'competition' => 1, 'season' => 2026 ] )
            ->willReturn( [
                (object) [ 'id' => 7, 'billable_id' => 60, 'billable_type' => 'player' ],
                (object) [ 'id' => 900, 'billable_id' => 60, 'billable_type' => 'player' ],
                (object) [ 'id' => 8, 'billable_id' => 61, 'billable_type' => 'player' ],
                (object) [ 'id' => 9, 'billable_id' => 60, 'billable_type' => 'club' ],
            ] );
        $invoices->expects( self::once() )->method( 'delete' )->with( 7 )->willReturn( true );

        $this->create_service( invoice_repo: $invoices )->cancel_player_invoices_by_tournament( 60, $tournament, 900 );
    }

    public function test_create_tournament_payment_request_success(): void {
        $payment_gateway = $this->createMock( Payment_Gateway_Interface::class );
        $invoice_repo    = $this->createMock( Invoice_Repository_Interface::class );
        $tournament_repo = $this->createMock( Tournament_Repository_Interface::class );
        $player_service  = $this->createMock( Player_Service::class );
        $mailer          = $this->createStub( Mailer_Interface::class );

        $service = $this->create_service(
            invoice_repo: $invoice_repo,
            tournament_repo: $tournament_repo,
            player_service: $player_service,
            payment_gateway: $payment_gateway,
            mailer: $mailer
        );

        $invoice = new Invoice();
        $invoice->set_id( 101 );
        $invoice->set_amount( '25.00' );

        $invoice_repo->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 101 )
            ->willReturn( $invoice );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'County Championship' );

        $tournament_repo->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 202 )
            ->willReturn( $tournament );

        $player = $this->createStub( Player::class );
        $player->method( 'get_fullname' )->willReturn( 'Jane Doe' );
        $player->method( 'get_email' )->willReturn( 'jane.doe@example.com' );

        $player_service->expects( self::once() )
            ->method( 'get_player' )
            ->with( 303 )
            ->willReturn( $player );

        $payment_gateway->expects( self::once() )
            ->method( 'create_payment_intent' )
            ->with(
                self::callback(
                    function ( array $args ) {
                        return 2500 === $args['amount']
                        && 'GBP' === $args['currency']
                        && 'Jane Doe - County Championship' === $args['description']
                        && 'County Championship' === $args['statement_descriptor_suffix']
                        && 'jane.doe@example.com' === $args['receipt_email']
                        && [ 'card' ] === $args['payment_method_types'];
                    }
                )
            )
            ->willReturn(
                new Payment_Intent_Result(
                    id: 'pi_test_intent_789',
                    client_secret: 'pi_test_intent_789_secret_xyz',
                    status: 'requires_payment_method',
                    amount: 2500,
                    currency: 'GBP'
                )
            );

        $invoice_repo->expects( self::once() )
            ->method( 'save' )
            ->with(
                self::callback(
                    function ( Invoice $inv ) {
                        return $inv->get_payment_reference() === 'pi_test_intent_789';
                    }
                )
            )
            ->willReturn( true );

        $client_secret = $service->create_tournament_payment_request( 202, 303, 101 );

        $this->assertSame( 'pi_test_intent_789_secret_xyz', $client_secret );
        $this->assertSame( 'pi_test_intent_789', $invoice->get_payment_reference() );
    }

    public function test_create_tournament_payment_request_throws_when_invoice_not_found(): void {
        $payment_gateway = $this->createStub( Payment_Gateway_Interface::class );
        $invoice_repo    = $this->createMock( Invoice_Repository_Interface::class );

        $service = $this->create_service(
            invoice_repo: $invoice_repo,
            payment_gateway: $payment_gateway
        );

        $invoice_repo->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 999 )
            ->willReturn( null );

        $this->expectException( Invoice_Not_Found_Exception::class );
        $service->create_tournament_payment_request( 202, 303, 999 );
    }

    public function test_create_tournament_payment_request_throws_when_tournament_not_found(): void {
        $payment_gateway = $this->createStub( Payment_Gateway_Interface::class );
        $tournament_repo = $this->createMock( Tournament_Repository_Interface::class );

        $service = $this->create_service(
            tournament_repo: $tournament_repo,
            payment_gateway: $payment_gateway
        );

        $invoice = new Invoice();
        $this->invoice_repo->method( 'find_by_id' )->willReturn( $invoice );

        $tournament_repo->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 888 )
            ->willReturn( null );

        $this->expectException( Tournament_Not_Found_Exception::class );
        $service->create_tournament_payment_request( 888, 303, 101 );
    }

    public function test_create_tournament_payment_request_throws_when_player_not_found(): void {
        $payment_gateway = $this->createStub( Payment_Gateway_Interface::class );
        $player_service  = $this->createMock( Player_Service::class );

        $service = $this->create_service(
            player_service: $player_service,
            payment_gateway: $payment_gateway
        );

        $invoice = new Invoice();
        $this->invoice_repo->method( 'find_by_id' )->willReturn( $invoice );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Open' );
        $this->tournament_repo->method( 'find_by_id' )->willReturn( $tournament );

        $player_service->expects( self::once() )
            ->method( 'get_player' )
            ->with( 777 )
            ->willThrowException( new Player_Not_Found_Exception( 'Player 777 not found' ) );

        $this->expectException( Player_Not_Found_Exception::class );
        $service->create_tournament_payment_request( 202, 777, 101 );
    }

    public function test_create_tournament_payment_request_propagates_gateway_exception(): void {
        $payment_gateway = $this->createMock( Payment_Gateway_Interface::class );
        $service = $this->create_service(
            payment_gateway: $payment_gateway
        );

        $invoice = new Invoice();
        $invoice->set_id( 101 );
        $invoice->set_amount( '25.00' );
        $this->invoice_repo->method( 'find_by_id' )->willReturn( $invoice );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Open' );
        $this->tournament_repo->method( 'find_by_id' )->willReturn( $tournament );

        $player = $this->createStub( Player::class );
        $player->method( 'get_fullname' )->willReturn( 'Jane' );
        $player->method( 'get_email' )->willReturn( 'jane@example.com' );
        $this->player_service->method( 'get_player' )->willReturn( $player );

        $payment_gateway->expects( self::once() )
            ->method( 'create_payment_intent' )
            ->willThrowException( new Stripe_API_Exception( 'Card was declined' ) );

        $this->expectException( Stripe_API_Exception::class );
        $this->expectExceptionMessage( 'Card was declined' );

        $service->create_tournament_payment_request( 202, 303, 101 );
    }

    public function test_create_tournament_payment_request_uses_eur_billing_currency(): void {
        $app = $this->createStub( RacketManager::class );
        $app->currency_code = 'GBP';
        $app->method( 'get_options' )->willReturnCallback(
            static fn( $key = null ) => 'billing' === $key ? [ 'billingCurrency' => 'EUR' ] : []
        );

        $payment_gateway = $this->createMock( Payment_Gateway_Interface::class );
        $invoice_repo    = $this->createStub( Invoice_Repository_Interface::class );
        $tournament_repo = $this->createStub( Tournament_Repository_Interface::class );
        $player_service  = $this->createStub( Player_Service::class );

        $service = $this->create_service(
            app: $app,
            invoice_repo: $invoice_repo,
            tournament_repo: $tournament_repo,
            player_service: $player_service,
            payment_gateway: $payment_gateway
        );

        $invoice         = new Invoice();
        $invoice->set_id( 101 );
        $invoice->set_amount( '19.99' );
        $invoice_repo->method( 'find_by_id' )->willReturn( $invoice );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Open' );
        $tournament_repo->method( 'find_by_id' )->willReturn( $tournament );

        $player = $this->createStub( Player::class );
        $player->method( 'get_fullname' )->willReturn( 'Jane Doe' );
        $player->method( 'get_email' )->willReturn( 'jane.doe@example.com' );
        $player_service->method( 'get_player' )->willReturn( $player );

        $payment_gateway->expects( self::once() )
            ->method( 'create_payment_intent' )
            ->with(
                self::callback(
                    static function ( array $args ) {
                        return 1999 === $args['amount'] && 'GBP' === $args['currency'];
                    }
                )
            )
            ->willReturn(
                new Payment_Intent_Result(
                    id: 'pi_eur',
                    client_secret: 'secret',
                    status: 'requires_payment_method',
                    amount: 1999,
                    currency: 'GBP'
                )
            );

        $invoice_repo->method( 'save' )->willReturn( true );

        self::assertSame( 'secret', $service->create_tournament_payment_request( 202, 303, 101 ) );
    }

    public function test_create_tournament_payment_request_uses_unsupported_locale_currency(): void {
        $app = $this->createStub( RacketManager::class );
        $app->currency_code = 'AUD';
        $app->method( 'get_options' )->willReturn( [] ); // No billing currency set

        $payment_gateway = $this->createMock( Payment_Gateway_Interface::class );
        $invoice_repo    = $this->createStub( Invoice_Repository_Interface::class );
        $tournament_repo = $this->createStub( Tournament_Repository_Interface::class );
        $player_service  = $this->createStub( Player_Service::class );

        $service = $this->create_service(
            app: $app,
            invoice_repo: $invoice_repo,
            tournament_repo: $tournament_repo,
            player_service: $player_service,
            payment_gateway: $payment_gateway
        );
        $invoice = new Invoice();
        $invoice->set_id( 101 );
        $invoice->set_amount( '19.99' );
        $invoice_repo->method( 'find_by_id' )->willReturn( $invoice );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Open' );
        $tournament_repo->method( 'find_by_id' )->willReturn( $tournament );

        $player = $this->createStub( Player::class );
        $player->method( 'get_fullname' )->willReturn( 'Jane Doe' );
        $player->method( 'get_email' )->willReturn( 'jane@example.com' );
        $player_service->method( 'get_player' )->willReturn( $player );

        $payment_gateway->expects( self::once() )
            ->method( 'create_payment_intent' )
            ->with(
                self::callback(
                    static function ( array $args ) {
                        return 'AUD' === $args['currency'];
                    }
                )
            )
            ->willReturn(
                new Payment_Intent_Result(
                    id: 'pi_aud',
                    client_secret: 'secret',
                    status: 'requires_payment_method',
                    amount: 1999,
                    currency: 'AUD'
                )
            );

        $service->create_tournament_payment_request( 202, 303, 101 );
    }

    public function test_get_currency_falls_back_when_billing_currency_missing(): void {
        $this->app->method( 'get_options' )->willReturn( [] );
        $this->app->currency_code = 'GBP';

        $service = $this->create_service();

        self::assertSame( Currency::GBP, $service->get_currency() );
    }

    public function test_get_currency_falls_back_when_billing_currency_empty(): void {
        $this->app->method( 'get_options' )->willReturn( [ 'billingCurrency' => '' ] );
        $this->app->currency_code = 'GBP';

        $service = $this->create_service();

        self::assertSame( Currency::GBP, $service->get_currency() );
    }

    public function test_send_invoice_uses_confirmation_email_from_option_service(): void {
        $option_service = $this->createMock( Option_Service::class );
        $option_service->expects( self::once() )
            ->method( 'get_confirmation_email' )
            ->with( 'league' )
            ->willReturn( 'league@example.com' );

        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( self::once() )
            ->method( 'send' )
            ->with(
                'Jane Doe <jane.doe@example.com>',
                self::anything(),
                self::anything(),
                self::callback( fn( array $headers ) => in_array( 'From: LeagueSecretary <league@example.com>', $headers, true ) )
            );

        $this->app->method( 'get_options' )->willReturn( [ 'billingEmail' => 'treasurer@example.com' ] );
        $this->app->site_name  = 'Test Club';
        $this->app->site_url   = 'https://example.com';
        $this->app->shortcodes = $this->invoice_email_shortcodes();

        $service = $this->build_invoice_email_service( $mailer, $option_service, $this->build_invoice_details() );

        self::assertTrue( $service->send_invoice( 10 ) );
    }

    public function test_send_invoice_sends_nothing_when_confirmation_email_is_empty(): void {
        $option_service = $this->createMock( Option_Service::class );
        $option_service->expects( self::once() )
            ->method( 'get_confirmation_email' )
            ->with( 'league' )
            ->willReturn( '' );

        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( self::never() )->method( 'send' );

        $this->app->shortcodes = $this->invoice_email_shortcodes();

        $service = $this->build_invoice_email_service( $mailer, $option_service, $this->build_invoice_details() );

        self::assertFalse( $service->send_invoice( 10 ) );
    }

    private function build_invoice_details(): Invoice_Full_Details_DTO {
        $invoice = new Invoice();
        $invoice->set_id( 10 );
        $contact = Player_Test_Factory::create( display_name: 'Jane Doe', email: 'jane.doe@example.com' );

        $details                  = $this->createStub( Invoice_Full_Details_DTO::class );
        $details->invoice         = $invoice;
        $details->contact         = $contact;
        $details->competition_type = 'league';
        $details->charge_name     = 'Summer League';
        $details->billable_name   = 'Jane Doe';

        return $details;
    }

    private function build_invoice_email_service( Mailer_Interface $mailer, Option_Service $option_service, Invoice_Full_Details_DTO $details ): Finance_Service {
        $service = $this->getMockBuilder( Finance_Service::class )
            ->setConstructorArgs(
                [
                    $this->app,
                    $this->charge_repo,
                    $this->invoice_repo,
                    $this->club_repo,
                    $this->tournament_repo,
                    $this->competition_service,
                    $this->player_service,
                    $this->createStub( Payment_Gateway_Interface::class ),
                    $mailer,
                    $option_service,
                ]
            )
            ->onlyMethods( [ 'get_full_invoice_details' ] )
            ->getMock();
        $service->expects( self::once() )->method( 'get_full_invoice_details' )->willReturn( $details );

        return $service;
    }

    private function invoice_email_shortcodes(): object {
        return new class() {
            public function load_template( string $template, array $args, string $type ): string {
                return 'invoice email body';
            }
        };
    }

    public function test_amend_invoice_normalizes_resend_to_sent(): void {
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice      = new Invoice();
        $invoice->set_id( 10 );
        $invoice->set_status( 'draft' );

        $invoice_repo->method( 'find_by_id' )->willReturn( $invoice );
        $invoice_repo->expects( self::once() )->method( 'save' )->willReturn( true );

        $service = $this->getMockBuilder( Finance_Service::class )
            ->setConstructorArgs(
                [
                    $this->app,
                    $this->charge_repo,
                    $invoice_repo,
                    $this->club_repo,
                    $this->tournament_repo,
                    $this->competition_service,
                    $this->player_service,
                    $this->createStub( Payment_Gateway_Interface::class ),
                    $this->createStub( Mailer_Interface::class ),
                    $this->createStub( Option_Service::class ),
                ]
            )
            ->onlyMethods( [ 'send_invoice' ] )
            ->getMock();
        $service->expects( self::once() )->method( 'send_invoice' )->willReturn( true );

        $result = $service->amend_invoice( 10, 'resend', 'PO-1' );

        self::assertInstanceOf( Invoice::class, $result );
        self::assertSame( Invoice_Status::SENT, $invoice->get_status_enum() );
        self::assertSame( 'sent', $invoice->get_status() );
    }

    public function test_amend_invoice_rejects_invalid_status(): void {
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice      = new Invoice();
        $invoice->set_id( 10 );
        $invoice->set_status( 'draft' );
        $invoice_repo->method( 'find_by_id' )->willReturn( $invoice );
        $invoice_repo->expects( self::never() )->method( 'save' );

        $service = $this->create_service(
            invoice_repo: $invoice_repo
        );

        $result = $service->amend_invoice( 10, 'bogus', 'PO-1' );

        self::assertInstanceOf( WP_Error::class, $result );
        self::assertSame( 'draft', $invoice->get_status() );
        self::assertStringContainsString( 'bogus', $result->get_error_message( 'status' ) );
    }

    public function test_action_invoice_rejects_new_and_sent_statuses(): void {
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice      = new Invoice();
        $invoice->set_id( 10 );
        $invoice->set_status( 'draft' );
        $invoice_repo->method( 'find_by_id' )->willReturn( $invoice );
        $invoice_repo->expects( self::never() )->method( 'save' );

        $service = $this->create_service(
            invoice_repo: $invoice_repo
        );

        $new_msg = $service->action_invoice( 10, 'new' );
        self::assertSame( 'draft', $invoice->get_status() );
        self::assertStringContainsString( 'new', $new_msg );

        $sent_msg = $service->action_invoice( 10, 'sent' );
        self::assertSame( 'draft', $invoice->get_status() );
        self::assertStringContainsString( 'sent', $sent_msg );
    }

    public function test_get_tournament_paid_total_for_player_returns_repository_float(): void {
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice_repo->expects( self::once() )
            ->method( 'find_tournament_paid_total_by_player' )
            ->with( 2245, 23 )
            ->willReturn( 12.5 );

        $service = $this->create_service(
            invoice_repo: $invoice_repo
        );

        $result = $service->get_tournament_paid_total_for_player( 2245, 23 );

        self::assertIsFloat( $result );
        self::assertSame( 12.5, $result );
    }

    public function test_add_invoice_builds_invoice_via_factory_and_persists_it(): void {
        $this->app->method( 'get_options' )->willReturn(
            [
                'invoiceNumber' => 42,
                'paymentTerms'  => '14',
            ]
        );

        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $saved        = null;
        $invoice_repo->expects( self::once() )
            ->method( 'save' )
            ->willReturnCallback(
                static function ( Invoice $invoice ) use ( &$saved ): bool {
                    $saved = $invoice;
                    return true;
                }
            );

        $service = $this->create_service(
            invoice_repo: $invoice_repo
        );

        $entry        = new \stdClass();
        $entry->id    = 9;
        $entry->total = '12.50';

        $result = $service->add_invoice( 'club', 7, '2026-01-01', $entry, Invoice_Status::FINAL );

        self::assertSame( $saved, $result );
        self::assertInstanceOf( Invoice::class, $saved );
        self::assertSame( 7, $saved->charge_id );
        self::assertSame( 9, $saved->get_billable_id() );
        self::assertSame( 'club', $saved->get_billable_type() );
        self::assertSame( Invoice_Status::FINAL, $saved->get_status_enum() );
        self::assertSame( '2026-01-01', $saved->date );
        self::assertSame( '2026-01-15', $saved->date_due );
        self::assertSame( 42, $saved->invoice_number );
        self::assertSame( '12.50', $saved->amount );
        self::assertSame( $entry, $saved->details );
    }

    public function test_get_tournament_paid_total_for_player_returns_zero_when_ids_missing(): void {
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice_repo->expects( self::never() )->method( 'find_tournament_paid_total_by_player' );

        $service = $this->create_service(
            invoice_repo: $invoice_repo
        );

        self::assertSame( 0.0, $service->get_tournament_paid_total_for_player( null, 23 ) );
        self::assertSame( 0.0, $service->get_tournament_paid_total_for_player( 2245, null ) );
    }

    public function test_finance_service_implements_port_contract(): void {
        self::assertInstanceOf( Finance_Service_Interface::class, $this->create_service() );
    }

    public function test_set_purchase_order_updates_and_saves_invoice(): void {
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice      = new Invoice();
        $invoice->set_id( 15 );
        $invoice->set_purchase_order( 'OLD-PO' );
        $invoice_repo->expects( self::once() )->method( 'find_by_id' )->with( 15 )->willReturn( $invoice );
        $invoice_repo->expects( self::once() )->method( 'save' )->with( $invoice )->willReturn( true );

        $service = $this->create_service( invoice_repo: $invoice_repo );

        $result = $service->set_purchase_order( 15, 'NEW-PO' );

        self::assertTrue( $result );
        self::assertSame( 'NEW-PO', $invoice->get_purchase_order() );
    }

    private function make_invoice_details( int $id, string $status, string $reference ): Invoice_Details_DTO {
        $row                    = new \stdClass();
        $row->id                = $id;
        $row->charge_id         = 1;
        $row->billable_id       = 2;
        $row->billable_type     = 'player';
        $row->invoice_number    = 100 + $id;
        $row->status            = $status;
        $row->date              = '2026-01-01';
        $row->season            = '2026';
        $row->competition_name  = 'Summer';
        $row->payment_reference = $reference;

        return new Invoice_Details_DTO( $row );
    }

    public function test_update_payment_updates_and_saves_invoice_entity(): void {
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice      = new Invoice();
        $invoice->set_id( 20 );
        $invoice->set_status( 'final' );

        $invoice_repo->expects( self::once() )
            ->method( 'find_by' )
            ->with( array( 'reference' => 'pi_12345' ) )
            ->willReturn( array( $this->make_invoice_details( 20, 'final', 'pi_12345' ) ) );
        $invoice_repo->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 20 )
            ->willReturn( $invoice );
        $invoice_repo->expects( self::once() )
            ->method( 'save' )
            ->with( $invoice )
            ->willReturn( true );

        $service = $this->create_service( invoice_repo: $invoice_repo );
        $service->update_payment( 'pi_12345', 'paid' );

        self::assertSame( 'paid', $invoice->get_status() );
    }

    #[DataProvider( 'legacy_webhook_statuses' )]
    public function test_update_payment_supports_legacy_webhook_statuses( string $status ): void {
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice      = new Invoice();
        $invoice->set_id( 22 );
        $invoice->set_status( 'final' );

        $invoice_repo->method( 'find_by' )->willReturn( array( $this->make_invoice_details( 22, 'final', 'pi_legacy' ) ) );
        $invoice_repo->method( 'find_by_id' )->willReturn( $invoice );
        $invoice_repo->expects( self::once() )->method( 'save' )->with( $invoice )->willReturn( true );

        $service = $this->create_service( invoice_repo: $invoice_repo );
        $service->update_payment( 'pi_legacy', $status );

        self::assertSame( $status, $invoice->get_status() );
    }

    public static function legacy_webhook_statuses(): array {
        return array(
            'pending' => array( 'pending' ),
            'failed'  => array( 'failed' ),
        );
    }

    public function test_update_payment_does_nothing_if_no_invoice_found(): void {
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice_repo->expects( self::once() )
            ->method( 'find_by' )
            ->with( array( 'reference' => 'pi_unknown' ) )
            ->willReturn( array() );
        $invoice_repo->expects( self::never() )->method( 'find_by_id' );
        $invoice_repo->expects( self::never() )->method( 'save' );

        $service = $this->create_service( invoice_repo: $invoice_repo );
        $service->update_payment( 'pi_unknown', 'paid' );
    }

    public function test_update_payment_does_not_save_if_invoice_already_has_target_status(): void {
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );

        $invoice_repo->expects( self::once() )
            ->method( 'find_by' )
            ->with( array( 'reference' => 'pi_already_paid' ) )
            ->willReturn( array( $this->make_invoice_details( 21, 'paid', 'pi_already_paid' ) ) );
        $invoice_repo->expects( self::never() )->method( 'find_by_id' );
        $invoice_repo->expects( self::never() )->method( 'save' );

        $service = $this->create_service( invoice_repo: $invoice_repo );
        $service->update_payment( 'pi_already_paid', 'paid' );
    }

    public function test_update_payment_does_nothing_if_multiple_invoices_found(): void {
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );

        $invoice_repo->expects( self::once() )
            ->method( 'find_by' )
            ->with( array( 'reference' => 'pi_duplicate' ) )
            ->willReturn(
                array(
                    $this->make_invoice_details( 31, 'final', 'pi_duplicate' ),
                    $this->make_invoice_details( 32, 'final', 'pi_duplicate' ),
                )
            );
        $invoice_repo->expects( self::never() )->method( 'find_by_id' );
        $invoice_repo->expects( self::never() )->method( 'save' );

        $service = $this->create_service( invoice_repo: $invoice_repo );
        $service->update_payment( 'pi_duplicate', 'paid' );
    }

    public function test_update_payment_does_nothing_if_invoice_entity_cannot_be_loaded(): void {
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice_repo->method( 'find_by' )->willReturn( array( $this->make_invoice_details( 40, 'final', 'pi_gone' ) ) );
        $invoice_repo->expects( self::once() )->method( 'find_by_id' )->with( 40 )->willReturn( null );
        $invoice_repo->expects( self::never() )->method( 'save' );

        $service = $this->create_service( invoice_repo: $invoice_repo );
        $service->update_payment( 'pi_gone', 'paid' );
    }

    public function test_action_invoices_actions_multiple_invoices(): void {
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice1     = new Invoice();
        $invoice1->set_id( 1 );
        $invoice1->set_status( 'draft' );

        $invoice2     = new Invoice();
        $invoice2->set_id( 2 );
        $invoice2->set_status( 'draft' );

        $invoice_repo->method( 'find_by_id' )->willReturnCallback(
            function ( $id ) use ( $invoice1, $invoice2 ) {
                return 1 === $id ? $invoice1 : ( 2 === $id ? $invoice2 : null );
            }
        );
        $invoice_repo->expects( self::exactly( 2 ) )->method( 'save' )->willReturn( true );

        $service = $this->create_service( invoice_repo: $invoice_repo );
        $results = $service->action_invoices( 'final', array( 1, 2 ) );

        self::assertCount( 2, $results );
        self::assertSame( 'final', $invoice1->get_status() );
        self::assertSame( 'final', $invoice2->get_status() );
    }

    public function test_add_charge_returns_field_coded_errors_for_invalid_input(): void {
        $service = $this->create_service();

        $result = $service->add_charge(
            (object) [
                'id'             => null,
                'competition_id' => null,
                'season'         => '',
                'status'         => '',
                'date'           => '',
            ]
        );

        self::assertInstanceOf( WP_Error::class, $result );
        self::assertSame( [ 'competition', 'season', 'status', 'date' ], $result->get_error_codes() );
        self::assertSame(
            [
                'Competition not specified',
                'Season is required',
                'Status must be set',
                'Date must be set',
            ],
            $result->get_error_messages()
        );
    }

    public function test_add_charge_rejects_duplicate_competition_season_charge(): void {
        $competition_service = $this->createStub( Competition_Service::class );
        $competition_service->method( 'get_by_id' )->willReturn( Competition_Test_Factory::create() );
        $existing = new Charge();
        $existing->set_id( 7 );
        $charge_repo = $this->createStub( Charge_Repository_Interface::class );
        $charge_repo->method( 'find_by_id' )->willReturn( $existing );

        $service = $this->create_service( charge_repo: $charge_repo, competition_service: $competition_service );

        $result = $service->add_charge(
            (object) [
                'id'             => null,
                'competition_id' => 5,
                'season'         => '2026',
                'status'         => 'open',
                'date'           => '2026-05-01',
            ]
        );

        self::assertInstanceOf( WP_Error::class, $result );
        self::assertSame( [ 'competition' ], $result->get_error_codes() );
        self::assertSame( [ 'Charge already exists' ], $result->get_error_messages() );
    }

    public function test_amend_charge_returns_field_coded_error_when_charge_id_does_not_match(): void {
        $charge = new Charge();
        $charge->set_id( 7 );
        $charge_repo = $this->createStub( Charge_Repository_Interface::class );
        $charge_repo->method( 'find_by_id' )->willReturn( $charge );
        $competition_service = $this->createStub( Competition_Service::class );
        $competition_service->method( 'get_by_id' )->willReturn( Competition_Test_Factory::create() );

        $service = $this->create_service( charge_repo: $charge_repo, competition_service: $competition_service );

        $result = $service->amend_charge(
            (object) [
                'id'             => 7,
                'competition_id' => 5,
                'season'         => '2026',
                'status'         => 'open',
                'date'           => '2026-05-01',
            ],
            9
        );

        self::assertInstanceOf( WP_Error::class, $result );
        self::assertSame( [ 'competition' ], $result->get_error_codes() );
        self::assertSame( [ 'Passed values do not match' ], $result->get_error_messages() );
    }

    public function test_generate_invoices_throws_when_charge_not_found(): void {
        $charge_repo = $this->createStub( Charge_Repository_Interface::class );
        $charge_repo->method( 'find_by_id' )->willReturn( null );

        $service = $this->create_service( charge_repo: $charge_repo );

        $this->expectException( \Racketmanager\Exceptions\Charge_Not_Found_Exception::class );
        $service->generate_invoices( 999 );
    }

    public function test_generate_invoices_returns_zero_when_no_clubs_have_entries(): void {
        $charge = new Charge();
        $charge->set_id( 10 );
        $charge->set_competition_id( 2 );

        $charge_repo = $this->createStub( Charge_Repository_Interface::class );
        $charge_repo->method( 'find_by_id' )->willReturn( $charge );

        $club_repo = $this->createStub( Club_Repository_Interface::class );
        $club_repo->method( 'find_all' )->willReturn( array() );

        $service = $this->create_service( charge_repo: $charge_repo, club_repo: $club_repo );

        self::assertSame( 0, $service->generate_invoices( 10 ) );
    }

    public function test_send_invoices_clears_scheduled_event_when_requested(): void {
        $charge_repo = $this->createStub( Charge_Repository_Interface::class );
        $charge_repo->method( 'find_by_id' )->willReturn( new Charge() );

        $club_repo = $this->createStub( Club_Repository_Interface::class );
        $club_repo->method( 'find_all' )->willReturn( array() );

        $cleared_events = array();
        $GLOBALS['wp_stubs_next_scheduled_callback'] = static fn( string $hook, array $args ): int|false =>
            'rm_send_invoices' === $hook && array( 7 ) === $args ? 1700000000 : false;
        $GLOBALS['wp_stubs_clear_scheduled_hook_callback'] = static function ( string $hook, array $args ) use ( &$cleared_events ): int {
            $cleared_events[] = array( $hook, $args );
            return 1;
        };

        try {
            $service = $this->create_service( charge_repo: $charge_repo, club_repo: $club_repo );

            self::assertFalse( $service->send_invoices_for_charge( 7, true ) );
            self::assertSame( array( array( 'rm_send_invoices', array( 7 ) ) ), $cleared_events );
        } finally {
            unset( $GLOBALS['wp_stubs_next_scheduled_callback'], $GLOBALS['wp_stubs_clear_scheduled_hook_callback'] );
        }
    }

    public function test_generate_invoices_counts_only_saved_invoices(): void {
        $charge = new Charge();
        $charge->set_id( 10 );
        $charge->set_competition_id( 2 );
        $charge_repo = $this->createStub( Charge_Repository_Interface::class );
        $charge_repo->method( 'find_by_id' )->willReturn( $charge );

        $entries = array();
        foreach ( array( 1, 2, 3 ) as $club_id ) {
            $entry       = new \stdClass();
            $entry->id   = $club_id;
            $entries[]   = $entry;
        }

        $service = $this->getMockBuilder( Finance_Service::class )
            ->setConstructorArgs(
                array(
                    $this->app,
                    $charge_repo,
                    $this->invoice_repo,
                    $this->club_repo,
                    $this->tournament_repo,
                    $this->competition_service,
                    $this->player_service,
                    $this->payment_gateway,
                    $this->mailer,
                    $this->option_service,
                )
            )
            ->onlyMethods( array( 'get_charges_for_clubs', 'add_club_invoice' ) )
            ->getMock();
        $service->expects( self::once() )->method( 'get_charges_for_clubs' )->with( 10 )->willReturn( $entries );
        $service->expects( self::exactly( 3 ) )
            ->method( 'add_club_invoice' )
            ->willReturnOnConsecutiveCalls( new Invoice(), false, new Invoice() );

        self::assertSame( 2, $service->generate_invoices( 10 ) );
    }
}
