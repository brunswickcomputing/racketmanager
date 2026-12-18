<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Tournament;

use DateTimeImmutable;
use Error;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Accepted_Event;

/**
 * Unit tests for Tournament_Entry_Accepted_Event.
 */
final class Tournament_Entry_Accepted_Event_Test extends TestCase {

    public function test_tournament_entry_accepted_event_implements_interface(): void {
        $event = new Tournament_Entry_Accepted_Event(
            entry_id: 15,
            tournament_id: 100,
            player_id: 42,
            club_id: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $this->assertInstanceOf( Domain_Event_Interface::class, $event );
        $this->assertSame( Tournament_Entry_Accepted_Event::class, $event->get_event_name() );
        $this->assertInstanceOf( DateTimeImmutable::class, $event->get_occurred_on() );
        $this->assertSame( 15, $event->entry_id );
        $this->assertSame( 100, $event->tournament_id );
        $this->assertSame( 42, $event->player_id );
        $this->assertNull( $event->club_id );
    }

    public function test_tournament_entry_accepted_event_with_club_and_custom_timestamp(): void {
        $occurred = new DateTimeImmutable( '2026-11-26 16:45:00' );
        $event    = new Tournament_Entry_Accepted_Event(
            entry_id: 16,
            tournament_id: 101,
            player_id: 43,
            club_id: 7,
            occurred_on: $occurred,
        );

        $this->assertSame( 16, $event->entry_id );
        $this->assertSame( 101, $event->tournament_id );
        $this->assertSame( 43, $event->player_id );
        $this->assertSame( 7, $event->club_id );
        $this->assertSame( $occurred, $event->get_occurred_on() );
    }

    public function test_tournament_entry_accepted_event_is_immutable(): void {
        $event = new Tournament_Entry_Accepted_Event(
            entry_id: 15,
            tournament_id: 100,
            player_id: 42,
            club_id: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $this->expectException( Error::class );
        $this->expectExceptionMessageMatches( '/Cannot modify readonly property/' );

        // @phpstan-ignore-next-line
        $event->entry_id = 999;
    }
}
