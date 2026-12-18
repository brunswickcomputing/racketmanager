<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use DateTimeImmutable;
use Error;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Scheduled_Event;

/**
 * Unit tests for Fixture_Scheduled_Event.
 */
final class Fixture_Scheduled_Event_Test extends TestCase {

    public function test_fixture_scheduled_event_implements_interface(): void {
        $event = new Fixture_Scheduled_Event(
            fixture_id: 101,
            league_id: 5,
            home_team_id: 10,
            away_team_id: 20,
            match_date: '2026-06-15',
            match_time: '19:30',
            location: 'Court 1',
            match_day: 3,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $this->assertInstanceOf( Domain_Event_Interface::class, $event );
        $this->assertSame( Fixture_Scheduled_Event::class, $event->get_event_name() );
        $this->assertInstanceOf( DateTimeImmutable::class, $event->get_occurred_on() );
        $this->assertSame( 101, $event->fixture_id );
        $this->assertSame( 5, $event->league_id );
        $this->assertSame( 10, $event->home_team_id );
        $this->assertSame( 20, $event->away_team_id );
        $this->assertSame( '2026-06-15', $event->match_date );
        $this->assertSame( '19:30', $event->match_time );
        $this->assertSame( 'Court 1', $event->location );
        $this->assertSame( 3, $event->match_day );
    }

    public function test_fixture_scheduled_event_with_nullable_fields_and_custom_timestamp(): void {
        $occurred = new DateTimeImmutable( '2026-06-01 10:00:00' );
        $event    = new Fixture_Scheduled_Event(
            fixture_id: 202,
            league_id: null,
            home_team_id: null,
            away_team_id: null,
            match_date: '2026-07-20',
            match_time: null,
            location: null,
            match_day: null,
            occurred_on: $occurred,
        );

        $this->assertSame( 202, $event->fixture_id );
        $this->assertNull( $event->league_id );
        $this->assertNull( $event->home_team_id );
        $this->assertNull( $event->away_team_id );
        $this->assertSame( '2026-07-20', $event->match_date );
        $this->assertNull( $event->match_time );
        $this->assertNull( $event->location );
        $this->assertNull( $event->match_day );
        $this->assertSame( $occurred, $event->get_occurred_on() );
    }

    public function test_fixture_scheduled_event_is_immutable(): void {
        $event = new Fixture_Scheduled_Event(
            fixture_id: 101,
            league_id: 5,
            home_team_id: 10,
            away_team_id: 20,
            match_date: '2026-06-15',
            match_time: null,
            location: null,
            match_day: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $this->expectException( Error::class );
        $this->expectExceptionMessageMatches( '/Cannot modify readonly property/' );

        // @phpstan-ignore-next-line
        $event->fixture_id = 999;
    }
}
