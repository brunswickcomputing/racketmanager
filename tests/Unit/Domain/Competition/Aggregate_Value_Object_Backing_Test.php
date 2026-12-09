<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Competition;

use Error;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Season_Collection;
use Racketmanager\Domain\DTO\Competition\League_Hydration_DTO;
use Racketmanager\Domain\Value_Objects\Match_Start_Time;

final class Aggregate_Value_Object_Backing_Test extends TestCase {

    public static function season_formats(): array {
        $seasons = array( '2026' => array( 'name' => '2026', 'rounds' => array( 1 ) ) );
        return array(
            'array'      => array( $seasons, $seasons ),
            'JSON'       => array( json_encode( $seasons ), $seasons ),
            'empty JSON' => array( '[]', array() ),
            'empty'      => array( array(), array() ),
        );
    }

    #[DataProvider( 'season_formats' )]
    public function test_league_hydration_uses_canonical_collection( array|string $input, array $expected ): void {
        $league = new League( League_Hydration_DTO::from_object( (object) array( 'name' => 'A', 'seasons' => $input ) ) );

        $this->assertInstanceOf( Season_Collection::class, $league->get_seasons_collection() );
        $this->assertSame( $expected, $league->get_seasons_collection()->all() );
        $this->assertSame( $expected, $league->get_seasons() );
        $this->assertSame( $expected, $league->seasons );
    }

    #[DataProvider( 'season_formats' )]
    public function test_event_hydration_keeps_json_view_in_sync_with_collection( array|string $input, array $expected ): void {
        $event = Event::from_object( (object) array( 'name' => 'A', 'type' => 'MD', 'competition_id' => 1, 'seasons' => $input ) );

        $this->assertInstanceOf( Season_Collection::class, $event->get_seasons_collection() );
        $this->assertSame( $expected, $event->get_seasons_collection()->all() );
        $this->assertSame( $expected, $event->get_seasons() );
        $this->assertSame( json_encode( $expected ), $event->get_seasons_json() );
        $this->assertSame( $event->get_seasons_json(), $event->seasons );
        $this->assertSame( count( $expected ), $event->num_seasons );
    }

    public function test_serialized_seasons_are_rejected_without_deserialization(): void {
        $serialized = serialize( array( '2026' => array( 'name' => '2026', 'rounds' => array( 1 ) ) ) );

        $league = new League( League_Hydration_DTO::from_object( (object) array( 'name' => 'A', 'seasons' => $serialized ) ) );
        $this->assertSame( array(), $league->get_seasons_collection()->all() );

        $event = Event::from_object( (object) array( 'name' => 'A', 'type' => 'MD', 'competition_id' => 1, 'seasons' => $serialized ) );
        $this->assertSame( array(), $event->get_seasons_collection()->all() );
        $this->assertSame( array(), $event->get_seasons() );
    }

    public function test_league_updates_box_round_keys_and_persists_rounds(): void {
        $seasons = array( '1' => array( 'name' => '1' ), '2' => array( 'name' => '2' ) );
        $league = new League();
        $league->set_seasons( json_encode( $seasons ) );

        $this->assertSame( $seasons, $league->get_seasons_collection()->all() );
        $league->set_rounds( '2', array( 3, 4 ) );
        $seasons['2']['rounds'] = array( 3, 4 );
        $this->assertSame( $seasons, $league->get_seasons_collection()->all() );
        $this->assertSame( $seasons, $league->seasons );

        $restored = new League( League_Hydration_DTO::from_object( (object) array( 'name' => 'A', 'seasons' => json_encode( $league->get_seasons() ) ) ) );
        $this->assertSame( $seasons, $restored->get_seasons_collection()->all() );
        $this->assertSame( $seasons, $restored->get_seasons() );
        $restored->set_seasons( json_encode( array( '3' => array( 'name' => '3' ) ) ) );
        $this->assertSame( array( 3 => array( 'name' => '3' ) ), $restored->get_seasons_collection()->all() );
    }

    public function test_event_season_mutations_replace_the_collection_and_preserve_box_keys(): void {
        $event = new Event();
        $this->assertSame( array(), $event->get_seasons_collection()->all() );
        $this->assertSame( '[]', $event->get_seasons_json() );

        $seasons = array( '1' => array( 'name' => '1' ), '2' => array( 'name' => '2' ) );
        $event->set_seasons( $seasons );
        $this->assertSame( $seasons, $event->get_seasons_collection()->all() );
        $this->assertSame( json_encode( $seasons ), $event->seasons );
        $this->assertSame( $seasons[2], $event->get_season_by_name( '2' ) );
        $this->assertTrue( $event->update_season( array( 'name' => '3' ) ) );
        $this->assertSame( array( 1, 2, 3 ), array_keys( $event->get_seasons_collection()->all() ) );
        $this->assertFalse( $event->update_seasons( $event->get_seasons() ) );
        $this->assertSame( $event->get_seasons(), json_decode( $event->get_seasons_json(), true ) );
    }

    public function test_competition_and_event_match_time_views_follow_native_values(): void {
        $competition = new Competition( 'A', 'league', 'adults', array( '2026' => array( 'name' => '2026' ) ) );
        $event = new Event();
        foreach ( array( $competition, $event ) as $aggregate ) {
            $this->assertSame( array( 'hour' => 19, 'minutes' => 30 ), $aggregate->default_match_start_time );
            $this->assertTrue( Match_Start_Time::default()->equals( $aggregate->get_default_match_start_time_vo() ) );
            $aggregate->set_default_match_start_time( array( 'hour' => '06', 'minutes' => '05' ) );
            $this->assertSame( array( 'hour' => 6, 'minutes' => 5 ), $aggregate->default_match_start_time );
            $time = new Match_Start_Time( 23, 59 );
            $aggregate->set_default_match_start_time( $time );
            $this->assertSame( $time, $aggregate->get_default_match_start_time_vo() );
            $this->assertSame( $time->to_array(), $aggregate->default_match_start_time );
        }
        $this->assertSame( array( '2026' => array( 'name' => '2026' ) ), $competition->get_seasons() );
        $this->assertSame( '{"2026":{"name":"2026"}}', $competition->get_seasons_json() );
    }

    public function test_event_hydrates_db_shaped_match_time_and_empty_array_defaults(): void {
        $event = Event::from_object( (object) array(
            'name'           => 'A',
            'type'           => 'MD',
            'competition_id' => 1,
            'settings'       => json_encode( array( 'default_match_start_time' => array( 'hour' => '19', 'minutes' => '30' ) ) ),
        ) );
        $this->assertSame( array( 'hour' => 19, 'minutes' => 30 ), $event->default_match_start_time );
        $this->assertTrue( Match_Start_Time::default()->equals( $event->get_default_match_start_time_vo() ) );

        $event->apply_settings( array( 'default_match_start_time' => array() ) );
        $this->assertSame( '19:30', $event->get_default_match_start_time_vo()->to_string() );
    }

    #[DataProvider( 'invalid_match_times' )]
    public function test_event_rejects_malformed_persisted_match_time( array $time ): void {
        $this->expectException( InvalidArgumentException::class );
        Event::from_object( (object) array(
            'name'           => 'A',
            'type'           => 'MD',
            'competition_id' => 1,
            'settings'       => json_encode( array( 'default_match_start_time' => $time ) ),
        ) );
    }

    public static function invalid_match_times(): array {
        return array(
            'missing minutes' => array( array( 'hour' => 19 ) ),
            'empty strings'   => array( array( 'hour' => '', 'minutes' => '' ) ),
            'out of range'    => array( array( 'hour' => 24, 'minutes' => 0 ) ),
        );
    }

    public function test_event_match_time_array_view_cannot_be_modified_indirectly(): void {
        $event = new Event();
        try {
            $event->default_match_start_time['hour'] = 1;
            $this->fail( 'Expected indirect mutation to be blocked.' );
        } catch ( Error $error ) {
            $this->assertSame( '19:30', $event->get_default_match_start_time_vo()->to_string() );
        }
    }
}