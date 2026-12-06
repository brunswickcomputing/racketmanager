<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\Fixture\Fixture_Hydration_DTO;
use Racketmanager\Domain\DTO\Fixture\Fixture_Team_Club_DTO;
use Racketmanager\Domain\DTO\Fixture\Fixture_Team_Slot_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Value_Objects\Match_Day;
use Racketmanager\Domain\Value_Objects\Season;
use Racketmanager\Domain\Value_Objects\Season_Identifier;

final class Fixture_Season_Match_Day_Hooks_Test extends TestCase {
    public function test_calendar_season_round_trips_and_exposes_season_vo(): void {
        $fixture = new Fixture();
        $fixture->set_season( '2025-2026' );
        self::assertSame( '2025-2026', $fixture->season );
        self::assertSame( '2025-2026', $fixture->get_season() );
        self::assertInstanceOf( Season::class, $fixture->get_season_vo() );
        self::assertInstanceOf( Season_Identifier::class, $fixture->get_season_identifier() );
        self::assertFalse( $fixture->get_season_identifier()->is_round() );
    }

    public function test_box_league_round_season_is_preserved_but_has_no_calendar_season(): void {
        $fixture = new Fixture();
        $fixture->set_season( '2' );
        self::assertSame( '2', $fixture->get_season() );
        self::assertNull( $fixture->get_season_vo() );
        self::assertTrue( $fixture->get_season_identifier()?->is_round() );
        self::assertSame( 2, $fixture->get_season_identifier()?->get_round() );
    }

    public function test_null_and_empty_season_clear_value(): void {
        $fixture = Fixture::from_array( array( 'season' => '2025' ) );
        $fixture->set_season( null );
        self::assertNull( $fixture->get_season() );
        self::assertNull( $fixture->get_season_identifier() );
        $fixture->set_season( '2025' );
        $fixture->set_season( '' );
        self::assertNull( $fixture->get_season() );
        self::assertNull( $fixture->get_season_vo() );
    }

    public function test_invalid_season_throws_and_keeps_previous_value(): void {
        $fixture = new Fixture();
        $fixture->set_season( '2025' );
        try {
            $fixture->set_season( 'not-a-season' );
            self::fail( 'Expected InvalidArgumentException' );
        } catch ( InvalidArgumentException ) {
            self::assertSame( '2025', $fixture->get_season() );
        }
    }

    public function test_hydration_preserves_calendar_and_round_seasons(): void {
        foreach ( array( '2025', '2025-2026', '1', '12' ) as $season ) {
            $dto = Fixture_Hydration_DTO::from_array( array( 'season' => $season ) );
            self::assertSame( $season, $dto->season_vo?->to_string() );
            self::assertSame( $season, ( new Fixture( $dto ) )->get_season() );
        }
        $dto = Fixture_Hydration_DTO::from_array( array() );
        self::assertNull( $dto->season_vo );
        self::assertNull( ( new Fixture( $dto ) )->get_season() );
    }

    public function test_hydration_rejects_invalid_season(): void {
        $this->expectException( InvalidArgumentException::class );
        Fixture_Hydration_DTO::from_array( array( 'season' => 'garbage' ) );
    }

    public function test_match_day_round_trips(): void {
        $fixture = new Fixture();
        $fixture->set_match_day( 5 );
        self::assertSame( 5, $fixture->match_day );
        self::assertSame( 5, $fixture->get_match_day() );
        self::assertInstanceOf( Match_Day::class, $fixture->get_match_day_vo() );
        self::assertTrue( $fixture->get_match_day_vo()->is_round() );
        $fixture->set_match_day( null );
        self::assertNull( $fixture->get_match_day() );
        self::assertNull( $fixture->get_match_day_vo() );
    }

    public function test_legacy_zero_match_day_is_preserved_as_unscheduled(): void {
        $fixture = new Fixture();
        $fixture->set_match_day( 0 );
        self::assertSame( 0, $fixture->get_match_day() );
        self::assertTrue( $fixture->get_match_day_vo()?->is_unscheduled() );
        self::assertFalse( $fixture->get_match_day_vo()?->is_round() );

        $hydrated = Fixture::from_array( array( 'match_day' => 0 ) );
        self::assertSame( 0, $hydrated->get_match_day() );
        self::assertTrue( $hydrated->get_match_day_vo()?->is_unscheduled() );
    }

    public function test_negative_match_day_throws(): void {
        $fixture = new Fixture();
        $this->expectException( InvalidArgumentException::class );
        $fixture->set_match_day( -1 );
    }

    public function test_hydration_rejects_negative_match_day(): void {
        $this->expectException( InvalidArgumentException::class );
        Fixture_Hydration_DTO::from_array( array( 'match_day' => -3 ) );
    }

    public function test_hydration_without_match_day_keeps_null(): void {
        self::assertNull( Fixture::from_array( array() )->get_match_day() );
    }

    public function test_get_teams_fallback_returns_typed_dtos_for_unknown_and_bye(): void {
        $fixture = Fixture::from_array( array( 'home_team' => '-1', 'away_team' => '20' ) );
        $teams   = $fixture->get_teams( 'Bye', 'Unknown' );

        self::assertInstanceOf( Fixture_Team_Slot_DTO::class, $teams['home'] );
        self::assertInstanceOf( Fixture_Team_Slot_DTO::class, $teams['away'] );
        self::assertInstanceOf( Fixture_Team_Club_DTO::class, $teams['home']->club );
        self::assertSame( 'Bye', $teams['home']->title );
        self::assertSame( 'Bye', $teams['home']->name );
        self::assertSame( 'Unknown', $teams['away']->name );
        self::assertSame( 'T', $teams['home']->team_type );
        self::assertNull( $teams['home']->club->id );
        self::assertSame( '', $teams['home']->club->shortcode );
        self::assertSame( array(), $teams['home']->players );
        self::assertSame( array(), $teams['home']->player );
        self::assertSame( '', $teams['home']->captain );
        self::assertFalse( $teams['away']->is_withdrawn );
    }

    public function test_get_teams_fallback_marks_non_numeric_slots_as_player_type(): void {
        $fixture = Fixture::from_array( array( 'home_team' => '1_semi_1', 'away_team' => '2_semi_1' ) );
        $teams   = $fixture->get_teams();
        self::assertSame( 'P', $teams['home']->team_type );
        self::assertSame( 'P', $teams['away']->team_type );
        self::assertSame( '1_semi_1', $teams['home']->id );
    }
}
