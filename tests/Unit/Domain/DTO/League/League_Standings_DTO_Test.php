<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\DTO\League;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\League\League_Standings_DTO;
use Racketmanager\Domain\Enums\Team_Profile;
use stdClass;

class League_Standings_DTO_Test extends TestCase {

    public function test_direct_constructor_instantiation_with_defaults(): void {
        $dto = new League_Standings_DTO(
            id: 1,
            league_id: 10,
            team_id: 20,
            team_name: 'Alpha Club',
            season: 2026,
            points: 12.5,
            done_matches: 4,
            won_matches: 3,
            lost_matches: 1,
            drawn_matches: 0,
            rank: 2,
            rating: 6.25,
            profile: Team_Profile::ACTIVE,
            status: 'confirmed',
        );

        $this->assertSame( 1, $dto->id );
        $this->assertSame( 10, $dto->league_id );
        $this->assertSame( 20, $dto->team_id );
        $this->assertSame( 'Alpha Club', $dto->team_name );
        $this->assertSame( 2026, $dto->season );
        $this->assertSame( 12.5, $dto->points );
        $this->assertSame( 4, $dto->done_matches );
        $this->assertSame( 3, $dto->won_matches );
        $this->assertSame( 1, $dto->lost_matches );
        $this->assertSame( 0, $dto->drawn_matches );
        $this->assertSame( 2, $dto->rank );
        $this->assertSame( 6.25, $dto->rating );
        $this->assertSame( Team_Profile::ACTIVE, $dto->profile );
        $this->assertSame( 'confirmed', $dto->status );

        // Default stats properties.
        $this->assertSame( 0, $dto->sets_won );
        $this->assertSame( 0, $dto->sets_allowed );
        $this->assertSame( 0, $dto->games_won );
        $this->assertSame( 0, $dto->games_allowed );
        $this->assertNull( $dto->sets_shared );
        $this->assertNull( $dto->straight_set );
        $this->assertNull( $dto->split_set );
        $this->assertNull( $dto->no_team );
        $this->assertNull( $dto->no_player );
        $this->assertNull( $dto->rubbers_won );
        $this->assertNull( $dto->rubbers_shared );
        $this->assertNull( $dto->matches_won );
        $this->assertNull( $dto->matches_shared );
        $this->assertSame( array(), $dto->custom );
    }

    public function test_direct_constructor_instantiation_with_custom_values(): void {
        $custom_payload = array(
            'extra_field' => 'custom_data',
        );

        $dto = new League_Standings_DTO(
            id: 5,
            league_id: 15,
            team_id: 25,
            team_name: 'Beta Team',
            season: 2025,
            points: 21.0,
            done_matches: 8,
            won_matches: 6,
            lost_matches: 1,
            drawn_matches: 1,
            rank: 1,
            rating: 9.8,
            profile: Team_Profile::NEW,
            status: 'active',
            sets_won: 18,
            sets_allowed: 6,
            games_won: 120,
            games_allowed: 80,
            sets_shared: '2',
            straight_set: array( 'won' => 4, 'lost' => 1 ),
            split_set: array( 'won' => 2, 'lost' => 0 ),
            no_team: '1',
            no_player: '0',
            rubbers_won: 12,
            rubbers_shared: 3,
            matches_won: 6,
            matches_shared: 1,
            custom: $custom_payload,
        );

        $this->assertSame( 5, $dto->id );
        $this->assertSame( 15, $dto->league_id );
        $this->assertSame( 25, $dto->team_id );
        $this->assertSame( 'Beta Team', $dto->team_name );
        $this->assertSame( 2025, $dto->season );
        $this->assertSame( 21.0, $dto->points );
        $this->assertSame( 8, $dto->done_matches );
        $this->assertSame( 6, $dto->won_matches );
        $this->assertSame( 1, $dto->lost_matches );
        $this->assertSame( 1, $dto->drawn_matches );
        $this->assertSame( 1, $dto->rank );
        $this->assertSame( 9.8, $dto->rating );
        $this->assertSame( Team_Profile::NEW, $dto->profile );
        $this->assertSame( 'active', $dto->status );
        $this->assertSame( 18, $dto->sets_won );
        $this->assertSame( 6, $dto->sets_allowed );
        $this->assertSame( 120, $dto->games_won );
        $this->assertSame( 80, $dto->games_allowed );
        $this->assertSame( '2', $dto->sets_shared );
        $this->assertSame( array( 'won' => 4, 'lost' => 1 ), $dto->straight_set );
        $this->assertSame( array( 'won' => 2, 'lost' => 0 ), $dto->split_set );
        $this->assertSame( '1', $dto->no_team );
        $this->assertSame( '0', $dto->no_player );
        $this->assertSame( 12, $dto->rubbers_won );
        $this->assertSame( 3, $dto->rubbers_shared );
        $this->assertSame( 6, $dto->matches_won );
        $this->assertSame( 1, $dto->matches_shared );
        $this->assertSame( $custom_payload, $dto->custom );
    }

    public function test_from_object_with_json_encoded_custom(): void {
        $custom_data = array(
            'sets_won'       => 16,
            'sets_allowed'   => 4,
            'games_won'      => 105,
            'games_allowed'  => 62,
            'sets_shared'    => '3',
            'straight_set'   => array( 'won' => 5, 'lost' => 0 ),
            'split_set'      => array( 'won' => 1, 'lost' => 1 ),
            'no_team'        => '0',
            'no_player'      => '1',
            'rubbers_won'    => 10,
            'rubbers_shared' => 2,
            'matches_won'    => 5,
            'matches_shared' => 1,
            'extra_stats'    => 'extra_value',
        );

        $row                 = new stdClass();
        $row->id             = '101';
        $row->league_id      = '5';
        $row->team_id        = '42';
        $row->team_name      = 'Gamma Racqueteers';
        $row->season         = '2026';
        $row->points         = '18.5';
        $row->done_matches   = '6';
        $row->won_matches    = '5';
        $row->lost_matches   = '1';
        $row->drawn_matches  = '0';
        $row->rank           = '1';
        $row->rating         = '7.75';
        $row->profile        = '1';
        $row->status         = 'confirmed';
        $row->custom         = wp_json_encode( $custom_data );

        $dto = League_Standings_DTO::from_object( $row );

        $this->assertSame( 101, $dto->id );
        $this->assertSame( 5, $dto->league_id );
        $this->assertSame( 42, $dto->team_id );
        $this->assertSame( 'Gamma Racqueteers', $dto->team_name );
        $this->assertSame( 2026, $dto->season );
        $this->assertSame( 18.5, $dto->points );
        $this->assertSame( 6, $dto->done_matches );
        $this->assertSame( 5, $dto->won_matches );
        $this->assertSame( 1, $dto->lost_matches );
        $this->assertSame( 0, $dto->drawn_matches );
        $this->assertSame( 1, $dto->rank );
        $this->assertSame( 7.75, $dto->rating );
        $this->assertSame( Team_Profile::ACTIVE, $dto->profile );
        $this->assertSame( 'confirmed', $dto->status );

        // Statistics unrolled from JSON.
        $this->assertSame( 16, $dto->sets_won );
        $this->assertSame( 4, $dto->sets_allowed );
        $this->assertSame( 105, $dto->games_won );
        $this->assertSame( 62, $dto->games_allowed );
        $this->assertSame( '3', $dto->sets_shared );
        $this->assertSame( array( 'won' => 5, 'lost' => 0 ), $dto->straight_set );
        $this->assertSame( array( 'won' => 1, 'lost' => 1 ), $dto->split_set );
        $this->assertSame( '0', $dto->no_team );
        $this->assertSame( '1', $dto->no_player );
        $this->assertSame( 10, $dto->rubbers_won );
        $this->assertSame( 2, $dto->rubbers_shared );
        $this->assertSame( 5, $dto->matches_won );
        $this->assertSame( 1, $dto->matches_shared );

        // Entire decoded payload stored in custom.
        $this->assertSame( $custom_data, $dto->custom );
    }

    public function test_from_object_with_legacy_php_serialized_custom(): void {
        $custom_data = array(
            'sets_won'       => 12,
            'sets_allowed'   => 8,
            'games_won'      => 90,
            'games_allowed'  => 72,
            'sets_shared'    => '1',
            'straight_set'   => array( 'won' => 3, 'lost' => 2 ),
            'split_set'      => null,
            'no_team'        => null,
            'no_player'      => null,
            'rubbers_won'    => 7,
            'rubbers_shared' => null,
            'matches_won'    => 4,
            'matches_shared' => 0,
        );

        $row            = new stdClass();
        $row->id        = 12;
        $row->league_id = 3;
        $row->team_id   = 19;
        $row->title     = 'Delta Tennis Club';
        $row->season    = 2024;
        $row->points    = 15.0;
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
        $row->custom    = serialize( $custom_data );

        $dto = League_Standings_DTO::from_object( $row );

        $this->assertSame( 'Delta Tennis Club', $dto->team_name );
        // Serialized PHP strings are safely rejected without deserialization, falling back to empty custom defaults.
        $this->assertSame( 0, $dto->sets_won );
        $this->assertSame( 0, $dto->sets_allowed );
        $this->assertSame( 0, $dto->games_won );
        $this->assertSame( 0, $dto->games_allowed );
        $this->assertNull( $dto->sets_shared );
        $this->assertNull( $dto->straight_set );
        $this->assertNull( $dto->split_set );
        $this->assertNull( $dto->no_team );
        $this->assertNull( $dto->no_player );
        $this->assertNull( $dto->rubbers_won );
        $this->assertNull( $dto->rubbers_shared );
        $this->assertNull( $dto->matches_won );
        $this->assertNull( $dto->matches_shared );
        $this->assertSame( array(), $dto->custom );
    }

    public function test_from_object_with_empty_and_null_custom(): void {
        $inputs = array(
            'empty_string' => '',
            'null_value'   => null,
            'empty_array'  => array(),
        );

        foreach ( $inputs as $type => $custom_val ) {
            $row         = new stdClass();
            $row->id     = 1;
            $row->custom = $custom_val;

            $dto = League_Standings_DTO::from_object( $row );

            $this->assertSame( 0, $dto->sets_won, "Failed for custom type: {$type}" );
            $this->assertSame( 0, $dto->sets_allowed, "Failed for custom type: {$type}" );
            $this->assertSame( 0, $dto->games_won, "Failed for custom type: {$type}" );
            $this->assertSame( 0, $dto->games_allowed, "Failed for custom type: {$type}" );
            $this->assertNull( $dto->sets_shared, "Failed for custom type: {$type}" );
            $this->assertNull( $dto->straight_set, "Failed for custom type: {$type}" );
            $this->assertNull( $dto->split_set, "Failed for custom type: {$type}" );
            $this->assertNull( $dto->no_team, "Failed for custom type: {$type}" );
            $this->assertNull( $dto->no_player, "Failed for custom type: {$type}" );
            $this->assertNull( $dto->rubbers_won, "Failed for custom type: {$type}" );
            $this->assertNull( $dto->rubbers_shared, "Failed for custom type: {$type}" );
            $this->assertNull( $dto->matches_won, "Failed for custom type: {$type}" );
            $this->assertNull( $dto->matches_shared, "Failed for custom type: {$type}" );
            $this->assertSame( array(), $dto->custom, "Failed for custom type: {$type}" );
        }

        // Test with missing custom property entirely.
        $empty_row = new stdClass();
        $dto       = League_Standings_DTO::from_object( $empty_row );
        $this->assertSame( 0, $dto->sets_won );
        $this->assertSame( array(), $dto->custom );
    }

    public function test_from_object_with_malformed_custom(): void {
        $malformed_inputs = array(
            'malformed_json'       => '{"sets_won": 10, "unclosed',
            'malformed_serialized' => 'a:2:{s:8:"sets_won";i:10;',
            'arbitrary_string'     => 'some plain text error message',
        );

        foreach ( $malformed_inputs as $type => $bad_custom ) {
            $row         = new stdClass();
            $row->id     = 2;
            $row->custom = $bad_custom;

            $dto = League_Standings_DTO::from_object( $row );

            $this->assertSame( 0, $dto->sets_won, "Failed gracefully handling {$type}" );
            $this->assertSame( 0, $dto->games_won, "Failed gracefully handling {$type}" );
            $this->assertSame( array(), $dto->custom, "Failed resetting custom array for {$type}" );
        }
    }

    public function test_from_object_with_slashed_custom_data(): void {
        $row         = new stdClass();
        $row->id     = 3;
        $row->custom = wp_json_encode(
            array(
                'no_team' => "Player\\'s club",
                'notes'   => "St. Mary\\'s",
            )
        );

        $dto = League_Standings_DTO::from_object( $row );

        $this->assertSame( "Player's club", $dto->no_team );
        $this->assertSame( "St. Mary's", $dto->custom['notes'] );
    }

    public function test_from_object_points_calculation(): void {
        // Direct points property present.
        $row1         = new stdClass();
        $row1->points = '17.5';
        $dto1         = League_Standings_DTO::from_object( $row1 );
        $this->assertSame( 17.5, $dto1->points );

        // points missing, points_plus and add_points present.
        $row2               = new stdClass();
        $row2->points_plus  = '10.5';
        $row2->add_points   = '2.0';
        $dto2               = League_Standings_DTO::from_object( $row2 );
        $this->assertSame( 12.5, $dto2->points );

        // points missing, only points_plus present.
        $row3               = new stdClass();
        $row3->points_plus  = '8';
        $dto3               = League_Standings_DTO::from_object( $row3 );
        $this->assertSame( 8.0, $dto3->points );

        // All points properties missing.
        $row4 = new stdClass();
        $dto4 = League_Standings_DTO::from_object( $row4 );
        $this->assertSame( 0.0, $dto4->points );
    }

    public function test_from_object_profile_resolution(): void {
        // Enum instance.
        $dto_enum = League_Standings_DTO::from_object( array( 'profile' => Team_Profile::WITHDRAWN ) );
        $this->assertSame( Team_Profile::WITHDRAWN, $dto_enum->profile );

        // Integer values matching enum cases.
        $dto_p0 = League_Standings_DTO::from_object( array( 'profile' => 0 ) );
        $this->assertSame( Team_Profile::PENDING, $dto_p0->profile );

        $dto_p1 = League_Standings_DTO::from_object( array( 'profile' => '1' ) );
        $this->assertSame( Team_Profile::ACTIVE, $dto_p1->profile );

        $dto_p2 = League_Standings_DTO::from_object( array( 'profile' => 2 ) );
        $this->assertSame( Team_Profile::NEW, $dto_p2->profile );

        $dto_p3 = League_Standings_DTO::from_object( array( 'profile' => 3 ) );
        $this->assertSame( Team_Profile::WITHDRAWN, $dto_p3->profile );

        // Unknown integer defaults to ACTIVE.
        $dto_unknown = League_Standings_DTO::from_object( array( 'profile' => 99 ) );
        $this->assertSame( Team_Profile::ACTIVE, $dto_unknown->profile );

        // String names.
        $dto_str_pending = League_Standings_DTO::from_object( array( 'profile' => 'pending' ) );
        $this->assertSame( Team_Profile::PENDING, $dto_str_pending->profile );

        $dto_str_withdrawn = League_Standings_DTO::from_object( array( 'profile' => 'WITHDRAWN' ) );
        $this->assertSame( Team_Profile::WITHDRAWN, $dto_str_withdrawn->profile );

        $dto_str_new = League_Standings_DTO::from_object( array( 'profile' => 'new' ) );
        $this->assertSame( Team_Profile::NEW, $dto_str_new->profile );

        $dto_str_invalid = League_Standings_DTO::from_object( array( 'profile' => 'unrecognized' ) );
        $this->assertSame( Team_Profile::ACTIVE, $dto_str_invalid->profile );
    }

    public function test_from_object_name_and_draw_matches_fallbacks(): void {
        // Fallback to title when team_name is absent.
        $dto_title = League_Standings_DTO::from_object(
            array(
                'title'        => 'Epsilon Team',
                'draw_matches' => '3',
            )
        );
        $this->assertSame( 'Epsilon Team', $dto_title->team_name );
        $this->assertSame( 3, $dto_title->drawn_matches );

        // Priority given to team_name and drawn_matches.
        $dto_explicit = League_Standings_DTO::from_object(
            array(
                'team_name'     => 'Zeta Team',
                'title'         => 'Ignored Title',
                'drawn_matches' => 5,
                'draw_matches'  => 2,
            )
        );
        $this->assertSame( 'Zeta Team', $dto_explicit->team_name );
        $this->assertSame( 5, $dto_explicit->drawn_matches );
    }

    public function test_from_object_with_additional_info_row_fallback(): void {
        $row = new stdClass();
        $row->id = 1;
        $row->additional_info = wp_json_encode(
            array(
                'sets_won'  => 8,
                'games_won' => 45,
            )
        );

        $dto = League_Standings_DTO::from_object( $row );

        $this->assertSame( 8, $dto->sets_won );
        $this->assertSame( 45, $dto->games_won );
        $this->assertSame( 8, $dto->custom['sets_won'] );
    }

    public function test_backward_compatibility_additional_info_access(): void {
        $custom_data = array(
            'sets_won'   => 10,
            'games_won'  => 70,
            'extra_note' => 'legacy test',
        );

        $dto_populated = League_Standings_DTO::from_object(
            array(
                'id'     => 1,
                'custom' => wp_json_encode( $custom_data ),
            )
        );

        $this->assertTrue( isset( $dto_populated->additional_info ) );
        $this->assertSame( $custom_data, $dto_populated->additional_info );

        $dto_empty = League_Standings_DTO::from_object(
            array(
                'id'     => 2,
                'custom' => '',
            )
        );

        $this->assertFalse( isset( $dto_empty->additional_info ) );
        $this->assertSame( array(), $dto_empty->additional_info );

        // Other non-existent properties return null and isset is false.
        $this->assertFalse( isset( $dto_populated->non_existent_property ) );
        $this->assertNull( $dto_populated->non_existent_property );
    }

    public function test_from_array_matches_from_object(): void {
        $data = array(
            'id'            => 10,
            'league_id'     => 2,
            'team_id'       => 30,
            'team_name'     => 'Theta Club',
            'season'        => 2026,
            'points'        => 14.0,
            'done_matches'  => 4,
            'won_matches'   => 3,
            'lost_matches'  => 1,
            'drawn_matches' => 0,
            'rank'          => 1,
            'rating'        => 8.0,
            'profile'       => '1',
            'status'        => 'confirmed',
            'custom'        => wp_json_encode(
                array(
                    'sets_won'      => 9,
                    'sets_allowed'  => 3,
                    'games_won'     => 60,
                    'games_allowed' => 35,
                )
            ),
        );

        $from_array  = League_Standings_DTO::from_array( $data );
        $from_object = League_Standings_DTO::from_object( (object) $data );

        $this->assertEquals( $from_object, $from_array );
        $this->assertSame( 9, $from_array->sets_won );
        $this->assertSame( 3, $from_array->sets_allowed );
        $this->assertSame( 60, $from_array->games_won );
        $this->assertSame( 35, $from_array->games_allowed );
    }

    public function test_from_object_coerces_wrong_typed_metric_values_to_safe_defaults(): void {
        $custom_wrong_types = array(
            'sets_won'       => 'abc',
            'sets_allowed'   => array( 1, 2 ),
            'games_won'      => 12.7,
            'games_allowed'  => '95.4',
            'sets_shared'    => array( 'shared' ),
            'straight_set'   => 'not_an_array',
            'split_set'      => 42,
            'no_team'        => array( 'invalid' ),
            'no_player'      => null,
            'rubbers_won'    => 'n/a',
            'rubbers_shared' => array( 5 ),
            'matches_won'    => '10',
            'matches_shared' => 'invalid_number',
        );

        $dto = League_Standings_DTO::from_object(
            array(
                'id'     => 1,
                'custom' => wp_json_encode( $custom_wrong_types ),
            )
        );

        $this->assertSame( 0, $dto->sets_won );
        $this->assertSame( 0, $dto->sets_allowed );
        $this->assertSame( 12, $dto->games_won );
        $this->assertSame( 95, $dto->games_allowed );
        $this->assertNull( $dto->sets_shared );
        $this->assertNull( $dto->straight_set );
        $this->assertNull( $dto->split_set );
        $this->assertNull( $dto->no_team );
        $this->assertNull( $dto->no_player );
        $this->assertNull( $dto->rubbers_won );
        $this->assertNull( $dto->rubbers_shared );
        $this->assertSame( 10, $dto->matches_won );
        $this->assertNull( $dto->matches_shared );
    }

    public function test_row_column_and_custom_precedence(): void {
        // Case 1: Top-level row column feeds statistics when custom is empty or absent.
        $row_with_top_level_stats = array(
            'id'            => 1,
            'team_name'     => 'Row Team',
            'sets_won'      => '7',
            'sets_allowed'  => '3',
            'games_won'     => '50',
            'games_allowed' => '30',
            'custom'        => '',
        );

        $dto_row = League_Standings_DTO::from_object( $row_with_top_level_stats );
        $this->assertSame( 7, $dto_row->sets_won );
        $this->assertSame( 3, $dto_row->sets_allowed );
        $this->assertSame( 50, $dto_row->games_won );
        $this->assertSame( 30, $dto_row->games_allowed );

        // Case 2: Custom column overrides top-level row column values when both are present.
        $row_with_conflicting_custom = array(
            'id'            => 1,
            'team_name'     => 'Row Team',
            'sets_won'      => 7,
            'sets_allowed'  => 3,
            'games_won'     => 50,
            'games_allowed' => 30,
            'custom'        => wp_json_encode(
                array(
                    'sets_won'  => 15,
                    'games_won' => 90,
                )
            ),
        );

        $dto_override = League_Standings_DTO::from_object( $row_with_conflicting_custom );
        $this->assertSame( 15, $dto_override->sets_won );
        $this->assertSame( 3, $dto_override->sets_allowed );
        $this->assertSame( 90, $dto_override->games_won );
        $this->assertSame( 30, $dto_override->games_allowed );
    }
}
