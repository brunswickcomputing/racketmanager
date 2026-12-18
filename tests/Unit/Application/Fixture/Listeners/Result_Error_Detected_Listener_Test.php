<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Fixture\Listeners;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\Listeners\Result_Error_Detected_Listener;
use Racketmanager\Application\Fixture\Ports\Fixture_Notifier_Interface;
use Racketmanager\Domain\Fixture\Events\Result_Error_Detected_Event;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
use Racketmanager\Domain\Result\Results_Checker;

final class Result_Error_Detected_Listener_Test extends TestCase {

    public function test_sends_error_notification_with_penalty(): void {
        $checker  = $this->createStub( Results_Checker::class );
        $fixture  = $this->createStub( Fixture::class );
        $checkers = $this->createStub( Results_Checker_Repository_Interface::class );
        $checkers->method( 'find_by_id' )->willReturn( $checker );
        $fixtures = $this->createStub( Fixture_Repository_Interface::class );
        $fixtures->method( 'find_by_id' )->willReturn( $fixture );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->once() )->method( 'send_result_error' )->with( $checker, $fixture, 0.5 );

        ( new Result_Error_Detected_Listener( $notifier, $fixtures, $checkers ) )( new Result_Error_Detected_Event( 1, 2, 0.5, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_sends_nothing_when_fixture_missing(): void {
        $checkers = $this->createStub( Results_Checker_Repository_Interface::class );
        $checkers->method( 'find_by_id' )->willReturn( $this->createStub( Results_Checker::class ) );
        $fixtures = $this->createStub( Fixture_Repository_Interface::class );
        $fixtures->method( 'find_by_id' )->willReturn( null );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->never() )->method( 'send_result_error' );

        ( new Result_Error_Detected_Listener( $notifier, $fixtures, $checkers ) )( new Result_Error_Detected_Event( 1, 2, 1.0, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_sends_nothing_when_checker_missing(): void {
        $checkers = $this->createStub( Results_Checker_Repository_Interface::class );
        $checkers->method( 'find_by_id' )->willReturn( null );
        $fixtures = $this->createStub( Fixture_Repository_Interface::class );
        $fixtures->method( 'find_by_id' )->willReturn( $this->createStub( Fixture::class ) );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->never() )->method( 'send_result_error' );

        ( new Result_Error_Detected_Listener( $notifier, $fixtures, $checkers ) )( new Result_Error_Detected_Event( 1, 2, 1.0, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }
}
