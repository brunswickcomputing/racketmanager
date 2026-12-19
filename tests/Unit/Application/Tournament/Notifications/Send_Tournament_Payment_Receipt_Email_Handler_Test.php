<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Tournament\Notifications;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Payment_Receipt_Email_Handler;
use Racketmanager\Domain\Finance\Charge;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Infrastructure\Wordpress\Mail\Tournament_Notification_Mailer;

final class Send_Tournament_Payment_Receipt_Email_Handler_Test extends TestCase {
    private Invoice_Repository_Interface $invoice_repository;
    private Tournament_Repository_Interface $tournament_repository;
    private Player_Repository_Interface $player_repository;
    private Charge_Repository_Interface $charge_repository;
    private Mailer_Interface $mailer;
    private Site_Info_Interface $site_info;
    private Template_Renderer_Interface $template_renderer;
    private Option_Gateway_Interface $option_gateway;

    protected function setUp(): void {
        parent::setUp();
        $this->invoice_repository    = $this->createStub( Invoice_Repository_Interface::class );
        $this->tournament_repository = $this->createStub( Tournament_Repository_Interface::class );
        $this->player_repository     = $this->createStub( Player_Repository_Interface::class );
        $this->charge_repository     = $this->createStub( Charge_Repository_Interface::class );
        $this->mailer                = $this->createStub( Mailer_Interface::class );
        $this->site_info = $this->createStub( Site_Info_Interface::class );
        $this->template_renderer = $this->createStub( Template_Renderer_Interface::class );
        $this->option_gateway    = $this->createStub( Option_Gateway_Interface::class );
    }

    public function test_handle_returns_false_if_invoice_not_found(): void {
        $invoice_repository = $this->createMock( Invoice_Repository_Interface::class );

        $handler = new Send_Tournament_Payment_Receipt_Email_Handler(
            $invoice_repository,
            $this->tournament_repository,
            $this->player_repository,
            $this->charge_repository,
            $this->site_info,
            $this->option_gateway,
            new Tournament_Notification_Mailer( $this->mailer, $this->template_renderer )
        );

        $invoice_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 99 )
            ->willReturn( null );

        $this->assertFalse( $handler->handle( 99 ) );
    }

    public function test_handle_returns_false_if_billable_not_player_or_amount_not_positive(): void {
        $invoice_repository = $this->createMock( Invoice_Repository_Interface::class );

        $handler = new Send_Tournament_Payment_Receipt_Email_Handler(
            $invoice_repository,
            $this->tournament_repository,
            $this->player_repository,
            $this->charge_repository,
            $this->site_info,
            $this->option_gateway,
            new Tournament_Notification_Mailer( $this->mailer, $this->template_renderer )
        );

        $invoice = $this->createStub( Invoice::class );
        $invoice->method( 'get_billable_type' )->willReturn( 'club' );
        $invoice->method( 'get_amount' )->willReturn( '50.00' );

        $invoice_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 100 )
            ->willReturn( $invoice );

        $this->assertFalse( $handler->handle( 100 ) );
    }

    public function test_handle_renders_receipt_and_sends_email(): void {
        $player_repository     = $this->createMock( Player_Repository_Interface::class );
        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $site_info = $this->createMock( Site_Info_Interface::class );
        $template_renderer = $this->createMock( Template_Renderer_Interface::class );
        $mailer                = $this->createMock( Mailer_Interface::class );

        $handler = new Send_Tournament_Payment_Receipt_Email_Handler(
            $this->invoice_repository,
            $tournament_repository,
            $player_repository,
            $this->charge_repository,
            $site_info,
            $this->option_gateway,
            new Tournament_Notification_Mailer( $mailer, $template_renderer )
        );

        $charge = (object) array(
            'competition_id' => 5,
            'competition'    => (object) array( 'type' => 'tournament', 'name' => 'Club Championships' ),
            'season'         => '2024',
        );

        $invoice = $this->createStub( Invoice::class );
        $invoice->method( 'get_id' )->willReturn( 101 );
        $invoice->method( 'get_invoice_number' )->willReturn( 2024001 );
        $invoice->method( 'get_billable_type' )->willReturn( 'player' );
        $invoice->method( 'get_billable_id' )->willReturn( 10 );
        $invoice->method( 'get_amount' )->willReturn( '30.00' );
        $invoice->method( 'get_date' )->willReturn( '2024-05-01' );
        $invoice->method( 'get_payment_reference' )->willReturn( 'pi_123456789' );
        $invoice->method( 'get_charge' )->willReturn( $charge );
        $invoice->method( 'get_charge_id' )->willReturn( 5 );

        $player = $this->createStub( Player::class );
        $player->method( 'get_fullname' )->willReturn( 'John Entrant' );
        $player->method( 'get_email' )->willReturn( 'entrant@example.com' );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Club Championships' );

        $player_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( $player );

        $tournament_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 5 )
            ->willReturn( $tournament );

        $site_info->expects( $this->once() )
            ->method( 'get_confirmation_email' )
            ->with( 'tournament' )
            ->willReturn( 'secretary@example.com' );
        $site_info->method( 'get_site_url' )->willReturn( 'https://example.com/' );

        $template_renderer->expects( $this->once() )
            ->method( 'render' )
            ->with(
                'tournament-payment-receipt',
                $this->callback(
                    function ( array $args ) {
                        return 'Club Championships' === $args['tournament_name']
                        && $args['invoice'] instanceof Invoice
                        && 'https://example.com/tournament/Club%20Championships/' === $args['tournament_url']
                        && ! array_key_exists( 'tournament_link', $args );
                    }
                ),
                'email'
            )
            ->willReturn( '<html lang="en-gb">Receipt HTML</html>' );

        $mailer->expects( $this->once() )
            ->method( 'send' )
            ->with(
                $this->stringContains( 'entrant@example.com' ),
                $this->stringContains( 'Payment Receipt - Club Championships' ),
                '<html lang="en-gb">Receipt HTML</html>',
                $this->callback(
                    function ( array $headers ) {
                        return in_array( 'From: secretary@example.com', $headers, true )
                        || count( array_filter( $headers, fn( $h ) => str_contains( $h, 'secretary@example.com' ) ) ) > 0;
                    }
                )
            )
            ->willReturn( true );

        $this->assertTrue( $handler->handle( $invoice ) );
    }

    public function test_handle_renders_receipt_and_sends_email_falls_back_to_admin_email(): void {
        $player_repository     = $this->createMock( Player_Repository_Interface::class );
        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $site_info = $this->createMock( Site_Info_Interface::class );
        $template_renderer = $this->createMock( Template_Renderer_Interface::class );
        $mailer                = $this->createMock( Mailer_Interface::class );

        $handler = new Send_Tournament_Payment_Receipt_Email_Handler(
            $this->invoice_repository,
            $tournament_repository,
            $player_repository,
            $this->charge_repository,
            $site_info,
            $this->option_gateway,
            new Tournament_Notification_Mailer( $mailer, $template_renderer )
        );

        $charge = (object) array(
            'competition_id' => 5,
            'competition'    => (object) array( 'type' => 'tournament', 'name' => 'Club Championships' ),
            'season'         => '2024',
        );

        $invoice = $this->createStub( Invoice::class );
        $invoice->method( 'get_id' )->willReturn( 101 );
        $invoice->method( 'get_invoice_number' )->willReturn( 2024001 );
        $invoice->method( 'get_billable_type' )->willReturn( 'player' );
        $invoice->method( 'get_billable_id' )->willReturn( 10 );
        $invoice->method( 'get_amount' )->willReturn( '30.00' );
        $invoice->method( 'get_date' )->willReturn( '2024-05-01' );
        $invoice->method( 'get_payment_reference' )->willReturn( 'pi_123456789' );
        $invoice->method( 'get_charge' )->willReturn( $charge );
        $invoice->method( 'get_charge_id' )->willReturn( 5 );

        $player = $this->createStub( Player::class );
        $player->method( 'get_fullname' )->willReturn( 'John Entrant' );
        $player->method( 'get_email' )->willReturn( 'entrant@example.com' );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Club Championships' );

        $player_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( $player );

        $tournament_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 5 )
            ->willReturn( $tournament );

        $site_info->method( 'get_admin_email' )->willReturn( 'admin@example.com' );
        $site_info->expects( $this->once() )
            ->method( 'get_confirmation_email' )
            ->with( 'tournament' )
            ->willReturn( '' );

        $site_info->method( 'get_site_url' )->willReturn( 'https://example.com/' );
        $template_renderer->expects( $this->once() )
            ->method( 'render' )
            ->with(
                'tournament-payment-receipt',
                $this->callback(
                    function ( array $args ) {
                        return 'Club Championships' === $args['tournament_name']
                        && $args['invoice'] instanceof Invoice
                        && 'https://example.com/tournament/Club%20Championships/' === $args['tournament_url']
                        && ! array_key_exists( 'tournament_link', $args );
                    }
                ),
                'email'
            )
            ->willReturn( '<html lang="en-gb">Receipt HTML</html>' );

        $mailer->expects( $this->once() )
            ->method( 'send' )
            ->with(
                $this->stringContains( 'entrant@example.com' ),
                $this->stringContains( 'Payment Receipt - Club Championships' ),
                '<html lang="en-gb">Receipt HTML</html>',
                $this->callback(
                    function ( array $headers ) {
                        return in_array( 'From: admin@example.com', $headers, true )
                        || count( array_filter( $headers, fn( $h ) => str_contains( $h, 'admin@example.com' ) ) ) > 0;
                    }
                )
            )
            ->willReturn( true );

        $this->assertTrue( $handler->handle( $invoice ) );
    }

    public function test_handle_resolves_charge_from_repository_when_not_on_invoice(): void {
        $player_repository     = $this->createMock( Player_Repository_Interface::class );
        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $charge_repository     = $this->createMock( Charge_Repository_Interface::class );
        $site_info = $this->createStub( Site_Info_Interface::class );
        $template_renderer = $this->createStub( Template_Renderer_Interface::class );
        $mailer                = $this->createMock( Mailer_Interface::class );

        $handler = new Send_Tournament_Payment_Receipt_Email_Handler(
            $this->invoice_repository,
            $tournament_repository,
            $player_repository,
            $charge_repository,
            $site_info,
            $this->option_gateway,
            new Tournament_Notification_Mailer( $mailer, $template_renderer )
        );

        $charge = new Charge();
        $charge->set_competition_id( 7 );
        $charge->set_season( '2025' );
        $charge->set_competition( (object) array( 'type' => 'tournament', 'name' => 'Spring Open' ) );

        $invoice = $this->createStub( Invoice::class );
        $invoice->method( 'get_id' )->willReturn( 102 );
        $invoice->method( 'get_invoice_number' )->willReturn( 2025002 );
        $invoice->method( 'get_billable_type' )->willReturn( 'player' );
        $invoice->method( 'get_billable_id' )->willReturn( 20 );
        $invoice->method( 'get_amount' )->willReturn( '25.00' );
        $invoice->method( 'get_charge' )->willReturn( null );
        $invoice->method( 'get_charge_id' )->willReturn( 42 );

        $player = $this->createStub( Player::class );
        $player->method( 'get_fullname' )->willReturn( 'Jane Entrant' );
        $player->method( 'get_email' )->willReturn( 'jane@example.com' );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Spring Open' );

        $player_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 20 )
            ->willReturn( $player );

        $charge_repository->expects( $this->atLeastOnce() )
            ->method( 'find_by_id' )
            ->with( 42 )
            ->willReturn( $charge );

        $tournament_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 7 )
            ->willReturn( $tournament );

        $site_info->method( 'get_confirmation_email' )
            ->willReturn( 'secretary@example.com' );

        $template_renderer->method( 'render' )
            ->willReturn( '<html>Receipt</html>' );

        $mailer->expects( $this->once() )
            ->method( 'send' )
            ->willReturn( true );

        $this->assertTrue( $handler->handle( $invoice ) );
    }

    public function test_handle_resolves_tournament_by_shortcode_when_id_lookup_fails(): void {
        $player_repository     = $this->createMock( Player_Repository_Interface::class );
        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $charge_repository     = $this->createStub( Charge_Repository_Interface::class );
        $site_info = $this->createStub( Site_Info_Interface::class );
        $template_renderer = $this->createStub( Template_Renderer_Interface::class );
        $mailer                = $this->createMock( Mailer_Interface::class );

        $handler = new Send_Tournament_Payment_Receipt_Email_Handler(
            $this->invoice_repository,
            $tournament_repository,
            $player_repository,
            $charge_repository,
            $site_info,
            $this->option_gateway,
            new Tournament_Notification_Mailer( $mailer, $template_renderer )
        );

        $charge = (object) array(
            'competition_id' => 12,
            'competition'    => (object) array( 'type' => 'tournament', 'name' => 'Autumn Cup' ),
            'season'         => '2025-2026',
        );

        $invoice = $this->createStub( Invoice::class );
        $invoice->method( 'get_id' )->willReturn( 103 );
        $invoice->method( 'get_billable_type' )->willReturn( 'player' );
        $invoice->method( 'get_billable_id' )->willReturn( 30 );
        $invoice->method( 'get_amount' )->willReturn( '15.00' );
        $invoice->method( 'get_charge' )->willReturn( $charge );

        $player = $this->createStub( Player::class );
        $player->method( 'get_fullname' )->willReturn( 'Sam Player' );
        $player->method( 'get_email' )->willReturn( 'sam@example.com' );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Autumn Cup' );

        $player_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 30 )
            ->willReturn( $player );

        $tournament_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_by_id' )
            ->willReturnCallback(
                function ( int|string|null $id, string $search_term = 'id' ) use ( $tournament ) {
                    if ( 12 === $id && 'id' === $search_term ) {
                        return null;
                    }
                    if ( '12,2025-2026' === $id && 'shortcode' === $search_term ) {
                        return $tournament;
                    }
                    return null;
                }
            );

        $site_info->method( 'get_confirmation_email' )
            ->willReturn( 'secretary@example.com' );

        $template_renderer->method( 'render' )
            ->willReturn( '<html>Receipt</html>' );

        $mailer->expects( $this->once() )
            ->method( 'send' )
            ->willReturn( true );

        $this->assertTrue( $handler->handle( $invoice ) );
    }

    /** @return array<int, string> */
    private function headers_for_billing( string $billing_email ): array {
        $gateway = $this->createMock( Option_Gateway_Interface::class );
        $gateway->expects( $this->once() )
            ->method( 'get_option' )
            ->with( 'racketmanager_billing', array() )
            ->willReturn( array( 'billingEmail' => $billing_email ) );
        $player_repository = $this->createStub( Player_Repository_Interface::class );
        $tournament_repository = $this->createStub( Tournament_Repository_Interface::class );
        $site_info = $this->createStub( Site_Info_Interface::class );
        $site_info->method( 'get_confirmation_email' )->willReturn( 'secretary@example.com' );
        $template_renderer = $this->createStub( Template_Renderer_Interface::class );
        $template_renderer->method( 'render' )->willReturn( '<p>x</p>' );
        $captured = array();
        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( $this->once() )
            ->method( 'send' )
            ->willReturnCallback(
                function ( $to, $subject, $body, array $headers ) use ( &$captured ) {
                    $captured = $headers;
                    return true;
                }
            );
        $player = $this->createStub( Player::class );
        $player->method( 'get_fullname' )->willReturn( 'John' );
        $player->method( 'get_email' )->willReturn( 'entrant@example.com' );
        $player_repository->method( 'find_by_id' )->willReturn( $player );
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Club Championships' );
        $tournament_repository->method( 'find_by_id' )->willReturn( $tournament );
        $handler = new Send_Tournament_Payment_Receipt_Email_Handler(
            $this->invoice_repository,
            $tournament_repository,
            $player_repository,
            $this->charge_repository,
            $site_info,
            $gateway,
            new Tournament_Notification_Mailer( $mailer, $template_renderer )
        );
        $charge  = (object) array(
            'competition_id' => 5,
            'competition'    => (object) array( 'type' => 'tournament', 'name' => 'Club Championships' ),
            'season'         => '2024',
        );
        $invoice = $this->createStub( Invoice::class );
        $invoice->method( 'get_id' )->willReturn( 101 );
        $invoice->method( 'get_invoice_number' )->willReturn( 2024001 );
        $invoice->method( 'get_billable_type' )->willReturn( 'player' );
        $invoice->method( 'get_billable_id' )->willReturn( 10 );
        $invoice->method( 'get_amount' )->willReturn( '30.00' );
        $invoice->method( 'get_date' )->willReturn( '2024-05-01' );
        $invoice->method( 'get_payment_reference' )->willReturn( 'pi' );
        $invoice->method( 'get_charge' )->willReturn( $charge );
        $invoice->method( 'get_charge_id' )->willReturn( 5 );
        $this->assertTrue( $handler->handle( $invoice ) );
        return $captured;
    }

    public function test_billing_email_is_copied_to_treasurer(): void {
        $headers = $this->headers_for_billing( 'billing@x.com' );
        $this->assertNotEmpty( array_filter( $headers, fn( $h ) => str_contains( $h, 'Treasurer <billing@x.com>' ) ) );
    }

    public function test_billing_email_same_as_sender_is_not_copied(): void {
        $headers = $this->headers_for_billing( 'Secretary@Example.com' );
        $this->assertEmpty( array_filter( $headers, fn( $h ) => str_contains( $h, 'Treasurer' ) ) );
    }
}
