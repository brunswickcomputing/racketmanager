<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use DateTimeImmutable;
use Error;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Recorded_Event;

/**
 * Unit tests for Fixture_Result_Recorded_Event.
 */
final class Fixture_Result_Recorded_Event_Test extends TestCase {

    public function test_fixture_result_recorded_event_implements_interface(): void {
        $sets  = array(
            array(
                'p1' => 6,
                'p2' => 4,
            ),
            array(
                'p1' => 3,
                'p2' => 6,
            ),
            array(
                'p1' => 10,
                'p2' => 8,
            ),
        );
        $event = new Fixture_Result_Recorded_Event(
            fixture_id: 101,
            league_id: 5,
            season: '2026',
            home_points: 4.5,
            away_points: 2.5,
            winner_id: 10,
            loser_id: 20,
            is_walkover: false,
            sets: $sets,
            home_team_id: null,
            away_team_id: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $this->assertInstanceOf( Domain_Event_Interface::class, $event );
        $this->assertSame( Fixture_Result_Recorded_Event::class, $event->get_event_name() );
        $this->assertInstanceOf( DateTimeImmutable::class, $event->get_occurred_on() );
        $this->assertSame( 101, $event->fixture_id );
        $this->assertSame( 5, $event->league_id );
        $this->assertSame( '2026', $event->season );
        $this->assertSame( 4.5, $event->home_points );
        $this->assertSame( 2.5, $event->away_points );
        $this->assertSame( 10, $event->winner_id );
        $this->assertSame( 20, $event->loser_id );
        $this->assertFalse( $event->is_walkover );
        $this->assertSame( $sets, $event->sets );
    }

    public function test_fixture_result_recorded_event_with_walkover_and_custom_timestamp(): void {
        $occurred = new DateTimeImmutable( '2026-06-15 15:30:00' );
        $event    = new Fixture_Result_Recorded_Event(
            fixture_id: 202,
            league_id: null,
            season: null,
            home_points: 4.0,
            away_points: 0.0,
            winner_id: 11,
            loser_id: 22,
            is_walkover: true,
            sets: array(),
            home_team_id: null,
            away_team_id: null,
            occurred_on: $occurred,
        );

        $this->assertSame( 202, $event->fixture_id );
        $this->assertNull( $event->league_id );
        $this->assertNull( $event->season );
        $this->assertSame( 4.0, $event->home_points );
        $this->assertSame( 0.0, $event->away_points );
        $this->assertSame( 11, $event->winner_id );
        $this->assertSame( 22, $event->loser_id );
        $this->assertTrue( $event->is_walkover );
        $this->assertSame( array(), $event->sets );
        $this->assertSame( $occurred, $event->get_occurred_on() );
    }

    public function test_fixture_result_recorded_event_is_immutable(): void {
        $event = new Fixture_Result_Recorded_Event(
            fixture_id: 101,
            league_id: 5,
            season: '2026',
            home_points: 4.0,
            away_points: 2.0,
            winner_id: null,
            loser_id: null,
            is_walkover: false,
            sets: array(),
            home_team_id: null,
            away_team_id: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $this->expectException( Error::class );
        $this->expectExceptionMessageMatches( '/Cannot modify readonly property/' );

        // @phpstan-ignore-next-line
        $event->fixture_id = 999;
    }
}
