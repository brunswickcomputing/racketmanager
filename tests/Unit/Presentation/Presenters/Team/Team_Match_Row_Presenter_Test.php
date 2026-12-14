<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters\Team;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Presentation\Presenters\Fixture_Presentation_Adapter;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Presentation\View_Models\Team_Match_Row_View_Model;
use Racketmanager\Presentation\View_Models\Team_Matches_Group_View_Model;
use Racketmanager\Presentation\View_Models\Tournament_Match_Card_View_Model;
use Racketmanager\Tests\Helpers\Creates_Team_Match_Row_Presenter;
use Racketmanager\Tests\Helpers\Fixture_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use ReflectionClass;

class Team_Match_Row_Presenter_Test extends TestCase {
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

    private function adapt( Fixture $fixture, bool $can_update = false, bool $member = false, ?array $teams = null ): Fixture_Presentation_Adapter {
        $adapter                         = new Fixture_Presentation_Adapter(
            $fixture,
            (object) [ 'id' => 5, 'title' => 'Division 1' ],
            null,
            null,
            null,
            null,
            link: (string) $fixture->get_link(),
            is_update_allowed: (object) [ 'user_can_update' => $can_update ]
        );
        $adapter->player_in_either_club = $member;
        if ( null !== $teams ) {
            $adapter->teams = $teams;
        }

        return $adapter;
    }

    private function default_teams(): array {
        return [
            'home' => (object) [ 'id' => 1, 'title' => 'Team A', 'club' => (object) [ 'id' => 10 ] ],
            'away' => (object) [ 'id' => 2, 'title' => 'Team B', 'club' => (object) [ 'id' => 20 ] ],
        ];
    }

    private function loaded_fixture( int $id = 501, ?int $winner = null, ?int $loser = null, ?string $home_points = null, ?string $away_points = null, ?int $status = null, bool $can_update = false, bool $member = false, ?array $teams = null ): Fixture_Presentation_Adapter {
        $fixture        = Fixture_Test_Factory::create(
            id: $id,
            link: 'https://example.test/match/' . $id . '/',
            home_team: 1,
            away_team: 2,
            winner_id: $winner,
            loser_id: $loser,
            home_points: $home_points,
            away_points: $away_points,
            status: $status,
        );

        return $this->adapt( $fixture, $can_update, $member, $teams ?? $this->default_teams() );
    }

    public function test_raw_fixture_is_rejected_because_assembly_happens_upstream(): void {
        $this->expectException( InvalidArgumentException::class );

        $this->create_team_match_row_presenter()->present( Fixture_Test_Factory::create( id: 502, home_team: 1, away_team: 2, league_id: 5 ) );
    }

    public function test_fixture_without_resolved_teams_reports_unknown_not_a_fatal(): void {
        $fixture = Fixture_Test_Factory::create( id: 503, home_team: 1, away_team: 2 );

        $row = $this->create_team_match_row_presenter()->present( $this->adapt( $fixture, teams: [] ) );

        $this->assertSame( 'Unknown', $row->home_name );
        $this->assertSame( 'Unknown', $row->away_name );
    }

    public function test_update_link_is_built_only_when_permission_allows(): void {
        $allowed = $this->create_team_match_row_presenter()->present( $this->loaded_fixture( can_update: true ) );
        $denied  = $this->create_team_match_row_presenter()->present( $this->loaded_fixture() );
        $skipped = $this->create_team_match_row_presenter()->present( $this->loaded_fixture( can_update: true ), [ 'allow_user_update' => false ] );

        $this->assertTrue( $allowed->user_can_update );
        $this->assertSame( 'https://example.test/match/501/result/', $allowed->update_link );
        $this->assertFalse( $denied->user_can_update );
        $this->assertNull( $denied->update_link );
        $this->assertFalse( $skipped->user_can_update );
        $this->assertNull( $skipped->update_link );
    }

    public function test_final_round_keys_are_translated_and_unknown_rounds_are_preserved(): void {
        $presenter = $this->create_team_match_row_presenter();

        $final = $presenter->present( $this->adapt( Fixture_Test_Factory::create( final: 'final' ), teams: [] ) );
        $semi  = $presenter->present( $this->adapt( Fixture_Test_Factory::create( final: 'semi' ), teams: [] ) );
        $round = $presenter->present( $this->adapt( Fixture_Test_Factory::create( final: 'round-8' ), teams: [] ) );

        $this->assertSame( 'Final', $final->final_name );
        $this->assertSame( 'Semi Final', $semi->final_name );
        $this->assertSame( 'Round of 8', $round->final_name );
    }

    public function test_pending_match_uses_not_played_css_class_and_start_time(): void {
        $row = $this->create_team_match_row_presenter()->present( $this->loaded_fixture() );

        $this->assertTrue( $row->is_pending );
        $this->assertSame( 'is-not-played', $row->score_class );
        $this->assertSame( '18:00', $row->score_text );
    }

    public function test_pending_match_without_start_time_defaults_to_vs(): void {
        $fixture = Fixture_Test_Factory::create( id: 504, date: '2026-10-12 00:00:00' );

        $row = $this->create_team_match_row_presenter()->present( $this->adapt( $fixture, teams: $this->default_teams() ) );

        $this->assertTrue( $row->is_pending );
        $this->assertSame( 'is-not-played', $row->score_class );
        $this->assertSame( 'vs', $row->score_text );
    }

    public function test_club_highlight_reports_win_loss_and_tie_from_the_club_perspective(): void {
        $presenter = $this->create_team_match_row_presenter();
        $options   = [ 'current_club' => 10 ];

        $win  = $presenter->present( $this->loaded_fixture( 1, 1, 2, '4', '2' ), $options );
        $loss = $presenter->present( $this->loaded_fixture( 2, 2, 1, '1', '5' ), $options );
        $tie  = $presenter->present( $this->loaded_fixture( 3, null, -1, '3', '3' ), $options );

        $this->assertTrue( $win->is_highlighted );
        $this->assertSame( [ 'winner', 'W' ], [ $win->status_class, $win->status_text ] );
        $this->assertSame( [ 'loser', 'L' ], [ $loss->status_class, $loss->status_text ] );
        $this->assertSame( [ 'tie', 'T' ], [ $tie->status_class, $tie->status_text ] );
    }

    public function test_team_highlight_reports_result_for_that_team(): void {
        $presenter = $this->create_team_match_row_presenter();

        $win  = $presenter->present( $this->loaded_fixture( 4, 1, 2, '4', '2' ), [ 'current_team' => 1 ] );
        $loss = $presenter->present( $this->loaded_fixture( 5, 1, 2, '4', '2' ), [ 'current_team' => 2 ] );
        $none = $presenter->present( $this->loaded_fixture( 6, 1, 2, '4', '2' ), [ 'current_team' => 99 ] );

        $this->assertSame( 'W', $win->status_text );
        $this->assertSame( 'L', $loss->status_text );
        $this->assertFalse( $none->is_highlighted );
        $this->assertNull( $none->status_text );
    }

    public function test_non_zero_status_shows_status_message(): void {
        $row = $this->create_team_match_row_presenter()->present( $this->loaded_fixture( 7, 1, 2, '4', '2', 3 ) );

        $this->assertNotEmpty( $row->status_message );
        $plain = $this->create_team_match_row_presenter()->present( $this->loaded_fixture( 8, 1, 2, '4', '2', 0 ) );
        $this->assertNull( $plain->status_message );
    }

    public function test_points_are_formatted_without_trailing_zeros(): void {
        $presenter = $this->create_team_match_row_presenter();

        $whole = $presenter->present( $this->loaded_fixture( 11, 1, 2, '5.000000', '1.000000' ) );
        $half  = $presenter->present( $this->loaded_fixture( 12, 1, 2, '2.500000', '3.500000' ) );
        $zero  = $presenter->present( $this->loaded_fixture( 13, 2, 1, '0.000000', '6.000000' ) );

        $this->assertSame( [ '5', '1' ], [ $whole->home_points, $whole->away_points ] );
        $this->assertSame( [ '2.5', '3.5' ], [ $half->home_points, $half->away_points ] );
        $this->assertSame( [ '0', '6' ], [ $zero->home_points, $zero->away_points ] );
        $this->assertFalse( $zero->is_pending );
    }

    public function test_withdrawn_team_title_uses_team_name(): void {
        $fixture = $this->loaded_fixture(
            9,
            teams: [
                'home' => (object) [ 'id' => 1, 'title' => 'Team A', 'club' => (object) [ 'id' => 10 ], 'is_withdrawn' => true ],
                'away' => (object) [ 'id' => 2, 'title' => 'Team B', 'club' => (object) [ 'id' => 20 ] ],
            ]
        );

        $row = $this->create_team_match_row_presenter()->present( $fixture );

        $this->assertTrue( $row->home_is_withdrawn );
        $this->assertSame( 'Team A has withdrawn', $row->home_withdrawn_title );
        $this->assertFalse( $row->away_is_withdrawn );
        $this->assertNull( $row->away_withdrawn_title );
    }

    public function test_membership_flag_drives_selection_unless_highlighted_or_overridden(): void {
        $presenter = $this->create_team_match_row_presenter();
        $member    = $this->loaded_fixture( member: true );

        $this->assertTrue( $presenter->present( $member )->is_selected );
        $this->assertFalse( $presenter->present( $member, [ 'current_club' => 10 ] )->is_selected );
        $this->assertFalse( $presenter->present( $member, [ 'is_selected' => false ] )->is_selected );
        $this->assertTrue( $presenter->present( $this->loaded_fixture(), [ 'is_selected' => true ] )->is_selected );
    }

    public function test_non_member_is_never_selected(): void {
        $this->assertFalse( $this->create_team_match_row_presenter()->present( $this->loaded_fixture() )->is_selected );
    }

    public function test_presents_from_fixture_presentation_row(): void {
        $fixture = Fixture_Test_Factory::create( id: 601, home_team: 1, away_team: 2, link: 'https://example.test/match/601/' );
        $row     = new \Racketmanager\Application\Fixture\DTO\Fixture_Presentation_Row(
            $fixture,
            (object) [ 'id' => 5, 'title' => 'Division 1' ],
            null,
            null,
            null,
            null,
            'https://example.test/match/601/',
            (object) [ 'user_can_update' => true ],
            array(),
            true
        );

        $vm = $this->create_team_match_row_presenter()->present( $row );

        $this->assertTrue( $vm->is_selected );
        $this->assertTrue( $vm->user_can_update );
        $this->assertSame( 'https://example.test/match/601/result/', $vm->update_link );
    }

    public function test_group_header_formats_date_keys_and_match_days(): void {
        $presenter = $this->create_team_match_row_presenter( date_format: 'j F Y' );

        $by_date   = $presenter->present_group( '2026-06-01', [ $this->loaded_fixture() ] );
        $match_day = $presenter->present_group( 3, [ $this->loaded_fixture() ], null, [ 'matches_key' => 'match_day' ] );
        $league    = $presenter->present_group( 'Division 1', [ $this->loaded_fixture() ], null, [ 'matches_key' => 'league' ] );
        $explicit  = $presenter->present_group( 'x', [ $this->loaded_fixture() ], 'Custom' );

        $this->assertInstanceOf( Team_Matches_Group_View_Model::class, $by_date );
        $this->assertSame( '1 June 2026', $by_date->header );
        $this->assertSame( 'Match Day 3', $match_day->header );
        $this->assertSame( 'Division 1', $league->header );
        $this->assertSame( 'Custom', $explicit->header );
        $this->assertContainsOnlyInstancesOf( Team_Match_Row_View_Model::class, $by_date->matches );
    }

    public function test_group_keeps_tournament_cards_and_existing_rows_unchanged(): void {
        $presenter = $this->create_team_match_row_presenter();
        $card      = ( new ReflectionClass( Tournament_Match_Card_View_Model::class ) )->newInstanceWithoutConstructor();
        $row       = $presenter->present( $this->loaded_fixture( 10 ) );

        $group = $presenter->present_group( '2026-06-01', [ 'card' => $card, 'row' => $row ] );

        $this->assertSame( $card, $group->matches['card'] );
        $this->assertSame( $row, $group->matches['row'] );
    }

    public function test_unsupported_input_fails_loudly(): void {
        $this->expectException( InvalidArgumentException::class );

        $this->create_team_match_row_presenter()->present( (object) [ 'id' => 1 ] );
    }

    public function test_from_row_propagates_membership_flag_to_adapter(): void {
        $row = new \Racketmanager\Application\Fixture\DTO\Fixture_Presentation_Row(
            Fixture_Test_Factory::create( id: 701, home_team: 1, away_team: 2 ),
            (object) [ 'id' => 5, 'title' => 'Division 1' ],
            null,
            null,
            null,
            null,
            '',
            (object) [ 'user_can_update' => false ],
            array(),
            true
        );

        $this->assertTrue( Fixture_Presentation_Adapter::from_row( $row )->player_in_either_club );
    }

    public function test_details_dto_selection_comes_from_presenter_options(): void {
        $dto = new \Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO(
            Fixture_Test_Factory::create( id: 702, home_team: 1, away_team: 2 ),
            $this->createStub( \Racketmanager\Domain\Competition\League::class ),
            $this->createStub( \Racketmanager\Domain\Competition\Event::class ),
            $this->createStub( \Racketmanager\Domain\Competition\Competition::class )
        );
        $presenter = $this->create_team_match_row_presenter();
        $this->assertFalse( $presenter->present( $dto )->is_selected );
        $this->assertTrue( $presenter->present( $dto, [ 'is_selected' => true ] )->is_selected );
    }
}
