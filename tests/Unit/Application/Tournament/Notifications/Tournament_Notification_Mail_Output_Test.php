<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Tournament\Notifications;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Partner_Removed_Email_Handler;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Payment_Receipt_Email_Handler;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Pending_Entry_Email_Handler;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Unpaid_Entry_Email_Handler;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Infrastructure\Wordpress\Mail\Tournament_Notification_Mailer;

/**
 * Asserts exact mailer output for tournament notification handlers.
 */
final class Tournament_Notification_Mail_Output_Test extends TestCase {
    public function test_partner_removed_subject_and_secretary_headers(): void {
        $captured = $this->capture();
        $handler  = new Send_Tournament_Partner_Removed_Email_Handler(
            $this->tournament_repository( 'Summer Open' ),
            $this->player_repository(
                array(
                    20 => $this->player( 'Jane Partner', 'partner@example.com' ),
                    10 => $this->player( 'John Entrant', 'john@example.com' ),
                )
            ),
            $this->site_info(),
            $this->adapter( $captured )
        );

        $this->assertTrue( $handler->handle( $this->partner_removed_event() ) );
        $this->assertSame( 'Jane Partner <partner@example.com>', $captured['to'] );
        $this->assertSame( 'Test Site - Tournament Partner Update - Summer Open', $captured['subject'] );
        $this->assertSame( $this->secretary_headers(), $captured['headers'] );
        $this->assertSame( 'John Entrant', $captured['template_args']['player_name'] );
        $this->assertSame( 'Summer Open', $captured['template_args']['tournament_name'] );
    }

    public function test_partner_removed_uses_canonical_slug_and_fallback_labels(): void {
        $captured          = $this->capture();
        $tournament_repo   = $this->createStub( Tournament_Repository_Interface::class );
        $tournament_repo->method( 'find_by_id' )->willReturn( null );
        $player_repository = $this->createStub( Player_Repository_Interface::class );
        $player_repository->method( 'find_by_id' )->willReturnCallback(
            function ( int $id ) {
                return 20 === $id ? $this->player( 'Jane Partner', 'partner@example.com' ) : null;
            }
        );

        $handler = new Send_Tournament_Partner_Removed_Email_Handler(
            $tournament_repo,
            $player_repository,
            $this->site_info(),
            $this->adapter( $captured )
        );

        $this->assertTrue( $handler->handle( $this->partner_removed_event() ) );
        $this->assertSame( 'Test Site - Tournament Partner Update - Tournament', $captured['subject'] );
        $this->assertSame( 'A partner', $captured['template_args']['player_name'] );
        $this->assertSame( 'Tournament', $captured['template_args']['tournament_name'] );
        $this->assertSame( 'https://example.com/tournament/tournament/', $captured['template_args']['tournament_url'] );
        $this->assertSame( 'https://example.com/entry-form/tournament-tournament/', $captured['template_args']['action_url'] );
        $this->assertSame( $this->secretary_headers(), $captured['headers'] );
    }

    public function test_pending_entry_subject_without_partner(): void {
        $captured = $this->capture_pending( null );

        $this->assertSame( 'Test Site - Winter Tournament Entry Confirmation Pending', $captured['subject'] );
        $this->assertSame( $this->secretary_headers(), $captured['headers'] );
        $this->assertSame( 'John Doe <player@example.com>', $captured['to'] );
        $this->assertSame( '', $captured['template_args']['partner_name'] );
    }

    public function test_pending_entry_subject_with_partner(): void {
        $captured = $this->capture_pending( 'Alex Partner' );

        $this->assertSame( 'Test Site - Winter Tournament Partner Entry Confirmation', $captured['subject'] );
        $this->assertSame( $this->secretary_headers(), $captured['headers'] );
        $this->assertSame( 'Alex Partner', $captured['template_args']['partner_name'] );
    }

    public function test_unpaid_entry_subject_and_headers(): void {
        $captured          = $this->capture();
        $player_repository = $this->createStub( Player_Repository_Interface::class );
        $player_repository->method( 'find_by_id' )->willReturn( $this->player( 'John Doe', 'player@example.com' ) );

        $handler = new Send_Tournament_Unpaid_Entry_Email_Handler(
            $this->tournament_repository( 'Winter Tournament' ),
            $player_repository,
            $this->site_info(),
            $this->adapter( $captured )
        );

        $this->assertTrue( $handler->handle( 1, 10 ) );
        $this->assertSame( 'Test Site - Winter Tournament Payment Reminder', $captured['subject'] );
        $this->assertSame( $this->secretary_headers(), $captured['headers'] );
        $this->assertSame( 'John Doe <player@example.com>', $captured['to'] );
    }

    public function test_payment_receipt_subject_headers_and_treasurer_cc(): void {
        $captured = $this->capture();
        $gateway  = $this->createStub( Option_Gateway_Interface::class );
        $gateway->method( 'get_option' )->willReturn( array( 'billingEmail' => 'billing@example.com' ) );

        $player_repository = $this->createStub( Player_Repository_Interface::class );
        $player_repository->method( 'find_by_id' )->willReturn( $this->player( 'John Entrant', 'entrant@example.com' ) );

        $handler = new Send_Tournament_Payment_Receipt_Email_Handler(
            $this->createStub( Invoice_Repository_Interface::class ),
            $this->tournament_repository( 'Club Championships' ),
            $player_repository,
            $this->createStub( Charge_Repository_Interface::class ),
            $this->site_info(),
            $gateway,
            $this->adapter( $captured )
        );

        $this->assertTrue( $handler->handle( $this->player_invoice() ) );
        $this->assertSame( 'John Entrant <entrant@example.com>', $captured['to'] );
        $this->assertSame( 'Test Site - Payment Receipt - Club Championships', $captured['subject'] );
        $this->assertSame(
            array(
                'From: Tournament Secretary <secretary@example.com>',
                'Cc: Tournament Secretary <secretary@example.com>',
                'Cc: Treasurer <billing@example.com>',
            ),
            $captured['headers']
        );
        $this->assertSame( 'Club Championships', $captured['template_args']['tournament_name'] );
    }

    /**
     * @param string|null $partner_name Partner display name.
     *
     * @return array<string, mixed>
     */
    private function capture_pending( ?string $partner_name ): array {
        $captured          = $this->capture();
        $player_repository = $this->createStub( Player_Repository_Interface::class );
        $player_repository->method( 'find_by_id' )->willReturn( $this->player( 'John Doe', 'player@example.com' ) );

        $handler = new Send_Tournament_Pending_Entry_Email_Handler(
            $this->tournament_repository( 'Winter Tournament' ),
            $player_repository,
            $this->site_info(),
            $this->adapter( $captured )
        );

        $this->assertTrue( $handler->handle( 1, 10, $partner_name ) );

        return $captured;
    }

    /**
     * @return array<string, mixed>
     */
    private function capture(): array {
        return array(
            'to'            => null,
            'subject'       => null,
            'headers'       => array(),
            'template_args' => array(),
        );
    }

    /**
     * @param array<string, mixed> $captured Captured mailer arguments.
     */
    private function adapter( array &$captured ): Tournament_Notification_Mailer {
        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( $this->once() )
            ->method( 'send' )
            ->willReturnCallback(
                static function ( $to, $subject, $body, array $headers ) use ( &$captured ): bool {
                    $captured['to']      = $to;
                    $captured['subject'] = $subject;
                    $captured['headers'] = $headers;
                    return true;
                }
            );

        $renderer = $this->createMock( Template_Renderer_Interface::class );
        $renderer->expects( $this->once() )
            ->method( 'render' )
            ->willReturnCallback(
                static function ( string $template, array $args ) use ( &$captured ): string {
                    $captured['template_args'] = $args;
                    return 'body';
                }
            );

        return new Tournament_Notification_Mailer( $mailer, $renderer );
    }

    private function site_info(): Site_Info_Interface {
        $site_info = $this->createStub( Site_Info_Interface::class );
        $site_info->method( 'get_site_url' )->willReturn( 'https://example.com/' );
        $site_info->method( 'get_site_name' )->willReturn( 'Test Site' );
        $site_info->method( 'get_confirmation_email' )->willReturn( 'secretary@example.com' );
        $site_info->method( 'get_admin_email' )->willReturn( 'admin@example.com' );

        return $site_info;
    }

    private function tournament_repository( string $name ): Tournament_Repository_Interface {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( $name );
        $repository = $this->createStub( Tournament_Repository_Interface::class );
        $repository->method( 'find_by_id' )->willReturn( $tournament );

        return $repository;
    }

    /**
     * @param array<int, Player> $players Players keyed by id.
     */
    private function player_repository( array $players ): Player_Repository_Interface {
        $repository = $this->createStub( Player_Repository_Interface::class );
        $repository->method( 'find_by_id' )->willReturnCallback(
            static fn( int $id ) => $players[ $id ] ?? null
        );

        return $repository;
    }

    private function player( string $name, string $email ): Player {
        $player = $this->createStub( Player::class );
        $player->method( 'get_fullname' )->willReturn( $name );
        $player->method( 'get_email' )->willReturn( $email );

        return $player;
    }

    private function partner_removed_event(): Tournament_Partner_Removed_Event {
        return new Tournament_Partner_Removed_Event(
            tournament_id: 1,
            player_id: 10,
            partner_id: 20,
            event_names: array( "Men's Doubles" ),
            refund_amount: 15.0,
            remaining_events: array(),
            entry_id: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );
    }

    private function player_invoice(): Invoice {
        $charge  = (object) array(
            'competition_id' => 5,
            'competition'    => (object) array(
                'type' => 'tournament',
                'name' => 'Club Championships',
            ),
            'season'         => '2024',
        );
        $invoice = $this->createStub( Invoice::class );
        $invoice->method( 'get_id' )->willReturn( 101 );
        $invoice->method( 'get_invoice_number' )->willReturn( 2024001 );
        $invoice->method( 'get_billable_type' )->willReturn( 'player' );
        $invoice->method( 'get_billable_id' )->willReturn( 10 );
        $invoice->method( 'get_amount' )->willReturn( '30.00' );
        $invoice->method( 'get_charge' )->willReturn( $charge );
        $invoice->method( 'get_charge_id' )->willReturn( 5 );

        return $invoice;
    }

    /**
     * @return list<string>
     */
    private function secretary_headers(): array {
        return array(
            'From: Tournament Secretary <secretary@example.com>',
            'Cc: Tournament Secretary <secretary@example.com>',
        );
    }
}
