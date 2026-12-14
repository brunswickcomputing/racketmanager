<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters\Fixture;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Presentation\View_Models\Team_Match_Row_View_Model;
use Racketmanager\Tests\Helpers\Creates_Team_Match_Row_Presenter;
use Racketmanager\Tests\Helpers\Fixture_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use ReflectionClass;

/**
 * Fixture_Presenter: formats, last-5 tooltip and team match row delegation.
 */
class Fixture_Presenter_Tooltip_Test extends TestCase {
    use Fixture_Presenter_Test_Helpers;
    use Creates_Team_Match_Row_Presenter;
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $GLOBALS['wp_stubs_is_user_logged_in'] = false;
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    // -----------------------------------------------------------------
    // Formats
    // -----------------------------------------------------------------

    public static function format_provider(): array {
        return [
            'configured'  => [ [ 'date_format' => 'd/m/Y', 'time_format' => 'g:i a' ], 'd/m/Y', 'g:i a' ],
            'missing'     => [ [], 'Y-m-d', 'H:i' ],
            'empty'       => [ [ 'date_format' => '', 'time_format' => '' ], 'Y-m-d', 'H:i' ],
            'non string'  => [ [ 'date_format' => 123, 'time_format' => [ 'H' ] ], 'Y-m-d', 'H:i' ],
            'false value' => [ [ 'date_format' => false, 'time_format' => null ], 'Y-m-d', 'H:i' ],
        ];
    }

    #[DataProvider( 'format_provider' )]
    public function test_date_and_time_formats_fall_back_to_defaults( array $options, string $date, string $time ): void {
        $presenter = $this->make_presenter( options: $options );

        $this->assertSame( $date, $presenter->get_date_format() );
        $this->assertSame( $time, $presenter->get_time_format() );
    }

    // -----------------------------------------------------------------
    // Last-5 tooltip
    // -----------------------------------------------------------------

    public static function empty_match_provider(): array {
        return [
            'null'         => [ null ],
            'empty array'  => [ [] ],
            'empty string' => [ '' ],
            'false'        => [ false ],
        ];
    }

    #[DataProvider( 'empty_match_provider' )]
    public function test_tooltip_is_empty_for_empty_match( mixed $match ): void {
        $this->assertSame( '', $this->make_presenter()->present_last_5_tooltip( $match ) );
    }

    public function test_tooltip_title_shortcut_is_returned_verbatim(): void {
        $presenter = $this->make_presenter();

        $this->assertSame( 'Custom <b>title</b>', $presenter->present_last_5_tooltip( [ 'tooltip_title' => 'Custom <b>title</b>', 'date' => '2026-01-01' ] ) );
        $this->assertSame( 'Object title', $presenter->present_last_5_tooltip( (object) [ 'tooltip_title' => 'Object title', 'home_points' => 3 ] ) );
    }

    public function test_array_result_uses_teams_score_and_formatted_date(): void {
        $match = [
            'home_points' => '6',
            'away_points' => '2.5',
            'teams'       => [ 'home' => [ 'title' => 'Reds' ], 'away' => [ 'name' => 'Blues' ] ],
            'date'        => '2026-03-14 10:00:00',
        ];

        $this->assertSame(
            '6 - 2.5 - Reds - Blues [14/03/2026]',
            $this->make_presenter( options: [ 'date_format' => 'd/m/Y' ] )->present_last_5_tooltip( $match )
        );
    }

    public function test_array_without_points_is_upcoming_with_na_date(): void {
        $match = [ 'teams' => [ 'home' => [ 'title' => 'Reds' ], 'away' => [ 'title' => 'Blues' ] ] ];

        $this->assertSame( 'Next Match: Reds - Blues [N/A]', $this->make_presenter()->present_last_5_tooltip( $match ) );
    }

    public function test_array_title_is_used_as_fixture_label_with_slashes_stripped(): void {
        $match = [ 'home_points' => 1, 'away_points' => 0, 'title' => "O\\'Neil v Smith", 'date' => '0000-00-00 00:00:00' ];

        $this->assertSame( "O'Neil v Smith [N/A]", $this->make_presenter()->present_last_5_tooltip( $match ) );
    }

    public function test_explicit_titles_are_used_when_array_has_no_teams(): void {
        $this->assertSame(
            '1 - 0 - Home Arg - Away Arg [N/A]',
            $this->make_presenter()->present_last_5_tooltip( [ 'home_points' => 1, 'away_points' => 0 ], 'Home Arg', 'Away Arg' )
        );
    }

    public function test_non_array_team_entries_give_empty_names(): void {
        $this->assertSame(
            '1 - 0 -  -  [N/A]',
            $this->make_presenter()->present_last_5_tooltip( [ 'home_points' => 1, 'away_points' => 0, 'teams' => [ 'home' => 'x', 'away' => null ] ] )
        );
    }

    /**
     * Characterization of current behaviour. resolve_team_titles() overwrites explicit titles when a teams
     * array is present, which contradicts its docblock ("Uses explicit titles first"). Suspected existing bug,
     * reported and not fixed in this step.
     */
    public function test_array_teams_overwrite_explicit_titles_characterization(): void {
        $match = [
            'home_points' => 1,
            'away_points' => 0,
            'teams'       => [ 'home' => [ 'title' => 'T1' ], 'away' => [ 'title' => 'T2' ] ],
        ];

        $this->assertSame( '1 - 0 - T1 - T2 [N/A]', $this->make_presenter()->present_last_5_tooltip( $match, 'Explicit H', 'Explicit A' ) );
    }

    public function test_array_partial_explicit_title_is_overwritten_by_teams_characterization(): void {
        $match = [
            'home_points' => 1,
            'away_points' => 0,
            'teams'       => [ 'home' => [ 'title' => 'T1' ], 'away' => [ 'title' => 'T2' ] ],
        ];

        $this->assertSame( '1 - 0 - T1 - T2 [N/A]', $this->make_presenter()->present_last_5_tooltip( $match, 'Explicit H' ) );
    }

    public function test_array_zero_points_without_winner_is_upcoming(): void {
        $match = [ 'home_points' => 0, 'away_points' => 0, 'teams' => [ 'home' => [ 'title' => 'A' ], 'away' => [ 'title' => 'B' ] ] ];

        $this->assertSame( 'Next Match: A - B [N/A]', $this->make_presenter()->present_last_5_tooltip( $match ) );
    }

    public function test_object_explicit_titles_are_honoured_when_only_get_teams_is_present(): void {
        $match = new class() {
            public function get_home_points(): string {
                return '1';
            }
            public function get_away_points(): string {
                return '0';
            }
            public function get_teams(): array {
                return [ 'home' => [ 'title' => 'T1' ], 'away' => [ 'title' => 'T2' ] ];
            }
        };

        $this->assertSame( '1 - 0 - Explicit H - Explicit A [N/A]', $this->make_presenter()->present_last_5_tooltip( $match, 'Explicit H', 'Explicit A' ) );
    }

    /**
     * Characterization of current behaviour: a public teams property overwrites explicit titles, as with arrays.
     * Suspected existing bug, see test_array_teams_overwrite_explicit_titles_characterization().
     */
    public function test_object_teams_property_overwrites_explicit_titles_characterization(): void {
        $match = (object) [
            'home_points' => 1,
            'away_points' => 0,
            'teams'       => [ 'home' => [ 'title' => 'T1' ], 'away' => [ 'title' => 'T2' ] ],
        ];

        $this->assertSame( '1 - 0 - T1 - T2 [N/A]', $this->make_presenter()->present_last_5_tooltip( $match, 'Explicit H', 'Explicit A' ) );
    }

    public function test_object_result_with_legacy_team_names_and_match_date_fallback(): void {
        $match = (object) [
            'home_points'    => 3,
            'away_points'    => 1,
            'home_team_name' => 'Legacy Home',
            'away_team_name' => 'Legacy Away',
            'date'           => '0000-00-00',
            'match_date'     => 'Sat 1 Mar',
        ];

        $this->assertSame( '3 - 1 - Legacy Home - Legacy Away [Sat 1 Mar]', $this->make_presenter()->present_last_5_tooltip( $match ) );
    }

    public function test_object_with_winner_but_zero_points_is_a_result_not_upcoming(): void {
        $match = (object) [
            'home_points' => 0,
            'away_points' => 0,
            'winner_id'   => 7,
            'teams'       => [ 'home' => (object) [ 'title' => 'A' ], 'away' => (object) [ 'name' => 'B' ] ],
        ];

        $this->assertSame( '0 - 0 - A - B [N/A]', $this->make_presenter()->present_last_5_tooltip( $match ) );
    }

    public function test_object_with_zero_points_and_no_winner_is_upcoming(): void {
        $match = (object) [ 'home_points' => 0, 'away_points' => 0, 'home_team_name' => 'A', 'away_team_name' => 'B' ];

        $this->assertSame( 'Next Match: A - B [N/A]', $this->make_presenter()->present_last_5_tooltip( $match ) );
    }

    public function test_object_fixture_title_property_variants(): void {
        $presenter = $this->make_presenter();

        $this->assertSame( 'Title [N/A]', $presenter->present_last_5_tooltip( (object) [ 'home_points' => 2, 'away_points' => 1, 'title' => 'Title' ] ) );
        $this->assertSame( 'Fixture title [N/A]', $presenter->present_last_5_tooltip( (object) [ 'home_points' => 2, 'away_points' => 1, 'fixture_title' => 'Fixture title' ] ) );
    }

    public function test_object_accessors_are_preferred_over_properties(): void {
        $match = new class() {
            public string $home_points = '9';
            public function get_home_points(): string {
                return '4';
            }
            public function get_away_points(): string {
                return '2';
            }
            public function get_date(): string {
                return '2026-05-20';
            }
            public function is_pending(): bool {
                return false;
            }
            public function get_fixture_title(): string {
                return '';
            }
            public function get_teams(): array {
                return [ 'home' => [ 'title' => 'Acc Home' ], 'away' => (object) [ 'title' => 'Acc Away' ] ];
            }
        };

        $this->assertSame( '4 - 2 - Acc Home - Acc Away [20 May 2026]', $this->make_presenter( options: [ 'date_format' => 'j M Y' ] )->present_last_5_tooltip( $match ) );
    }

    public function test_object_pending_accessor_forces_upcoming_and_partial_title_override(): void {
        $match = new class() {
            public function is_pending(): bool {
                return true;
            }
            public function get_home_points(): string {
                return '5';
            }
            public function get_away_points(): string {
                return '1';
            }
            public function get_teams(): array {
                return [ 'home' => [ 'name' => 'Team Home' ], 'away' => [ 'name' => 'Team Away' ] ];
            }
        };

        $this->assertSame( 'Next Match: Override - Team Away [N/A]', $this->make_presenter()->present_last_5_tooltip( $match, 'Override' ) );
    }

    public function test_object_get_fixture_title_accessor_is_used(): void {
        $match = new class() {
            public function is_pending(): bool {
                return false;
            }
            public function get_home_points(): string {
                return '2';
            }
            public function get_fixture_title(): string {
                return 'Accessor Title';
            }
        };

        $this->assertSame( 'Accessor Title [N/A]', $this->make_presenter()->present_last_5_tooltip( $match ) );
    }

    public function test_real_fixture_result_resolves_teams_and_formats_date(): void {
        $fixture = Fixture_Test_Factory::create( id: 11, home_team: 1, away_team: 2, fixture_title: '', winner_id: 1, loser_id: 2, home_points: '6', away_points: '3', date: '2026-04-05 14:00:00' );
        $fixture->set_teams(
            [
                'home' => (object) [ 'id' => 1, 'title' => 'Red Team' ],
                'away' => (object) [ 'id' => 2, 'title' => 'Blue Team' ],
            ]
        );

        $this->assertInstanceOf( Fixture::class, $fixture );
        $this->assertSame( '6 - 3 - Red Team - Blue Team [05/04/2026]', $this->make_presenter( options: [ 'date_format' => 'd/m/Y' ] )->present_last_5_tooltip( $fixture ) );
    }

    public function test_real_fixture_with_title_uses_fixture_title_label(): void {
        $fixture = Fixture_Test_Factory::create( id: 13, home_team: 1, away_team: 2, winner_id: 2, loser_id: 1, home_points: '1', away_points: '5', date: '0000-00-00 00:00:00' );

        $this->assertSame( 'Team 1 vs Team 2 [N/A]', $this->make_presenter()->present_last_5_tooltip( $fixture ) );
    }

    public function test_real_pending_fixture_is_upcoming_with_explicit_titles(): void {
        $fixture = Fixture_Test_Factory::create( id: 12, home_team: 1, away_team: 2, date: '2026-09-01 00:00:00' );

        $this->assertTrue( $fixture->is_pending() );
        $this->assertSame( 'Next Match: H - A [2026-09-01]', $this->make_presenter()->present_last_5_tooltip( $fixture, 'H', 'A' ) );
    }

    // -----------------------------------------------------------------
    // Team match row
    // -----------------------------------------------------------------

    public function test_present_team_match_row_without_presenter_throws(): void {
        $this->expectException( LogicException::class );
        $this->expectExceptionMessage( 'Fixture_Presenter requires a Team_Match_Row_Presenter to present team match rows.' );

        $this->make_presenter()->present_team_match_row( Fixture_Test_Factory::create() );
    }

    public function test_present_team_match_row_delegates_existing_view_model_unchanged(): void {
        $row = ( new ReflectionClass( Team_Match_Row_View_Model::class ) )->newInstanceWithoutConstructor();

        $this->assertSame( $row, $this->make_presenter( team_match_row_presenter: $this->create_team_match_row_presenter() )->present_team_match_row( $row ) );
    }

    public function test_present_team_match_row_injects_presenter_date_format(): void {
        $presenter = $this->make_presenter(
            team_match_row_presenter: $this->create_team_match_row_presenter( date_format: 'Y-m-d' ),
            options: [ 'date_format' => 'd/m/Y' ]
        );

        $row = $presenter->present_team_match_row( $this->loaded_fixture(), [ 'show_header' => false ] );

        $this->assertSame( '14/03/2026', $row->formatted_date );
        $this->assertSame( 'Team A', $row->home_name );
        $this->assertSame( 'Team B', $row->away_name );
        $this->assertFalse( $row->show_header );
    }

    public function test_present_team_match_row_keeps_caller_date_format(): void {
        $presenter = $this->make_presenter(
            team_match_row_presenter: $this->create_team_match_row_presenter(),
            options: [ 'date_format' => 'd/m/Y' ]
        );

        $row = $presenter->present_team_match_row( $this->loaded_fixture(), [ 'date_format' => 'j F Y' ] );

        $this->assertSame( '14 March 2026', $row->formatted_date );
    }

    private function loaded_fixture(): \Racketmanager\Presentation\Presenters\Fixture_Presentation_Adapter {
        $fixture = Fixture_Test_Factory::create( id: 21, link: 'https://example.test/match/21/', home_team: 1, away_team: 2, date: '2026-03-14 10:00:00' );
        $fixture->set_teams(
            [
                'home' => (object) [ 'id' => 1, 'title' => 'Team A', 'club' => (object) [ 'id' => 10 ] ],
                'away' => (object) [ 'id' => 2, 'title' => 'Team B', 'club' => (object) [ 'id' => 20 ] ],
            ]
        );
        $adapter        = new \Racketmanager\Presentation\Presenters\Fixture_Presentation_Adapter( $fixture, (object) [ 'id' => 5, 'title' => 'Division 1' ], null, null, null, null, link: (string) $fixture->get_link() );
        $adapter->teams = $fixture->teams;
        return $adapter;
    }
}
