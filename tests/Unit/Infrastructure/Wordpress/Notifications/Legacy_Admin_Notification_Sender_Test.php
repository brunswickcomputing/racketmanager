<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Notifications;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Infrastructure\Wordpress\Notifications\Legacy_Admin_Notification_Sender;
use Racketmanager\Services\Competition\Competition_Notification_Service;
use Racketmanager\Services\Notification\Notification_Service;

final class Legacy_Admin_Notification_Sender_Test extends TestCase {

    /**
     * @return array<string, array{bool}>
     */
    public static function bool_provider(): array {
        return array(
            'sent'     => array( true ),
            'not sent' => array( false ),
        );
    }

    public function test_send_constitution_delegates(): void {
        $event   = $this->createStub( Event::class );
        $season  = array( 'name' => '2026' );
        $legacy  = $this->createMock( Competition_Notification_Service::class );
        $legacy->expects( $this->once() )->method( 'send_constitution' )->with( $event, $season );
        ( new Legacy_Admin_Notification_Sender( $this->createStub( Notification_Service::class ), $legacy ) )->send_constitution( $event, $season );
    }

    #[DataProvider( 'bool_provider' )]
    public function test_send_event_fixtures_delegates( bool $result ): void {
        $event  = $this->createStub( Event::class );
        $legacy = $this->createMock( Notification_Service::class );
        $legacy->expects( $this->once() )->method( 'send_event_fixtures' )->with( $event )->willReturn( $result );
        $sender = new Legacy_Admin_Notification_Sender( $legacy, $this->createStub( Competition_Notification_Service::class ) );
        $this->assertSame( $result, $sender->send_event_fixtures( $event ) );
    }

    #[DataProvider( 'bool_provider' )]
    public function test_send_next_fixture_delegates( bool $result ): void {
        $fixture = $this->createStub( Fixture::class );
        $legacy  = $this->createMock( Notification_Service::class );
        $legacy->expects( $this->once() )->method( 'send_next_fixture_notification' )->with( $fixture )->willReturn( $result );
        $sender = new Legacy_Admin_Notification_Sender( $legacy, $this->createStub( Competition_Notification_Service::class ) );
        $this->assertSame( $result, $sender->send_next_fixture( $fixture ) );
    }

    #[DataProvider( 'bool_provider' )]
    public function test_contact_teams_delegates( bool $result ): void {
        $competition = $this->createStub( Competition::class );
        $legacy      = $this->createMock( Competition_Notification_Service::class );
        $legacy->expects( $this->once() )->method( 'contact_teams' )->with( $competition, '2026', 'Hello' )->willReturn( $result );
        $sender = new Legacy_Admin_Notification_Sender( $this->createStub( Notification_Service::class ), $legacy );
        $this->assertSame( $result, $sender->contact_teams( $competition, '2026', 'Hello' ) );
    }

    #[DataProvider( 'bool_provider' )]
    public function test_contact_league_teams_delegates( bool $result ): void {
        $league = $this->createStub( League::class );
        $legacy = $this->createMock( Competition_Notification_Service::class );
        $legacy->expects( $this->once() )->method( 'contact_league_teams' )->with( $league, '2026', 'Hi' )->willReturn( $result );
        $sender = new Legacy_Admin_Notification_Sender( $this->createStub( Notification_Service::class ), $legacy );
        $this->assertSame( $result, $sender->contact_league_teams( $league, '2026', 'Hi' ) );
    }
}
