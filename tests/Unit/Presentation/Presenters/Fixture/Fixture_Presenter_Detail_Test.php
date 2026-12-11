<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters\Fixture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Scoring\Set_Score;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Event_Test_Factory;

/**
 * Detail read model branches reached through map_to_detail_read_model().
 */
class Fixture_Presenter_Detail_Test extends TestCase {
    use Fixture_Presenter_Test_Helpers;

    /**
     * Map a single rubber and return its mapped array.
     *
     * @param array<string, mixed> $rubber
     */
    private function map_rubber( array $rubber, int $num_sets = 3 ): array {
        $rubber = (object) array_merge( [ 'id' => 1, 'type' => 'MS', 'rubber_number' => 1, 'players' => [], 'sets' => [] ], $rubber );
        return $this->detail( [ $rubber ], $num_sets )->rubbers[0];
    }

    private function detail( array $rubbers, int $num_sets = 3, array $props = [] ) {
        $fixture = $this->make_fixture( [ 'get_id' => 9, 'get_home_team' => '1', 'get_away_team' => '2', 'get_season' => '2026' ] );
        $dto     = $this->make_app_details_dto( $fixture, array_merge( [
            'event'       => Event_Test_Factory::create( name: 'Summer League', num_sets: $num_sets ),
            'competition' => Competition_Test_Factory::create( type: Competition_Type::LEAGUE ),
            'rubbers'     => $rubbers,
        ], $props ) );
        return $this->make_presenter()->map_to_detail_read_model( $dto );
    }

    // -------------------------------------------------------------------------
    // Set extraction
    // -------------------------------------------------------------------------

    public function test_set_extraction_variants(): void {
        $sets = $this->map_rubber( [
            'sets' => [
                [ 'home_games' => 7, 'away_games' => 6, 'home_tiebreak' => 7 ],
                [ 'player1' => '4', 'player2' => '6', 'tiebreak' => '5' ],
                new Set_Score( 6, 0, null, null ),
                [ 'player1' => '', 'player2' => '' ],
                42,
            ],
        ] )['sets'];

        $this->assertSame(
            [
                1 => [ 'home' => 7, 'away' => 6, 'tiebreak' => 7, 'home_won' => true, 'away_won' => false ],
                2 => [ 'home' => 4, 'away' => 6, 'tiebreak' => 5, 'home_won' => false, 'away_won' => true ],
                3 => [ 'home' => 6, 'away' => 0, 'tiebreak' => '', 'home_won' => true, 'away_won' => false ],
            ],
            $sets
        );
    }

    public function test_unscored_sets_fall_back_to_event_num_sets_placeholders(): void {
        $sets = $this->map_rubber( [ 'sets' => [ [ 'player1' => '', 'player2' => '' ], 'not-a-score' ] ], 5 )['sets'];

        $this->assertCount( 5, $sets );
        $this->assertSame( [ 'home' => '', 'away' => '', 'tiebreak' => '', 'home_won' => false, 'away_won' => false ], $sets[5] );
    }

    public function test_num_sets_from_event_and_default_without_rubbers_or_event(): void {
        $this->assertSame( 5, $this->detail( [], 5 )->num_sets );
        $this->assertSame( 3, $this->detail( [], 3, [ 'event' => null ] )->num_sets );
    }

    // -------------------------------------------------------------------------
    // Slots and gender defaults
    // -------------------------------------------------------------------------

    public static function slot_provider(): array {
        $p = static fn( array $extra = [] ) => (object) array_merge( [ 'display_name' => 'P', 'system_record' => true ], $extra );
        return [
            'player_ref wins over key'      => [ [ 0 => $p( [ 'player_ref' => '2' ] ) ], [ 2 ] ],
            'key 0 then key 1'              => [ [ 0 => $p(), 1 => $p() ], [ 1, 2 ] ],
            'key 1 alone is slot 1'         => [ [ 1 => $p() ], [ 1 ] ],
            'keys 1 and 2'                  => [ [ 1 => $p(), 2 => $p() ], [ 1, 2 ] ],
            'string keys use mapped count'  => [ [ 'a' => $p(), 'b' => $p() ], [ 1, 2 ] ],
            'array player detail'           => [ [ 'x' => [ 'name' => 'Arr', 'system_record' => true, 'player_ref' => 1 ] ], [ 1 ] ],
        ];
    }

    #[DataProvider( 'slot_provider' )]
    public function test_slot_resolution( array $players, array $expected_slots ): void {
        $home = $this->map_rubber( [ 'type' => 'MD', 'players' => [ 'home' => $players ] ] )['opponents']['home']['players'];

        $this->assertSame( $expected_slots, array_column( $home, 'slot' ) );
    }

    public static function gender_provider(): array {
        return [
            'mixed type'          => [ 'XD', null, [ 'm', 'f' ] ],
            'mixed via title'     => [ 'D', 'XD1', [ 'm', 'f' ] ],
            'womens doubles'      => [ 'WD', null, [ 'f', 'f' ] ],
            'girls singles'       => [ 'GS', null, [ 'f', 'f' ] ],
            'mens doubles'        => [ 'MD', null, [ 'm', 'm' ] ],
        ];
    }

    #[DataProvider( 'gender_provider' )]
    public function test_default_gender_for_slot( string $type, ?string $title, array $expected ): void {
        $players = [ 0 => (object) [ 'display_name' => 'A', 'system_record' => true ], 1 => (object) [ 'display_name' => 'B', 'system_record' => true ] ];
        $rubber  = [ 'type' => $type, 'players' => [ 'home' => $players ] ];
        if ( null !== $title ) {
            $rubber['title'] = $title;
        }
        $home = $this->map_rubber( $rubber )['opponents']['home'];

        $this->assertSame( $expected, array_column( $home['players'], 'gender' ) );
        $this->assertSame( $expected[0], $home['gender'] );
    }

    public function test_opponent_gender_without_players_uses_rubber_type(): void {
        $this->assertSame( 'f', $this->map_rubber( [ 'type' => 'WS' ] )['opponents']['away']['gender'] );
        $this->assertSame( 'm', $this->map_rubber( [ 'type' => 'MS' ] )['opponents']['away']['gender'] );
    }

    public function test_player_id_name_and_url_resolution(): void {
        $players = [
            0 => (object) [ 'registration_id' => '55', 'id' => 3, 'display_name' => 'Reg Player', 'system_record' => false ],
            1 => [ 'id' => '8', 'name' => 'Array Name' ],
        ];
        $home = $this->map_rubber( [ 'type' => 'MD', 'players' => [ 'home' => $players ] ] )['opponents']['home']['players'];

        $this->assertSame( [ 55, 8 ], array_column( $home, 'id' ) );
        $this->assertSame( [ 'Reg Player', 'Array Name' ], array_column( $home, 'name' ) );
        $this->assertSame( '/leagues/summer-league/2026/player/reg-player/', $home[0]['url'] );
    }

    // -------------------------------------------------------------------------
    // Rubber status flags
    // -------------------------------------------------------------------------

    public static function rubber_status_provider(): array {
        return [
            'tie shared'               => [ [ 'winner_id' => '-1', 'is_shared' => true ], [ 'T', 'tie', 'Not played', false ], [ 'T', 'tie', 'Not played', false ] ],
            'tie integer id'           => [ [ 'winner_id' => -1 ], [ 'T', 'tie', null, false ], [ 'T', 'tie', null, false ] ],
            'home win, loser walkover' => [ [ 'winner_id' => '1', 'is_walkover' => true ], [ 'W', 'winner', null, true ], [ 'L', 'loser', 'Walkover', false ] ],
            'away win, loser retired'  => [ [ 'winner_id' => '2', 'is_retired' => true ], [ 'L', 'loser', 'Retired', false ], [ 'W', 'winner', null, true ] ],
            'win abandoned'            => [ [ 'winner_id' => '1', 'is_abandoned' => true ], [ 'W', 'winner', 'Abandoned', true ], [ 'L', 'loser', 'Abandoned', false ] ],
            'loss invalid player'      => [ [ 'winner_id' => '1', 'is_invalid' => true ], [ 'W', 'winner', null, true ], [ 'L', 'loser', 'Invalid player', false ] ],
            'no winner'                => [ [], [ null, null, null, false ], [ null, null, null, false ] ],
            'unknown winner id'        => [ [ 'winner_id' => '99' ], [ null, null, null, false ], [ null, null, null, false ] ],
        ];
    }

    #[DataProvider( 'rubber_status_provider' )]
    public function test_rubber_status_flags( array $rubber, array $home, array $away ): void {
        $opponents = $this->map_rubber( $rubber )['opponents'];
        $pick      = static fn( array $o ) => [ $o['status_text'], $o['status_class'], $o['message'], $o['is_winner'] ];

        $this->assertSame( $home, $pick( $opponents['home'] ) );
        $this->assertSame( $away, $pick( $opponents['away'] ) );
    }

    // -------------------------------------------------------------------------
    // Location and team fallbacks
    // -------------------------------------------------------------------------

    public function test_host_team_without_club_has_no_location(): void {
        $home = new \Racketmanager\Domain\DTO\Team\Team_Details_DTO( $this->createStub( \Racketmanager\Domain\Team\Team::class ), null );

        $this->assertNull( $this->detail( [], 3, [ 'home_team' => $home ] )->location );
    }

    public function test_rubber_team_names_fall_back_to_previous_titles(): void {
        $opponents = $this->detail(
            [ (object) [ 'id' => 1, 'type' => 'MS', 'rubber_number' => 1 ] ],
            3,
            [ 'prev_home_fixture_title' => 'Winner A', 'enriched_data' => [ 'prev_away_fixture_title' => 'Winner B' ] ]
        )->rubbers[0]['opponents'];

        $this->assertSame( 'Winner A', $opponents['home']['team_name'] );
        $this->assertSame( 'Winner B', $opponents['away']['team_name'] );
        $this->assertSame( '1', $opponents['home']['team_id'] );
        $this->assertSame( '2', $opponents['away']['team_id'] );
    }
}
