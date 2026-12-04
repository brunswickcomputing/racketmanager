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
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Public\Shortcodes;
use Racketmanager\RacketManager;

final class Send_Tournament_Partner_Removed_Email_Handler_Test extends TestCase {
    private Tournament_Repository_Interface $tournament_repository;
    private Player_Repository_Interface $player_repository;
    private Mailer_Interface $mailer;
    private Option_Service $option_service;
    private RacketManager $app;
    private Shortcodes $shortcodes;

    protected function setUp(): void {
        parent::setUp();
        $this->tournament_repository = $this->createStub( Tournament_Repository_Interface::class );
        $this->player_repository     = $this->createMock( Player_Repository_Interface::class );
        $this->mailer                = $this->createStub( Mailer_Interface::class );
        $this->option_service        = $this->createStub( Option_Service::class );
        $this->app                   = $this->createStub( RacketManager::class );
        $this->shortcodes            = $this->createStub( Shortcodes::class );
        $this->app->shortcodes       = $this->shortcodes;
    }

    public function test_handle_returns_false_if_partner_not_found(): void {
        $handler = new Send_Tournament_Partner_Removed_Email_Handler(
            $this->tournament_repository,
            $this->player_repository,
            $this->mailer,
            $this->option_service,
            $this->app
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
            refund_amount: 15.0
        );

        $result = $handler->handle( $event );
        $this->assertFalse( $result );
    }

    public function test_handle_returns_false_if_partner_has_no_email(): void {
        $handler = new Send_Tournament_Partner_Removed_Email_Handler(
            $this->tournament_repository,
            $this->player_repository,
            $this->mailer,
            $this->option_service,
            $this->app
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
            refund_amount: 15.0
        );

        $result = $handler->handle( $event );
        $this->assertFalse( $result );
    }

    public function test_handle_renders_template_and_sends_email_successfully(): void {
        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $mailer                = $this->createMock( Mailer_Interface::class );
        $option_service        = $this->createMock( Option_Service::class );
        $shortcodes            = $this->createMock( Shortcodes::class );
        $this->app->shortcodes = $shortcodes;

        $handler = new Send_Tournament_Partner_Removed_Email_Handler(
            $tournament_repository,
            $this->player_repository,
            $mailer,
            $option_service,
            $this->app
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

        $option_service->expects( $this->once() )
            ->method( 'get_confirmation_email' )
            ->with( 'tournament' )
            ->willReturn( 'secretary@example.com' );

        $shortcodes->expects( $this->once() )
            ->method( 'load_template' )
            ->with(
                'tournament-partner-removed',
                $this->callback(
                    function ( array $args ) {
                        return 'Jane Partner' === $args['partner_name']
                        && 'John Player' === $args['player_name']
                        && 'Summer Open' === $args['tournament_name']
                        && 15.0 === $args['refund_amount']
                        && array( 'Men\'s Doubles' ) === $args['event_names'];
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
            remaining_events: array()
        );

        $result = $handler->handle( $event );
        $this->assertTrue( $result );
    }
}
