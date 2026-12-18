<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Common;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Club\Club_Role_Lookup;
use Racketmanager\Application\Common\Age_Limit_Lookup;
use Racketmanager\Application\Common\Competition_Type_Lookup;
use Racketmanager\Application\Common\Entry_Type_Lookup;
use Racketmanager\Application\Common\Event_Grade_Lookup;
use Racketmanager\Application\Common\League_Mode_Lookup;
use Racketmanager\Application\Common\Match_Day_Lookup;
use Racketmanager\Application\Common\Match_Status_Lookup;
use Racketmanager\Application\Common\Match_Type_Lookup;
use Racketmanager\Application\Common\Point_Format_Lookup;
use Racketmanager\Application\Common\Point_Rule_Lookup;
use Racketmanager\Application\Common\Ranking_Type_Lookup;
use Racketmanager\Application\Common\Scoring_Type_Lookup;
use Racketmanager\Application\Common\Sport_Lookup;
use Racketmanager\Application\Common\Standing_Status_Lookup;
use Racketmanager\Application\Common\Standings_Display_Option_Lookup;

require_once dirname( __DIR__, 3 ) . '/wp-stubs.php';

/**
 * Unit tests for canonical values of application lookup classes.
 */
final class Application_Lookup_Canonical_Values_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        unset( $GLOBALS['wp_stubs_added_filters']['racketmanager_modes'] );
        unset( $GLOBALS['wp_stubs_added_filters']['racketmanager_point_formats'] );
        unset( $GLOBALS['wp_stubs_added_filters']['racketmanager_sports'] );
        parent::tearDown();
    }

    public function test_match_day_canonical_values(): void {
        $expected = [
            '0' => 'Monday',
            '1' => 'Tuesday',
            '2' => 'Wednesday',
            '3' => 'Thursday',
            '4' => 'Friday',
            '5' => 'Saturday',
            '6' => 'Sunday',
        ];
        $this->assertSame( $expected, Match_Day_Lookup::all() );

        foreach ( [ '0' => 'Monday', '1' => 'Tuesday', '2' => 'Wednesday', '3' => 'Thursday', '4' => 'Friday', '5' => 'Saturday', '6' => 'Sunday', '7' => 'Unknown', '-1' => 'Unknown' ] as $day => $expected_label ) {
            $this->assertSame( $expected_label, Match_Day_Lookup::label( $day ) );
        }

        foreach ( [ 'Monday' => 0, 'Tuesday' => 1, 'Wednesday' => 2, 'Thursday' => 3, 'Friday' => 4, 'Saturday' => 5, 'Sunday' => 6, 'Unknown' => 0, '' => 0 ] as $day_name => $expected_num ) {
            $this->assertSame( $expected_num, Match_Day_Lookup::number( $day_name ) );
        }
    }

    public function test_club_role_canonical_values(): void {
        $expected_roles = [
            '1' => (object) [ 'desc' => 'Match secretary', 'limit' => 1 ],
            '2' => (object) [ 'desc' => 'Coach', 'limit' => null ],
            '3' => (object) [ 'desc' => 'Treasurer', 'limit' => 1 ],
        ];
        $new_roles = Club_Role_Lookup::roles();
        $this->assertEquals( $expected_roles, $new_roles );

        $this->assertEquals( (object) [ 'desc' => 'Match secretary', 'limit' => 1 ], Club_Role_Lookup::role( '1' ) );
        $this->assertEquals( (object) [ 'desc' => 'Coach', 'limit' => null ], Club_Role_Lookup::role( '2' ) );
        $this->assertEquals( (object) [ 'desc' => 'Treasurer', 'limit' => 1 ], Club_Role_Lookup::role( '3' ) );
        $this->assertFalse( Club_Role_Lookup::role( 'invalid' ) );
        $this->assertFalse( Club_Role_Lookup::role( null ) );

        $this->assertSame( 1, Club_Role_Lookup::ref( 'Match secretary' ) );
        $this->assertSame( 2, Club_Role_Lookup::ref( 'Coach' ) );
        $this->assertSame( 3, Club_Role_Lookup::ref( 'Treasurer' ) );
        $this->assertSame( 3, Club_Role_Lookup::ref( 'Nonexistent' ) );
    }

    public function test_competition_type_canonical_values(): void {
        $expected = [
            'cup'        => 'cup',
            'league'     => 'league',
            'tournament' => 'tournament',
        ];
        $this->assertSame( $expected, Competition_Type_Lookup::all() );

        $this->assertSame( 'cup', Competition_Type_Lookup::label( 'cup' ) );
        $this->assertSame( 'league', Competition_Type_Lookup::label( 'league' ) );
        $this->assertSame( 'tournament', Competition_Type_Lookup::label( 'tournament' ) );
        $this->assertFalse( Competition_Type_Lookup::label( 'invalid' ) );
        $this->assertFalse( Competition_Type_Lookup::label( null ) );
    }

    public function test_league_mode_canonical_values(): void {
        $expected = [
            'default'      => 'Default',
            'championship' => 'Championship',
        ];
        $this->assertSame( $expected, ( new League_Mode_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->all() );
        $this->assertSame( 'Default', ( new League_Mode_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( 'default' ) );
        $this->assertSame( 'Championship', ( new League_Mode_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( 'championship' ) );
        $this->assertFalse( ( new League_Mode_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( 'unknown' ) );
    }

    public function test_entry_type_canonical_values(): void {
        $expected = [
            'team'   => 'Team',
            'player' => 'Player',
        ];
        $this->assertSame( $expected, Entry_Type_Lookup::all() );
        $this->assertSame( 'Team', Entry_Type_Lookup::label( 'team' ) );
        $this->assertSame( 'Player', Entry_Type_Lookup::label( 'player' ) );
        $this->assertFalse( Entry_Type_Lookup::label( 'unknown' ) );
    }

    public function test_scoring_type_canonical_values(): void {
        $expected = [
            'F4'  => 'Fast 4',
            'FM'  => 'Fast 4 with match tie break',
            'PR'  => 'Pro',
            'TB'  => 'Tie break',
            'TBM' => 'Tie break with match tie break in final',
            'TM'  => 'Tie break with match tie break',
            'TP'  => 'Tie break with tie break playoff',
            'MP'  => 'Tie break with match tie break playoff',
            'MPL' => 'Tie break with match tie break playoff in 2nd Leg',
            'MTB' => 'Match tie break',
        ];
        $this->assertSame( $expected, Scoring_Type_Lookup::all() );
        $this->assertSame( 'Tie break', Scoring_Type_Lookup::label( 'TB' ) );
        $this->assertSame( 'Fast 4', Scoring_Type_Lookup::label( 'F4' ) );
        $this->assertSame( 'Unknown', Scoring_Type_Lookup::label( 'invalid' ) );
    }

    public function test_point_rule_canonical_values(): void {
        $expected = [
            'manual'                => 'Update Standings Manually',
            'one'                   => 'One-Point-Rule',
            'two'                   => 'Two-Point-Rule',
            'three'                 => 'Three-Point-Rule',
            'score'                 => 'Score',
            'user'                  => 'User defined',
            'tennis'                => 'Tennis',
            'tennisNoPenalty'       => 'Tennis No Penalty',
            'tennisSummer'          => 'Tennis Summer',
            'tennisSummerNoPenalty' => 'Tennis Summer No Penalty',
            'tennisRubber'          => 'Tennis Rubber',
        ];
        asort( $expected );

        $this->assertSame( $expected, Point_Rule_Lookup::all() );
        $this->assertSame( 'Tennis', Point_Rule_Lookup::label( 'tennis' ) );
        $this->assertFalse( Point_Rule_Lookup::label( 'invalid' ) );
    }

    public function test_point_format_canonical_values(): void {
        $expected = [
            '%s:%s'       => '%s:%s',
            '%s'          => '%s',
            '%d:%d'       => '%d:%d',
            '%d - %d'     => '%d - %d',
            '%d'          => '%d',
            '%.1f:%.1f'   => '%f:%f',
            '%.1f - %.1f' => '%f - %f',
            '%.1f'        => '%f',
        ];
        $this->assertSame( $expected, ( new Point_Format_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->all() );
    }

    public function test_match_status_canonical_values(): void {
        $expected = [
            '0' => 'Complete',
            '1' => 'Not played',
            '2' => 'Retired',
            '3' => 'Not played',
            '5' => 'Rescheduled',
            '6' => 'Abandoned',
            '7' => 'Withdrawn',
            '8' => 'Cancelled',
            '9' => 'Invalid',
        ];
        $this->assertSame( $expected, Match_Status_Lookup::all() );
        $this->assertSame( 'Complete', Match_Status_Lookup::label( 0 ) );
        $this->assertSame( 'Complete', Match_Status_Lookup::label( '0' ) );
        $this->assertSame( 'Unknown', Match_Status_Lookup::label( 99 ) );
        $this->assertSame( 'Unknown', Match_Status_Lookup::label( null ) );

        $this->assertSame( 0, Match_Status_Lookup::code( 'Complete' ) );
        $this->assertSame( 9, Match_Status_Lookup::code( 'Invalid' ) );
        $this->assertSame( 0, Match_Status_Lookup::code( 'unknown_status' ) );
        $this->assertSame( 0, Match_Status_Lookup::code( null ) );
    }

    public function test_match_type_canonical_values(): void {
        $expected = [
            'S' => 'Singles',
            'D' => 'Doubles',
        ];
        $this->assertSame( $expected, Match_Type_Lookup::all() );
        $this->assertSame( 'Singles', Match_Type_Lookup::label( 'S' ) );
        $this->assertSame( 'Doubles', Match_Type_Lookup::label( 'D' ) );
        $this->assertFalse( Match_Type_Lookup::label( 'invalid' ) );

        $this->assertSame( 'S', Match_Type_Lookup::key( 'Singles' ) );
        $this->assertSame( 'D', Match_Type_Lookup::key( 'Doubles' ) );
        $this->assertFalse( Match_Type_Lookup::key( 'invalid' ) );
    }

    public function test_event_grade_canonical_values(): void {
        $expected = [
            '1' => 'National',
            '2' => 'National',
            '3' => 'Regional',
            '4' => 'County',
            '5' => 'Local',
            '6' => 'Match plays',
            '7' => 'Internal',
            'U' => 'Ungraded',
        ];
        $this->assertSame( $expected, Event_Grade_Lookup::all() );
        $this->assertSame( 'National', Event_Grade_Lookup::label( '1' ) );
        $this->assertSame( 'Ungraded', Event_Grade_Lookup::label( 'U' ) );
        $this->assertSame( 'Unknown', Event_Grade_Lookup::label( 'invalid' ) );
    }

    public function test_age_limit_canonical_values(): void {
        $this->assertSame( [ 'open' => 'Open' ], Age_Limit_Lookup::for_range( 'open' ) );
        $this->assertCount( 9, Age_Limit_Lookup::for_range( 'junior' ) );
        $this->assertCount( 12, Age_Limit_Lookup::for_range( 'senior' ) );
        $this->assertSame( [], Age_Limit_Lookup::for_range( 'invalid' ) );
        $this->assertCount( 22, Age_Limit_Lookup::all() );

        $this->assertSame( 'Open', Age_Limit_Lookup::label( 'open' ) );
        $this->assertSame( 'Under 8', Age_Limit_Lookup::label( '8' ) );
        $this->assertSame( 'Over 40', Age_Limit_Lookup::label( '40' ) );
        $this->assertSame( 'Open', Age_Limit_Lookup::label( 'invalid' ) );
        $this->assertSame( 'Open', Age_Limit_Lookup::label( null ) );
    }

    public function test_standing_status_canonical_values(): void {
        $expected = [
            'C'  => 'Champions',
            'P1' => 'Promoted in first place',
            'P2' => 'Promoted in second place',
            'P3' => 'Promoted in third place',
            'P4' => 'Promoted in fourth place',
            'W1' => 'League winners but league locked',
            'W2' => 'Second place but league locked',
            'W3' => 'Third place but league locked',
            'RB' => 'Relegated in bottom place',
            'R2' => 'Relegated in second bottom place',
            'RQ' => 'Relegated by request',
            'RT' => 'Relegated as team in division above',
            'BT' => 'Finished bottom but not relegated',
            'NT' => 'New team',
            'W'  => 'Withdrawn',
            '+'  => 'Move up',
            '-'  => 'Move down',
            '='  => 'No movement',
        ];
        $this->assertSame( $expected, Standing_Status_Lookup::all() );
        $this->assertSame( 'Champions', Standing_Status_Lookup::label( 'C' ) );
        $this->assertSame( 'Unknown', Standing_Status_Lookup::label( 'invalid' ) );
        $this->assertSame( 'Unknown', Standing_Status_Lookup::label( null ) );
    }

    public function test_ranking_type_canonical_values(): void {
        $expected = [
            'auto'   => 'Automatic',
            'manual' => 'Manual',
        ];
        $this->assertSame( $expected, Ranking_Type_Lookup::all() );
        $this->assertSame( 'Automatic', Ranking_Type_Lookup::label( 'auto' ) );
        $this->assertSame( 'Manual', Ranking_Type_Lookup::label( 'manual' ) );
        $this->assertFalse( Ranking_Type_Lookup::label( 'invalid' ) );
        $this->assertFalse( Ranking_Type_Lookup::label( null ) );
    }

    public function test_standings_display_option_canonical_values(): void {
        $expected = [
            'status'     => 'Team Status',
            'pld'        => 'Played Games',
            'won'        => 'Won Games',
            'tie'        => 'Tie Games',
            'lost'       => 'Lost Games',
            'winPercent' => 'Win Percentage',
            'last5'      => 'Last 5 Matches',
            'sets'       => 'Sets',
            'games'      => 'Games',
        ];
        $this->assertSame( $expected, Standings_Display_Option_Lookup::all() );
        $this->assertSame( 'Team Status', Standings_Display_Option_Lookup::label( 'status' ) );
        $this->assertFalse( Standings_Display_Option_Lookup::label( 'invalid' ) );
        $this->assertFalse( Standings_Display_Option_Lookup::label( null ) );
    }

    public function test_sport_canonical_values(): void {
        $this->assertSame( [], ( new Sport_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->all() );

        $GLOBALS['wp_stubs_added_filters']['racketmanager_sports'][] = [
            'callback'      => static function ( array $sports ): array {
                $sports['tennis'] = 'Tennis';
                return $sports;
            },
            'accepted_args' => 1,
        ];

        $this->assertSame( [ 'tennis' => 'Tennis' ], ( new Sport_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->all() );
        $this->assertSame( 'Tennis', ( new Sport_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( 'tennis' ) );
        $this->assertFalse( ( new Sport_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( 'invalid' ) );
        $this->assertFalse( ( new Sport_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( null ) );
    }
}
