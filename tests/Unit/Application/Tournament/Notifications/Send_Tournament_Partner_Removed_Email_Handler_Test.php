<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Tournament\Notifications;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Partner_Removed_Email_Handler;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Infrastructure\Wordpress\Mail\Tournament_Notification_Mailer;

final class Send_Tournament_Partner_Removed_Email_Handler_Test extends TestCase {
    private Tournament_Repository_Interface $tournament_repository;
    private Player_Repository_Interface $player_repository;
    private Mailer_Interface $mailer;
    private Site_Info_Interface $site_info;
    private Template_Renderer_Interface $template_renderer;

    protected function setUp(): void {
        parent::setUp();
        $this->tournament_repository = $this->createStub( Tournament_Repository_Interface::class );
        $this->player_repository     = $this->createMock( Player_Repository_Interface::class );
        $this->mailer                = $this->createStub( Mailer_Interface::class );
        $this->site_info = $this->createStub( Site_Info_Interface::class );
        $this->template_renderer = $this->createStub( Template_Renderer_Interface::class );
    }

    public function test_handle_returns_false_if_partner_not_found(): void {
        $handler = new Send_Tournament_Partner_Removed_Email_Handler(
            $this->tournament_repository,
            $this->player_repository,
            $this->site_info,
            new Tournament_Notification_Mailer( $this->mailer, $this->template_renderer )
        );

        $this->player_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 20 )
            ->willReturn( null );

        $event = new Tournament_Partner_Removed_Event(
            tournament_id: 1,
            player_id: 10,
            partner_id: 20,
            event_names: array( 'Men\'s Doubles' ),
            refund_amount: 15.0,
            remaining_events: array(),
            entry_id: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $result = $handler->handle( $event );
        $this->assertFalse( $result );
    }

    public function test_handle_returns_false_if_partner_has_no_email(): void {
        $handler = new Send_Tournament_Partner_Removed_Email_Handler(
            $this->tournament_repository,
            $this->player_repository,
            $this->site_info,
            new Tournament_Notification_Mailer( $this->mailer, $this->template_renderer )
        );

        $partner = $this->createStub( Player::class );
        $partner->method( 'get_email' )->willReturn( '' );

        $this->player_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 20 )
            ->willReturn( $partner );

        $event = new Tournament_Partner_Removed_Event(
            tournament_id: 1,
            player_id: 10,
            partner_id: 20,
            event_names: array( 'Men\'s Doubles' ),
            refund_amount: 15.0,
            remaining_events: array(),
            entry_id: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $result = $handler->handle( $event );
        $this->assertFalse( $result );
    }

    public function test_handle_renders_template_and_sends_email_successfully(): void {
        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $mailer                = $this->createMock( Mailer_Interface::class );
        $site_info = $this->createMock( Site_Info_Interface::class );
        $template_renderer = $this->createMock( Template_Renderer_Interface::class );

        $handler = new Send_Tournament_Partner_Removed_Email_Handler(
            $tournament_repository,
            $this->player_repository,
            $site_info,
            new Tournament_Notification_Mailer( $mailer, $template_renderer )
        );

        $partner = $this->createStub( Player::class );
        $partner->method( 'get_email' )->willReturn( 'partner@example.com' );
        $partner->method( 'get_fullname' )->willReturn( 'Jane Partner' );

        $player = $this->createStub( Player::class );
        $player->method( 'get_fullname' )->willReturn( 'John Player' );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Summer Open' );
        $tournament->method( 'is_open' )->willReturn( true );

        $this->player_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_by_id' )
            ->willReturnCallback(
                fn( int $id ) => match ( $id ) {
                20 => $partner,
                10 => $player,
                default => null,
                }
            );

        $tournament_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 1 )
            ->willReturn( $tournament );

        $site_info->expects( $this->once() )
            ->method( 'get_confirmation_email' )
            ->with( 'tournament' )
            ->willReturn( 'secretary@example.com' );

        $site_info->method( 'get_site_url' )->willReturn( 'https://example.com/' );
        $template_renderer->expects( $this->once() )
            ->method( 'render' )
            ->with(
                'tournament-partner-removed',
                $this->callback(
                    function ( array $args ) {
                        return 'Jane Partner' === $args['partner_name']
                        && 'John Player' === $args['player_name']
                        && 'Summer Open' === $args['tournament_name']
                        && 15.0 === $args['refund_amount']
                        && array( 'Men\'s Doubles' ) === $args['event_names']
                        && 'https://example.com/tournament/summer-open/' === $args['tournament_url']
                        && ! array_key_exists( 'tournament_link', $args );
                    }
                ),
                'email'
            )
            ->willReturn( '<html lang="en-gb">Partner Removed Email Body</html>' );

        $mailer->expects( $this->once() )
            ->method( 'send' )
            ->with(
                'Jane Partner <partner@example.com>',
                $this->stringContains( 'Summer Open' ),
                '<html lang="en-gb">Partner Removed Email Body</html>',
                $this->callback(
                    function ( array $headers ) {
                        return count( array_filter( $headers, fn( $h ) => str_contains( $h, 'secretary@example.com' ) ) ) > 0;
                    }
                )
            )
            ->willReturn( true );

        $event = new Tournament_Partner_Removed_Event(
            tournament_id: 1,
            player_id: 10,
            partner_id: 20,
            event_names: array( 'Men\'s Doubles' ),
            refund_amount: 15.0,
            remaining_events: array(),
            entry_id: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $result = $handler->handle( $event );
        $this->assertTrue( $result );
    }

    public function test_handle_renders_template_and_sends_email_successfully_falls_back_to_admin_email(): void {
        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $mailer                = $this->createMock( Mailer_Interface::class );
        $site_info = $this->createMock( Site_Info_Interface::class );
        $template_renderer = $this->createMock( Template_Renderer_Interface::class );

        $handler = new Send_Tournament_Partner_Removed_Email_Handler(
            $tournament_repository,
            $this->player_repository,
            $site_info,
            new Tournament_Notification_Mailer( $mailer, $template_renderer )
        );

        $partner = $this->createStub( Player::class );
        $partner->method( 'get_email' )->willReturn( 'partner@example.com' );
        $partner->method( 'get_fullname' )->willReturn( 'Jane Partner' );

        $player = $this->createStub( Player::class );
        $player->method( 'get_fullname' )->willReturn( 'John Player' );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Summer Open' );
        $tournament->method( 'is_open' )->willReturn( true );

        $this->player_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_by_id' )
            ->willReturnCallback(
                fn( int $id ) => match ( $id ) {
                20 => $partner,
                10 => $player,
                default => null,
                }
            );

        $tournament_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 1 )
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
                'tournament-partner-removed',
                $this->callback(
                    function ( array $args ) {
                        return 'Jane Partner' === $args['partner_name']
                        && 'John Player' === $args['player_name']
                        && 'Summer Open' === $args['tournament_name']
                        && 15.0 === $args['refund_amount']
                        && array( 'Men\'s Doubles' ) === $args['event_names']
                        && 'https://example.com/tournament/summer-open/' === $args['tournament_url']
                        && ! array_key_exists( 'tournament_link', $args );
                    }
                ),
                'email'
            )
            ->willReturn( '<html lang="en-gb">Partner Removed Email Body</html>' );

        $mailer->expects( $this->once() )
            ->method( 'send' )
            ->with(
                'Jane Partner <partner@example.com>',
                $this->stringContains( 'Summer Open' ),
                '<html lang="en-gb">Partner Removed Email Body</html>',
                $this->callback(
                    function ( array $headers ) {
                        return count( array_filter( $headers, fn( $h ) => str_contains( $h, 'admin@example.com' ) ) ) > 0;
                    }
                )
            )
            ->willReturn( true );

        $event = new Tournament_Partner_Removed_Event(
            tournament_id: 1,
            player_id: 10,
            partner_id: 20,
            event_names: array( 'Men\'s Doubles' ),
            refund_amount: 15.0,
            remaining_events: array(),
            entry_id: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $result = $handler->handle( $event );
        $this->assertTrue( $result );
    }
}
