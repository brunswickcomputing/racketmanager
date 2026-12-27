<?php
declare( strict_types=1 );
/**
 * Admin Results Match DTO Test
 *
 * @package RacketManager
 * @subpackage Tests/Unit/Admin/DTO/Results
 */

namespace Racketmanager\Tests\Unit\Admin\DTO\Results;

use DateTimeImmutable;
use Error;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\DTO\Results\Admin_Results_Match_DTO;
use Racketmanager\Domain\DTO\Fixture\Fixture_Hydration_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Scoring\Score;
use stdClass;

/**
 * Class Admin_Results_Match_DTO_Test
 */
final class Admin_Results_Match_DTO_Test extends TestCase {

    /**
     * Test constructor with defaults.
     */
    public function test_can_construct_with_defaults(): void {
        $dto = new Admin_Results_Match_DTO();

        $this->assertNull( $dto->id );
        $this->assertNull( $dto->league_id );
        $this->assertNull( $dto->league_name );
        $this->assertNull( $dto->date );
        $this->assertSame( '', $dto->match_title );
        $this->assertSame( '', $dto->link );
        $this->assertSame( '', $dto->score );
        $this->assertSame( '', $dto->confirmed_display );
        $this->assertNull( $dto->result_overdue_date );
        $this->assertNull( $dto->overdue_time );
        $this->assertNull( $dto->league );
    }

    /**
     * Test constructor with all explicit values.
     */
    public function test_can_construct_with_all_explicit_values(): void {
        $league = (object) array(
            'id'   => 42,
            'name' => 'Premier Division',
        );

        $dto = new Admin_Results_Match_DTO(
            id: 101,
            league_id: 42,
            league_name: 'Premier Division',
            date: '2026-10-15',
            match_title: 'Team A vs Team B',
            link: 'https://example.com/fixtures/101/',
            score: '6-4 6-2',
            confirmed_display: 'Confirmed',
            result_overdue_date: '2026-10-16 12:00:00',
            overdue_time: 1.5,
            league: $league,
        );

        $this->assertSame( 101, $dto->id );
        $this->assertSame( 42, $dto->league_id );
        $this->assertSame( 'Premier Division', $dto->league_name );
        $this->assertSame( '2026-10-15', $dto->date );
        $this->assertSame( 'Team A vs Team B', $dto->match_title );
        $this->assertSame( 'https://example.com/fixtures/101/', $dto->link );
        $this->assertSame( '6-4 6-2', $dto->score );
        $this->assertSame( 'Confirmed', $dto->confirmed_display );
        $this->assertSame( '2026-10-16 12:00:00', $dto->result_overdue_date );
        $this->assertSame( 1.5, $dto->overdue_time );
        $this->assertSame( $league, $dto->league );
    }

    /**
     * Test DTO immutability.
     */
    public function test_dto_is_immutable(): void {
        $dto = new Admin_Results_Match_DTO( id: 1 );

        $this->expectException( Error::class );
        /** @phpstan-ignore-next-line */
        $dto->id = 2;
    }

    /**
     * Test from_match with stdClass query row.
     */
    public function test_from_match_with_stdclass_query_row(): void {
        $row                      = new stdClass();
        $row->id                  = 55;
        $row->league_id           = 12;
        $row->league_name         = 'Division 1';
        $row->date                = '2026-11-01';
        $row->match_title         = 'Club X vs Club Y';
        $row->link                = 'https://example.com/match/55';
        $row->score               = '4-2';
        $row->confirmed_display   = 'Approved';
        $row->result_overdue_date = '2026-11-03 00:00:00';
        $row->overdue_time        = 0.8;
        $row->league              = (object) array( 'id' => 12 );

        $dto = Admin_Results_Match_DTO::from_match( $row );

        $this->assertSame( 55, $dto->id );
        $this->assertSame( 12, $dto->league_id );
        $this->assertSame( 'Division 1', $dto->league_name );
        $this->assertSame( '2026-11-01', $dto->date );
        $this->assertSame( 'Club X vs Club Y', $dto->match_title );
        $this->assertSame( 'https://example.com/match/55', $dto->link );
        $this->assertSame( '4-2', $dto->score );
        $this->assertSame( 'Approved', $dto->confirmed_display );
        $this->assertSame( '2026-11-03 00:00:00', $dto->result_overdue_date );
        $this->assertSame( 0.8, $dto->overdue_time );
        $this->assertSame( $row->league, $dto->league );
    }

    /**
     * Test from_match coerces numeric strings from database rows.
     */
    public function test_from_match_coerces_numeric_strings(): void {
        $row            = new stdClass();
        $row->id        = '55';
        $row->league_id = '12';

        $dto = Admin_Results_Match_DTO::from_match( $row );

        $this->assertSame( 55, $dto->id );
        $this->assertSame( 12, $dto->league_id );
    }

    /**
     * Test from_match preserves zero score.
     */
    public function test_from_match_preserves_zero_score(): void {
        $row        = new stdClass();
        $row->id    = 10;
        $row->score = '0';

        $dto = Admin_Results_Match_DTO::from_match( $row );

        $this->assertSame( '0', $dto->score );
    }

    /**
     * Test from_match resolves league name and ID from league object.
     */
    public function test_from_match_resolves_league_name_and_id_from_league_object(): void {
        $league = (object) array(
            'id'    => 8,
            'title' => 'Championship',
        );

        $row         = new stdClass();
        $row->id     = 20;
        $row->league = $league;

        $dto = Admin_Results_Match_DTO::from_match( $row );

        $this->assertSame( 8, $dto->league_id );
        $this->assertSame( 'Championship', $dto->league_name );
    }

    /**
     * Test from_match resolves league name via get_name() method if present.
     */
    public function test_from_match_resolves_league_name_from_get_name_method(): void {
        $league = new class() {
            public int $id = 7;
            public function get_name(): string {
                return 'Super League';
            }
        };

        $row         = new stdClass();
        $row->id     = 25;
        $row->league = $league;

        $dto = Admin_Results_Match_DTO::from_match( $row );

        $this->assertSame( 7, $dto->league_id );
        $this->assertSame( 'Super League', $dto->league_name );
    }

    /**
     * Test from_match preserves pre-resolved confirmed display on query row.
     */
    public function test_from_match_preserves_pre_resolved_confirmed_display(): void {
        $row_pre_resolved                    = new stdClass();
        $row_pre_resolved->id                = 1;
        $row_pre_resolved->confirmed_display = 'En attente de confirmation';

        $dto = Admin_Results_Match_DTO::from_match( $row_pre_resolved );
        $this->assertSame( 'En attente de confirmation', $dto->confirmed_display );

        // If not pre-resolved on row, it remains empty so Admin layer can supply localized label.
        $row_unresolved            = new stdClass();
        $row_unresolved->id        = 2;
        $row_unresolved->confirmed = 'P';

        $dto_unresolved = Admin_Results_Match_DTO::from_match( $row_unresolved );
        $this->assertSame( '', $dto_unresolved->confirmed_display );
    }

    /**
     * Test from_match calculates exact overdue values with testable reference time.
     */
    public function test_from_match_calculates_overdue_with_reference_time(): void {
        $row = (object) array(
            'id'   => 99,
            'date' => '2020-01-01 10:00:00',
        );

        // 48 hours threshold means overdue starts at 2020-01-03 10:00:00.
        // Test reference time: 2020-01-04 10:00:00 (exactly 24 hours / 1.0 day overdue).
        $now = new DateTimeImmutable( '2020-01-04 10:00:00' );
        $dto = Admin_Results_Match_DTO::from_match( $row, 48, $now );

        $this->assertSame( '2020-01-03 10:00:00', $dto->result_overdue_date );
        $this->assertSame( 1.0, $dto->overdue_time );
    }

    /**
     * Test from_match handles invalid date or empty threshold in overdue calculation.
     */
    public function test_from_match_handles_invalid_date_or_empty_threshold(): void {
        $row_invalid_date = (object) array(
            'id'   => 98,
            'date' => 'invalid-date-string',
        );
        $dto_invalid      = Admin_Results_Match_DTO::from_match( $row_invalid_date, 48 );
        $this->assertNull( $dto_invalid->result_overdue_date );
        $this->assertNull( $dto_invalid->overdue_time );

        $row_empty_thresh = (object) array(
            'id'   => 97,
            'date' => '2020-01-01 10:00:00',
        );
        $dto_empty_thresh = Admin_Results_Match_DTO::from_match( $row_empty_thresh, 0 );
        $this->assertNull( $dto_empty_thresh->result_overdue_date );
        $this->assertNull( $dto_empty_thresh->overdue_time );

        $dto_empty_str = Admin_Results_Match_DTO::from_match( $row_empty_thresh, '' );
        $this->assertNull( $dto_empty_str->result_overdue_date );
        $this->assertNull( $dto_empty_str->overdue_time );
    }

    /**
     * Test from_match does not overwrite existing overdue fields.
     */
    public function test_from_match_does_not_overwrite_existing_overdue_fields(): void {
        $row = (object) array(
            'id'                  => 99,
            'date'                => '2020-01-01 10:00:00',
            'result_overdue_date' => '2020-01-02 00:00:00',
            'overdue_time'        => 3.5,
        );

        $dto = Admin_Results_Match_DTO::from_match( $row, 48 );

        $this->assertSame( '2020-01-02 00:00:00', $dto->result_overdue_date );
        $this->assertSame( 3.5, $dto->overdue_time );
    }

    /**
     * Test from_match with Fixture domain entity and fixture_title.
     */
    public function test_from_match_with_fixture_entity(): void {
        $hydration = new Fixture_Hydration_DTO(
            id: 200,
            fixture_title: 'Club A vs Club B',
            league_id: 15,
            date: '2026-12-01',
            confirmed: 'P',
        );
        $fixture   = new Fixture( $hydration );

        $dto = Admin_Results_Match_DTO::from_match( $fixture );

        $this->assertSame( 200, $dto->id );
        $this->assertSame( 15, $dto->league_id );
        $this->assertSame( '2026-12-01', $dto->date );
        $this->assertSame( 'Club A vs Club B', $dto->match_title );
        // Confirmed display is not synthesized into English; left for Admin presenter/assembler.
        $this->assertSame( '', $dto->confirmed_display );
        // Un-enriched bare fixture without link has empty link.
        $this->assertSame( '', $dto->link );
    }

    /**
     * Test from_match with bare Fixture entity does not synthesize English placeholders.
     */
    public function test_from_match_with_bare_fixture_without_teams_or_title(): void {
        $hydration = new Fixture_Hydration_DTO(
            id: 205,
            league_id: 10,
            date: '2026-12-02',
        );
        $fixture   = new Fixture( $hydration );

        $dto = Admin_Results_Match_DTO::from_match( $fixture );

        $this->assertSame( 205, $dto->id );
        $this->assertSame( '', $dto->match_title );
        $this->assertSame( '', $dto->confirmed_display );
    }

    /**
     * Test from_match with real Score object on Fixture.
     */
    public function test_from_match_with_real_score_object_on_fixture(): void {
        $hydration = new Fixture_Hydration_DTO(
            id: 201,
            home_points: '6',
            away_points: '4',
        );
        $fixture   = new Fixture( $hydration );

        $score = $fixture->get_result_score();
        $this->assertInstanceOf( Score::class, $score );
        $this->assertSame( '6 - 4', $score->formatted() );

        $dto = Admin_Results_Match_DTO::from_match( $fixture );

        $this->assertSame( '6 - 4', $dto->score );
    }

    /**
     * Test from_match with home and away points on Fixture.
     */
    public function test_from_match_with_home_and_away_points_on_fixture(): void {
        $hydration = new Fixture_Hydration_DTO(
            id: 202,
            home_points: '6',
            away_points: '3',
        );
        $fixture   = new Fixture( $hydration );

        $dto = Admin_Results_Match_DTO::from_match( $fixture );

        $this->assertSame( '6 - 3', $dto->score );
    }

    /**
     * Test decimal points are normalized on Fixture entities.
     */
    public function test_from_match_normalizes_decimal_points_on_fixture(): void {
        $fixtures = array(
            array( '6.00', '3.00', '6 - 3' ),
            array( '3.50', '1.50', '3.5 - 1.5' ),
            array( '0.00', '0.00', '0 - 0' ),
        );

        foreach ( $fixtures as $index => $fixture_data ) {
            $fixture = new Fixture(
                new Fixture_Hydration_DTO(
                    id: 210 + $index,
                    home_points: $fixture_data[0],
                    away_points: $fixture_data[1],
                )
            );

            $dto = Admin_Results_Match_DTO::from_match( $fixture );

            $this->assertSame( $fixture_data[2], $dto->score );
        }
    }

    /**
     * Test from_match with home and away points on query row.
     */
    public function test_from_match_with_points_on_query_row(): void {
        $row              = new stdClass();
        $row->id          = 203;
        $row->home_points = 4;
        $row->away_points = 2;

        $dto = Admin_Results_Match_DTO::from_match( $row );

        $this->assertSame( '4 - 2', $dto->score );
    }

    /**
     * Test decimal points and redundant zeros normalization on query row.
     */
    public function test_from_match_normalizes_decimal_points_on_query_row(): void {
        $row1              = new stdClass();
        $row1->id          = 301;
        $row1->home_points = '6.00';
        $row1->away_points = '3.00';
        $dto1              = Admin_Results_Match_DTO::from_match( $row1 );
        $this->assertSame( '6 - 3', $dto1->score );

        $row2              = new stdClass();
        $row2->id          = 302;
        $row2->home_points = '3.50';
        $row2->away_points = '1.50';
        $dto2              = Admin_Results_Match_DTO::from_match( $row2 );
        $this->assertSame( '3.5 - 1.5', $dto2->score );

        $row3              = new stdClass();
        $row3->id          = 303;
        $row3->home_points = '0.00';
        $row3->away_points = '0.00';
        $dto3              = Admin_Results_Match_DTO::from_match( $row3 );
        $this->assertSame( '0 - 0', $dto3->score );
    }

    /**
     * Test pre-formatted score strings normalization.
     */
    public function test_from_match_normalizes_preformatted_score_string(): void {
        $row1        = new stdClass();
        $row1->id    = 304;
        $row1->score = '6.0 - 2.0';
        $dto1        = Admin_Results_Match_DTO::from_match( $row1 );
        $this->assertSame( '6 - 2', $dto1->score );

        $row2        = new stdClass();
        $row2->id    = 305;
        $row2->score = '0.00 - 0.00';
        $dto2        = Admin_Results_Match_DTO::from_match( $row2 );
        $this->assertSame( '0 - 0', $dto2->score );

        $row3        = new stdClass();
        $row3->id    = 306;
        $row3->score = '3.50 - 1.50';
        $dto3        = Admin_Results_Match_DTO::from_match( $row3 );
        $this->assertSame( '3.5 - 1.5', $dto3->score );

        // Tennis set scores and walkovers preserved as-is.
        $row4        = new stdClass();
        $row4->id    = 307;
        $row4->score = '6-4, 3-6, 10-8';
        $dto4        = Admin_Results_Match_DTO::from_match( $row4 );
        $this->assertSame( '6-4, 3-6, 10-8', $dto4->score );

        $row5        = new stdClass();
        $row5->id    = 308;
        $row5->score = 'W/O (home)';
        $dto5        = Admin_Results_Match_DTO::from_match( $row5 );
        $this->assertSame( 'W/O (home)', $dto5->score );

        $row6        = new stdClass();
        $row6->id    = 309;
        $row6->score = '6-4, 2-1 ret';
        $dto6        = Admin_Results_Match_DTO::from_match( $row6 );
        $this->assertSame( '6-4, 2-1 ret', $dto6->score );

        $standalone_scores = array(
            array( 310, '6.00', '6' ),
            array( 311, '0.00', '0' ),
            array( 312, '0', '0' ),
            array( 313, '3.50', '3.5' ),
        );
        foreach ( $standalone_scores as $score_data ) {
            $row        = new stdClass();
            $row->id    = $score_data[0];
            $row->score = $score_data[1];
            $dto        = Admin_Results_Match_DTO::from_match( $row );

            $this->assertSame( $score_data[2], $dto->score );
        }
    }

    /**
     * Test format_point_value directly.
     */
    public function test_format_point_value(): void {
        $this->assertSame( '', Admin_Results_Match_DTO::format_point_value( null ) );
        $this->assertSame( '', Admin_Results_Match_DTO::format_point_value( '' ) );
        $this->assertSame( '0', Admin_Results_Match_DTO::format_point_value( 0 ) );
        $this->assertSame( '0', Admin_Results_Match_DTO::format_point_value( 0.0 ) );
        $this->assertSame( Score::format_point( 6.0 ), Admin_Results_Match_DTO::format_point_value( 6.0 ) );
        $this->assertSame( Score::format_point( 3.5 ), Admin_Results_Match_DTO::format_point_value( 3.5 ) );
        $this->assertSame( '0', Admin_Results_Match_DTO::format_point_value( '0.00' ) );
        $this->assertSame( '0', Admin_Results_Match_DTO::format_point_value( '-0.00' ) );
        $this->assertSame( '0', Admin_Results_Match_DTO::format_point_value( '-0' ) );
        $this->assertSame( '6', Admin_Results_Match_DTO::format_point_value( 6 ) );
        $this->assertSame( '6', Admin_Results_Match_DTO::format_point_value( 6.0 ) );
        $this->assertSame( '6', Admin_Results_Match_DTO::format_point_value( '6.00' ) );
        $this->assertSame( '3.5', Admin_Results_Match_DTO::format_point_value( 3.5 ) );
        $this->assertSame( '3.5', Admin_Results_Match_DTO::format_point_value( '3.50' ) );
        $this->assertSame( '1.25', Admin_Results_Match_DTO::format_point_value( '1.250' ) );
        $this->assertSame( '1.2345678901', Admin_Results_Match_DTO::format_point_value( '1.234567890100' ) );
        $this->assertSame( 'abc', Admin_Results_Match_DTO::format_point_value( 'abc' ) );
    }

    /**
     * Test normalize_score_string directly.
     */
    public function test_normalize_score_string(): void {
        $this->assertSame( '', Admin_Results_Match_DTO::normalize_score_string( '' ) );
        $this->assertSame( '6', Admin_Results_Match_DTO::normalize_score_string( '6.00' ) );
        $this->assertSame( '0', Admin_Results_Match_DTO::normalize_score_string( '0.00' ) );
        $this->assertSame( '0', Admin_Results_Match_DTO::normalize_score_string( '0' ) );
        $this->assertSame( '3.5', Admin_Results_Match_DTO::normalize_score_string( '3.50' ) );
        $this->assertSame( '6 - 3', Admin_Results_Match_DTO::normalize_score_string( '6.00 - 3.00' ) );
        $this->assertSame( '6 - 3', Admin_Results_Match_DTO::normalize_score_string( '6.00-3.00' ) );
        $this->assertSame( '6 - 3', Admin_Results_Match_DTO::normalize_score_string( '6.0 : 3.0' ) );
        $this->assertSame( '3.5 - 1.5', Admin_Results_Match_DTO::normalize_score_string( '3.50 - 1.50' ) );
        $this->assertSame( '4-2', Admin_Results_Match_DTO::normalize_score_string( '4-2' ) );
        $this->assertSame( '6-4, 3-6', Admin_Results_Match_DTO::normalize_score_string( '6-4, 3-6' ) );
        $this->assertSame( 'W/O', Admin_Results_Match_DTO::normalize_score_string( 'W/O' ) );
        $this->assertSame( '6 - 3', Admin_Results_Match_DTO::normalize_score_string( '6.0-3' ) );
        $this->assertSame( '6 - 3', Admin_Results_Match_DTO::normalize_score_string( '6-3.0' ) );
        $this->assertSame( '  4-2 ', Admin_Results_Match_DTO::normalize_score_string( '  4-2 ' ) );
        $this->assertSame( '6 - 3', Admin_Results_Match_DTO::normalize_score_string( ' 6.00 - 3.00 ' ) );
        $this->assertSame( '', Admin_Results_Match_DTO::normalize_score_string( '   ' ) );
    }

    /**
     * Test fixture points are used when a negative point value prevents a Score from being created.
     */
    public function test_from_match_with_fixture_points_when_result_score_is_unavailable(): void {
        $fixture = new Fixture(
            new Fixture_Hydration_DTO(
                id: 401,
                home_points: '-2.00',
                away_points: '3',
            ),
        );

        $this->assertNull( $fixture->get_result_score() );

        $dto = Admin_Results_Match_DTO::from_match( $fixture );

        $this->assertSame( '-2 - 3', $dto->score );
    }

    /**
     * Test fixture league-name candidate ordering and empty-value fallbacks.
     */
    public function test_from_fixture_resolves_league_name_candidates_in_order(): void {
        $get_name_league = new class() {
            public string $name  = 'Property League';
            public string $title = 'Title League';

            public function get_name(): string {
                return 'Method League';
            }
        };
        $empty_get_name_league = new class() {
            public string $name  = 'Name Fallback League';
            public string $title = 'Title League';

            public function get_name(): string {
                return '';
            }
        };

        $cases = array(
            array( $get_name_league, 'Method League' ),
            array( $empty_get_name_league, 'Name Fallback League' ),
            array( (object) array( 'name' => 'Name League', 'title' => 'Title League' ), 'Name League' ),
            array( (object) array( 'name' => '', 'title' => 'Title Fallback League' ), 'Title Fallback League' ),
            array( (object) array( 'name' => '', 'title' => '' ), null ),
        );

        foreach ( $cases as $index => $case ) {
            [ $league, $expected_name ] = $case;
            $fixture = new Fixture( new Fixture_Hydration_DTO( id: 402 + $index ) );
            $fixture->set_league( $league );

            $dto = Admin_Results_Match_DTO::from_match( $fixture );

            $this->assertSame( $expected_name, $dto->league_name );
        }
    }

    /**
     * Test query-row league ID and name fall back to a league object.
     */
    public function test_from_match_row_resolves_league_fallbacks(): void {
        $row = (object) array(
            'league_id'   => 'not-numeric',
            'league_name' => '',
            'league_title' => '',
            'league'      => (object) array(
                'id'   => '21',
                'name' => 'Object League',
            ),
        );

        $dto = Admin_Results_Match_DTO::from_match( $row );

        $this->assertSame( 21, $dto->league_id );
        $this->assertSame( 'Object League', $dto->league_name );

        $non_object_league_row = (object) array(
            'league_id'    => 'invalid',
            'league_name'  => '',
            'league_title' => '',
            'league'       => 'Not a league object',
        );
        $non_object_dto       = Admin_Results_Match_DTO::from_match( $non_object_league_row );

        $this->assertNull( $non_object_dto->league_id );
        $this->assertNull( $non_object_dto->league_name );
        $this->assertNull( $non_object_dto->league );
    }

    /**
     * Test zero points and preservation/computation of partial overdue values.
     */
    public function test_from_match_preserves_zero_points_and_partial_overdue_values(): void {
        $now = new DateTimeImmutable( '2020-01-04 10:00:00' );
        $zero_points_row = (object) array(
            'home_points' => 0,
            'away_points' => '0',
        );
        $zero_points_dto = Admin_Results_Match_DTO::from_match( $zero_points_row );
        $this->assertSame( '0 - 0', $zero_points_dto->score );

        $existing_date_row = (object) array(
            'date'                => '2020-01-01 10:00:00',
            'result_overdue_date' => '2020-01-02 00:00:00',
        );
        $existing_date_dto = Admin_Results_Match_DTO::from_match( $existing_date_row, 48, $now );
        $this->assertSame( '2020-01-02 00:00:00', $existing_date_dto->result_overdue_date );
        $this->assertSame( 1.0, $existing_date_dto->overdue_time );

        $existing_time_row = (object) array(
            'date'         => '2020-01-01 10:00:00',
            'overdue_time' => 7.5,
        );
        $existing_time_dto = Admin_Results_Match_DTO::from_match( $existing_time_row, 48, $now );
        $this->assertSame( '2020-01-03 10:00:00', $existing_time_dto->result_overdue_date );
        $this->assertSame( 7.5, $existing_time_dto->overdue_time );

        foreach ( array( 'abc', -5 ) as $result_pending ) {
            $invalid_threshold_dto = Admin_Results_Match_DTO::from_match(
                (object) array( 'date' => '2020-01-01 10:00:00' ),
                $result_pending,
                $now,
            );
            $this->assertNull( $invalid_threshold_dto->result_overdue_date );
            $this->assertNull( $invalid_threshold_dto->overdue_time );
        }
    }

    /**
     * Test the threshold is not cast when overdue is complete or the date is missing, and invalid dates keep partial values.
     */
    public function test_from_match_overdue_short_circuits_without_warnings(): void {
        $warnings = array();
        set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
            static function ( int $errno, string $errstr ) use ( &$warnings ): bool {
                $warnings[] = $errstr;
                return true;
            }
        );

        try {
            $complete = Admin_Results_Match_DTO::from_match(
                (object) array(
                    'date'                => '2020-01-01 10:00:00',
                    'result_overdue_date' => '2020-01-02 00:00:00',
                    'overdue_time'        => 3.5,
                ),
                new stdClass(),
            );
            $no_date  = Admin_Results_Match_DTO::from_match( (object) array( 'id' => 1 ), new stdClass() );
            $partial  = Admin_Results_Match_DTO::from_match(
                (object) array(
                    'date'                => 'invalid-date',
                    'result_overdue_date' => '2020-01-02 00:00:00',
                ),
                48,
            );
        } finally {
            restore_error_handler();
        }

        $this->assertSame( array(), $warnings );
        $this->assertSame( '2020-01-02 00:00:00', $complete->result_overdue_date );
        $this->assertSame( 3.5, $complete->overdue_time );
        $this->assertNull( $no_date->result_overdue_date );
        $this->assertSame( '2020-01-02 00:00:00', $partial->result_overdue_date );
        $this->assertNull( $partial->overdue_time );
    }

    /**
     * Test row fallbacks for league name, title and points.
     */
    public function test_from_match_row_fallbacks(): void {
        $row = (object) array(
            'id'            => 1,
            'league_name'   => '',
            'league_title'  => 'Title League',
            'match_title'   => '',
            'fixture_title' => '',
            'title'         => 'Plain Title',
            'home_points'   => '6.0',
            'away_points'   => 'abc',
        );
        $dto = Admin_Results_Match_DTO::from_match( $row );
        $this->assertSame( 'Title League', $dto->league_name );
        $this->assertSame( 'Plain Title', $dto->match_title );
        $this->assertSame( '6 - abc', $dto->score );

        $row2 = (object) array(
            'fixture_title' => 'Fix',
            'home_points'   => '',
            'away_points'   => '3',
        );
        $dto2 = Admin_Results_Match_DTO::from_match( $row2 );
        $this->assertSame( 'Fix', $dto2->match_title );
        $this->assertSame( '', $dto2->score );
        $this->assertNull( $dto2->id );
        $this->assertNull( $dto2->league_name );
    }
}
