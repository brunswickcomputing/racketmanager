<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Tournament\Notifications;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Unpaid_Entry_Email_Handler;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Infrastructure\Wordpress\Mail\Tournament_Notification_Mailer;

final class Send_Tournament_Unpaid_Entry_Email_Handler_Test extends TestCase {
    private Tournament_Repository_Interface $tournament_repository;
    private Mailer_Interface $mailer;
    private Site_Info_Interface $site_info;
    private Template_Renderer_Interface $template_renderer;

    protected function setUp(): void {
        parent::setUp();
        $this->tournament_repository = $this->createStub( Tournament_Repository_Interface::class );
        $this->mailer                = $this->createStub( Mailer_Interface::class );
        $this->site_info = $this->createStub( Site_Info_Interface::class );
        $this->template_renderer = $this->createStub( Template_Renderer_Interface::class );
    }

    public function test_handle_returns_false_if_player_not_found(): void {
        $player_repository = $this->createMock( Player_Repository_Interface::class );

        $handler = new Send_Tournament_Unpaid_Entry_Email_Handler(
            $this->tournament_repository,
            $player_repository,
            $this->site_info,
            new Tournament_Notification_Mailer( $this->mailer, $this->template_renderer )
        );

        $player_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( null );

        $this->assertFalse( $handler->handle( 1, 10 ) );
    }

    public function test_handle_returns_false_if_player_has_no_email(): void {
        $player_repository = $this->createMock( Player_Repository_Interface::class );

        $handler = new Send_Tournament_Unpaid_Entry_Email_Handler(
            $this->tournament_repository,
            $player_repository,
            $this->site_info,
            new Tournament_Notification_Mailer( $this->mailer, $this->template_renderer )
        );

        $player = $this->createStub( Player::class );
        $player->method( 'get_email' )->willReturn( '' );

        $player_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( $player );

        $this->assertFalse( $handler->handle( 1, 10 ) );
    }

    public function test_handle_renders_template_and_sends_email(): void {
        $player_repository     = $this->createMock( Player_Repository_Interface::class );
        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $site_info = $this->createMock( Site_Info_Interface::class );
        $template_renderer = $this->createMock( Template_Renderer_Interface::class );
        $mailer                = $this->createMock( Mailer_Interface::class );

        $handler = new Send_Tournament_Unpaid_Entry_Email_Handler(
            $tournament_repository,
            $player_repository,
            $site_info,
            new Tournament_Notification_Mailer( $mailer, $template_renderer )
        );

        $player = $this->createStub( Player::class );
        $player->method( 'get_email' )->willReturn( 'player@example.com' );
        $player->method( 'get_fullname' )->willReturn( 'John Doe' );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Winter Tournament' );

        $player_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( $player );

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
                'tournament-entry-unpaid',
                $this->callback(
                    function ( array $args ) {
                        return $args['player'] instanceof Player
                        && 'Winter Tournament' === $args['tournament_name']
                        && str_contains( $args['action_url'], '/payment/' )
                        && 'https://example.com/tournament/winter-tournament/' === $args['tournament_url']
                        && ! array_key_exists( 'tournament_link', $args );
                    }
                ),
                'email'
            )
            ->willReturn( '<html lang="en-gb">Unpaid Entry Body</html>' );

        $mailer->expects( $this->once() )
            ->method( 'send' )
            ->with(
                'John Doe <player@example.com>',
                $this->stringContains( 'Winter Tournament' ),
                '<html lang="en-gb">Unpaid Entry Body</html>',
                $this->callback(
                    function ( array $headers ) {
                        return count( array_filter( $headers, fn( $h ) => str_contains( $h, 'secretary@example.com' ) ) ) > 0;
                    }
                )
            )
            ->willReturn( true );

        $this->assertTrue( $handler->handle( 1, 10 ) );
    }

    public function test_handle_renders_template_and_sends_email_falls_back_to_admin_email(): void {
        $player_repository     = $this->createMock( Player_Repository_Interface::class );
        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $site_info = $this->createMock( Site_Info_Interface::class );
        $template_renderer = $this->createMock( Template_Renderer_Interface::class );
        $mailer                = $this->createMock( Mailer_Interface::class );

        $handler = new Send_Tournament_Unpaid_Entry_Email_Handler(
            $tournament_repository,
            $player_repository,
            $site_info,
            new Tournament_Notification_Mailer( $mailer, $template_renderer )
        );

        $player = $this->createStub( Player::class );
        $player->method( 'get_email' )->willReturn( 'player@example.com' );
        $player->method( 'get_fullname' )->willReturn( 'John Doe' );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Winter Tournament' );

        $player_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( $player );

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
                'tournament-entry-unpaid',
                $this->callback(
                    function ( array $args ) {
                        return $args['player'] instanceof Player
                        && 'Winter Tournament' === $args['tournament_name']
                        && str_contains( $args['action_url'], '/payment/' )
                        && 'https://example.com/tournament/winter-tournament/' === $args['tournament_url']
                        && ! array_key_exists( 'tournament_link', $args );
                    }
                ),
                'email'
            )
            ->willReturn( '<html lang="en-gb">Unpaid Entry Body</html>' );

        $mailer->expects( $this->once() )
            ->method( 'send' )
            ->with(
                'John Doe <player@example.com>',
                $this->stringContains( 'Winter Tournament' ),
                '<html lang="en-gb">Unpaid Entry Body</html>',
                $this->callback(
                    function ( array $headers ) {
                        return count( array_filter( $headers, fn( $h ) => str_contains( $h, 'admin@example.com' ) ) ) > 0;
                    }
                )
            )
            ->willReturn( true );

        $this->assertTrue( $handler->handle( 1, 10 ) );
    }
}
