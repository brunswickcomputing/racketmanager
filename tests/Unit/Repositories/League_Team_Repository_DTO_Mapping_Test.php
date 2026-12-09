<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\League\League_Player_Entry_DTO;
use Racketmanager\Domain\DTO\League\League_Standings_DTO;
use Racketmanager\Domain\Enums\Team_Profile;
use Racketmanager\Repositories\League_Team_Repository;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;
use wpdb;

class League_Team_Repository_DTO_Mapping_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $GLOBALS['wp_stubs_cache_enabled'] = false;
        $GLOBALS['wp_stubs_cache']         = array();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_player_already_entered_league_returns_null_when_no_row(): void {
        $wpdb = $this->createStub( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->method( 'prepare' )->willReturn( 'SELECT query' );
        $wpdb->method( 'get_row' )->willReturn( null );

        $repo = new League_Team_Repository( $wpdb );

        $result = $repo->player_already_entered_league( 1, 2, 2026 );
        $this->assertNull( $result );
    }

    public function test_player_already_entered_league_returns_typed_dto(): void {
        $row                 = new stdClass();
        $row->team_id        = 100;
        $row->league_team_id = 500;

        $wpdb = $this->createStub( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->method( 'prepare' )->willReturn( 'SELECT query' );
        $wpdb->method( 'get_row' )->willReturn( $row );

        $repo = new League_Team_Repository( $wpdb );

        $result = $repo->player_already_entered_league( 1, 2, 2026 );
        $this->assertInstanceOf( League_Player_Entry_DTO::class, $result );
        $this->assertSame( 100, $result->team_id );
        $this->assertSame( 500, $result->league_team_id );
    }

    public function test_find_league_standings_returns_empty_array_when_no_rows(): void {
        $wpdb         = $this->createMock( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->expects( $this->once() )
            ->method( 'prepare' )
            ->with(
                $this->logicalAnd(
                    $this->stringContains( 'lt.custom' ),
                    $this->stringContains( 'lt.league_id = %d' ),
                    $this->stringContains( 'lt.season = %d' )
                ),
                1,
                2026
            )
            ->willReturn( 'SELECT_PREPARED_QUERY' );
        $wpdb->expects( $this->once() )
            ->method( 'get_results' )
            ->with( 'SELECT_PREPARED_QUERY' )
            ->willReturn( array() );

        $repo   = new League_Team_Repository( $wpdb );
        $result = $repo->find_league_standings( 1, 2026 );

        $this->assertSame( array(), $result );
    }

    public function test_find_league_standings_maps_sql_rows_with_json_custom_to_league_standings_dtos(): void {
        $custom_alpha = array(
            'sets_won'       => 14,
            'sets_allowed'   => 6,
            'games_won'      => 110,
            'games_allowed'  => 75,
            'sets_shared'    => '1',
            'straight_set'   => array( 'won' => 3, 'lost' => 1 ),
            'split_set'      => array( 'won' => 1, 'lost' => 0 ),
            'no_team'        => '0',
            'no_player'      => '0',
            'rubbers_won'    => 8,
            'rubbers_shared' => 2,
            'matches_won'    => 3,
            'matches_shared' => 1,
            'extra_tag'      => 'division_lead',
        );

        $row1                = new stdClass();
        $row1->id            = 10;
        $row1->league_id     = 1;
        $row1->season        = 2026;
        $row1->profile       = 1;
        $row1->points_plus   = '12.0';
        $row1->add_points    = '1.5';
        $row1->done_matches  = 4;
        $row1->won_matches   = 3;
        $row1->lost_matches  = 1;
        $row1->draw_matches  = 0;
        $row1->diff          = 8;
        $row1->rank          = 1;
        $row1->rating        = 7.5;
        $row1->custom        = wp_json_encode( $custom_alpha );
        $row1->status        = 'active';
        $row1->team_id       = 100;
        $row1->team_name     = 'Team Alpha';

        $custom_beta = array(
            'sets_won'      => 10,
            'sets_allowed'  => 10,
            'games_won'     => 85,
            'games_allowed' => 85,
        );

        $row2               = new stdClass();
        $row2->id           = 11;
        $row2->league_id    = 1;
        $row2->season       = 2026;
        $row2->profile      = 1;
        $row2->points_plus  = '9.0';
        $row2->add_points   = '0.0';
        $row2->done_matches = 4;
        $row2->won_matches  = 2;
        $row2->lost_matches = 2;
        $row2->draw_matches = 0;
        $row2->diff         = 2;
        $row2->rank         = 2;
        $row2->rating       = 6.0;
        $row2->custom       = wp_json_encode( $custom_beta );
        $row2->status       = 'active';
        $row2->team_id      = 101;
        $row2->team_name    = 'Team Beta';

        $wpdb         = $this->createMock( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->expects( $this->once() )
            ->method( 'prepare' )
            ->with(
                $this->logicalAnd(
                    $this->stringContains( 'lt.custom' ),
                    $this->stringContains( 'lt.draw_matches' ),
                    $this->stringContains( 'lt.points_plus' ),
                    $this->stringContains( 'lt.add_points' )
                ),
                1,
                2026
            )
            ->willReturn( 'SELECT_PREPARED_QUERY' );
        $wpdb->expects( $this->once() )
            ->method( 'get_results' )
            ->with( 'SELECT_PREPARED_QUERY' )
            ->willReturn( array( $row1, $row2 ) );

        $repo    = new League_Team_Repository( $wpdb );
        $results = $repo->find_league_standings( 1, 2026 );

        $this->assertCount( 2, $results );
        $this->assertContainsOnlyInstancesOf( League_Standings_DTO::class, $results );

        $standing1 = $results[0];
        $this->assertSame( 10, $standing1->id );
        $this->assertSame( 1, $standing1->league_id );
        $this->assertSame( 100, $standing1->team_id );
        $this->assertSame( 'Team Alpha', $standing1->team_name );
        $this->assertSame( 2026, $standing1->season );
        $this->assertSame( 13.5, $standing1->points );
        $this->assertSame( 4, $standing1->done_matches );
        $this->assertSame( 3, $standing1->won_matches );
        $this->assertSame( 1, $standing1->lost_matches );
        $this->assertSame( 0, $standing1->drawn_matches );
        $this->assertSame( 1, $standing1->rank );
        $this->assertSame( 7.5, $standing1->rating );
        $this->assertSame( Team_Profile::ACTIVE, $standing1->profile );
        $this->assertSame( 'active', $standing1->status );

        // Flattened standings properties.
        $this->assertSame( 14, $standing1->sets_won );
        $this->assertSame( 6, $standing1->sets_allowed );
        $this->assertSame( 110, $standing1->games_won );
        $this->assertSame( 75, $standing1->games_allowed );
        $this->assertSame( '1', $standing1->sets_shared );
        $this->assertSame( array( 'won' => 3, 'lost' => 1 ), $standing1->straight_set );
        $this->assertSame( array( 'won' => 1, 'lost' => 0 ), $standing1->split_set );
        $this->assertSame( '0', $standing1->no_team );
        $this->assertSame( '0', $standing1->no_player );
        $this->assertSame( 8, $standing1->rubbers_won );
        $this->assertSame( 2, $standing1->rubbers_shared );
        $this->assertSame( 3, $standing1->matches_won );
        $this->assertSame( 1, $standing1->matches_shared );
        $this->assertSame( $custom_alpha, $standing1->custom );
        $this->assertSame( $custom_alpha, $standing1->additional_info );

        $standing2 = $results[1];
        $this->assertSame( 11, $standing2->id );
        $this->assertSame( 101, $standing2->team_id );
        $this->assertSame( 'Team Beta', $standing2->team_name );
        $this->assertSame( 9.0, $standing2->points );
        $this->assertSame( 2, $standing2->rank );
        $this->assertSame( 10, $standing2->sets_won );
        $this->assertSame( 10, $standing2->sets_allowed );
        $this->assertSame( 85, $standing2->games_won );
        $this->assertSame( 85, $standing2->games_allowed );
        $this->assertNull( $standing2->sets_shared );
        $this->assertNull( $standing2->straight_set );
    }

    public function test_find_league_standings_maps_legacy_serialized_custom_row(): void {
        $custom_legacy = array(
            'sets_won'      => 8,
            'sets_allowed'  => 4,
            'games_won'     => 55,
            'games_allowed' => 40,
        );

        $row               = new stdClass();
        $row->id           = 20;
        $row->league_id    = 2;
        $row->season       = 2024;
        $row->profile      = 2;
        $row->points_plus  = '6.0';
        $row->add_points   = '0.0';
        $row->done_matches = 2;
        $row->won_matches  = 2;
        $row->lost_matches = 0;
        $row->draw_matches = 0;
        $row->diff         = 4;
        $row->rank         = 1;
        $row->rating       = 5.0;
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
        $row->custom       = serialize( $custom_legacy );
        $row->status       = 'active';
        $row->team_id      = 105;
        $row->team_name    = 'Legacy Team';

        $wpdb         = $this->createMock( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->expects( $this->once() )
            ->method( 'prepare' )
            ->with(
                $this->stringContains( 'lt.custom' ),
                2,
                2024
            )
            ->willReturn( 'SELECT_PREPARED_QUERY' );
        $wpdb->expects( $this->once() )
            ->method( 'get_results' )
            ->with( 'SELECT_PREPARED_QUERY' )
            ->willReturn( array( $row ) );

        $repo    = new League_Team_Repository( $wpdb );
        $results = $repo->find_league_standings( 2, 2024 );

        $this->assertCount( 1, $results );
        $standing = $results[0];
        $this->assertSame( Team_Profile::NEW, $standing->profile );
        // Serialized PHP strings are safely rejected without deserialization, returning default stats.
        $this->assertSame( 0, $standing->sets_won );
        $this->assertSame( 0, $standing->sets_allowed );
        $this->assertSame( 0, $standing->games_won );
        $this->assertSame( 0, $standing->games_allowed );
        $this->assertSame( array(), $standing->custom );
    }

    public function test_find_league_standings_returns_cached_results_when_available(): void {
        $GLOBALS['wp_stubs_cache_enabled'] = true;
        $cache_key                         = md5( '1_2026' );

        $cached_row              = new stdClass();
        $cached_row->id          = 50;
        $cached_row->league_id   = 1;
        $cached_row->team_id     = 12;
        $cached_row->team_name   = 'Cached Team';
        $cached_row->season      = 2026;
        $cached_row->points_plus = '10.0';
        $cached_row->add_points  = '0.0';
        $cached_row->rank        = 1;
        $cached_row->profile     = 1;
        $cached_row->status      = 'active';
        $cached_row->custom      = wp_json_encode( array( 'sets_won' => 6 ) );

        $GLOBALS['wp_stubs_cache']['league_standings'][ $cache_key ] = array( $cached_row );

        $wpdb         = $this->createMock( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->expects( $this->once() )
            ->method( 'prepare' )
            ->willReturn( 'SELECT_PREPARED_QUERY' );
        $wpdb->expects( $this->never() )
            ->method( 'get_results' );

        $repo    = new League_Team_Repository( $wpdb );
        $results = $repo->find_league_standings( 1, 2026 );

        $this->assertCount( 1, $results );
        $this->assertSame( 'Cached Team', $results[0]->team_name );
        $this->assertSame( 6, $results[0]->sets_won );
    }
}
