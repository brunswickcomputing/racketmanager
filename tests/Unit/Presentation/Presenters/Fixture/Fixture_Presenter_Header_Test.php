<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters\Fixture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\League_Test_Factory;

/**
 * Header read model branches: permission matrix, competition type and status descriptions.
 */
class Fixture_Presenter_Header_Test extends TestCase {
    use Fixture_Presenter_Test_Helpers;

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_is_user_logged_in'] );
        parent::tearDown();
    }

    private function make_event( bool $home_away ): Event {
        $event = $this->createStub( Event::class );
        $event->method( 'get_season_by_name' )->willReturn( [ 'name' => '2026', 'home_away' => $home_away ] );
        return $event;
    }

    /**
     * @param array<string, mixed> $fixture_overrides
     */
    private function header( array $fixture_overrides, ?object $access, bool $home_away = true, bool $edit_mode = false, bool $is_shortcode = false, array $props = [] ) {
        $fixture = $this->make_fixture( array_merge( [ 'get_id' => 7, 'get_season' => '2026', 'get_date' => '2026-06-01 18:00:00' ], $fixture_overrides ) );
        $dto     = $this->make_app_details_dto( $fixture, array_merge( [ 'event' => $this->make_event( $home_away ), 'is_update_allowed' => $access ], $props ) );
        return $this->make_presenter()->map_to_header_read_model( $dto, $edit_mode, $is_shortcode );
    }

    private static function access( string $type, string $team = '', bool $can_update = true, bool $approval = false ): object {
        return (object) [
            'user_can_update'     => $can_update,
            'match_approval_mode' => $approval,
            'user_type'           => $type,
            'user_team'           => $team,
        ];
    }

    // -------------------------------------------------------------------------
    // Permission matrix
    // -------------------------------------------------------------------------

    /**
     * Expected order: [amend, schedule, switch, reset, show_menu].
     */
    public static function permission_matrix_provider(): array {
        $pending = [ 'is_pending' => true ];
        $result  = [ 'is_pending' => false, 'get_confirmed' => 'P' ];
        $final   = [ 'is_pending' => false, 'get_confirmed' => 'Y' ];
        return [
            'pending admin, season home_away'         => [ $pending, self::access( 'admin' ), true, false, [ true, true, true, false, true ] ],
            'pending admin, season no home_away'      => [ $pending, self::access( 'admin' ), false, false, [ true, true, false, false, true ] ],
            'pending secretary home'                  => [ $pending, self::access( 'matchsecretary', 'home' ), true, false, [ true, true, true, false, true ] ],
            'pending secretary both'                  => [ $pending, self::access( 'matchsecretary', 'both' ), true, false, [ true, true, true, false, true ] ],
            'pending secretary away'                  => [ $pending, self::access( 'matchsecretary', 'away' ), true, false, [ true, false, false, false, true ] ],
            'pending secretary home, no home_away'    => [ $pending, self::access( 'matchsecretary', 'home' ), false, false, [ true, true, false, false, true ] ],
            'pending captain home'                    => [ $pending, self::access( 'captain', 'home' ), true, false, [ true, true, false, false, true ] ],
            'pending captain away'                    => [ $pending, self::access( 'captain', 'away' ), true, false, [ true, false, false, false, true ] ],
            'pending player home'                     => [ $pending, self::access( 'player', 'home' ), true, false, [ true, false, false, false, true ] ],
            'pending cannot update'                   => [ $pending, self::access( 'admin', 'both', false ), true, false, [ false, false, false, false, false ] ],
            'pending admin in edit mode'              => [ $pending, self::access( 'admin' ), true, true, [ false, false, false, false, false ] ],
            'edit mode admin'                         => [ $result, self::access( 'admin' ), true, true, [ false, false, false, true, true ] ],
            'edit mode secretary'                     => [ $result, self::access( 'matchsecretary', 'home' ), true, true, [ false, false, false, false, false ] ],
            'result admin, confirmed'                 => [ $final, self::access( 'admin' ), true, false, [ true, false, false, false, true ] ],
            'result captain, pending confirmation'    => [ $result, self::access( 'captain', 'home' ), true, false, [ true, false, false, false, true ] ],
            'result captain, approval mode'           => [ $result, self::access( 'captain', 'home', true, true ), true, false, [ false, false, false, false, false ] ],
            'result captain, cannot update'           => [ $result, self::access( 'captain', 'home', false ), true, false, [ false, false, false, false, false ] ],
            'result admin, no update privilege'       => [ $final, self::access( 'admin', 'both', false ), true, false, [ true, false, false, false, true ] ],
            'result admin, approval mode'             => [ $final, self::access( 'admin', 'both', true, true ), true, false, [ true, false, false, false, true ] ],
            'result secretary, already confirmed'     => [ $final, self::access( 'matchsecretary', 'home' ), true, false, [ false, false, false, false, false ] ],
            'pending, no access object (defaults)'    => [ $pending, null, true, false, [ false, false, false, false, false ] ],
            'result, no access object (defaults)'     => [ $result, null, true, false, [ false, false, false, false, false ] ],
        ];
    }

    #[DataProvider( 'permission_matrix_provider' )]
    public function test_permission_matrix( array $fixture, ?object $access, bool $home_away, bool $edit_mode, array $expected ): void {
        $model = $this->header( $fixture, $access, $home_away, $edit_mode );

        $this->assertSame(
            $expected,
            [ $model->allow_amend_score, $model->allow_schedule_match, $model->allow_switch_match, $model->allow_reset_fixture_result, $model->show_menu ]
        );
        $this->assertSame( $edit_mode, $model->edit_mode );
        $this->assertSame( (bool) ( $access->user_can_update ?? false ), $model->user_can_update );
        $this->assertSame( (bool) ( $access->match_approval_mode ?? false ), $model->match_approval_mode );
    }

    public static function shortcode_provider(): array {
        return [
            'not shortcode, menu'            => [ false, false, self::access( 'admin' ), true ],
            'shortcode logged in, menu'      => [ true, true, self::access( 'admin' ), true ],
            'shortcode logged out, menu'     => [ true, false, self::access( 'admin' ), false ],
            'shortcode logged in, no menu'   => [ true, true, self::access( 'player', 'home', false ), false ],
        ];
    }

    #[DataProvider( 'shortcode_provider' )]
    public function test_shortcode_menu_requires_login( bool $is_shortcode, bool $logged_in, object $access, bool $expected ): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = $logged_in;
        $model                                 = $this->header( [ 'is_pending' => true ], $access, true, false, $is_shortcode );

        $this->assertSame( $expected, $model->show_menu );
        $this->assertSame( $is_shortcode, $model->is_shortcode );
    }

    public function test_amend_label_and_score_class_follow_pending_state(): void {
        $pending = $this->header( [ 'is_pending' => true ], null );
        $played  = $this->header( [ 'is_pending' => false, 'get_home_points' => '4.5', 'get_away_points' => '1' ], null );

        $this->assertSame( 'Enter result', $pending->amend_score_label );
        $this->assertSame( 'is-not-played', $pending->score_class );
        $this->assertSame( 'Adjust team score', $played->amend_score_label );
        $this->assertSame( '', $played->score_class );
        $this->assertSame( '4.5', $played->home_points );
        $this->assertSame( '1', $played->away_points );
    }

    // -------------------------------------------------------------------------
    // Competition type
    // -------------------------------------------------------------------------

    public static function competition_type_provider(): array {
        return [
            'league competition' => [ Competition_Type::LEAGUE, 'league', '/leagues/', 'Premier' ],
            'cup competition'    => [ Competition_Type::CUP, 'cup', '/cups/', '' ],
        ];
    }

    #[DataProvider( 'competition_type_provider' )]
    public function test_competition_type_drives_urls_and_league_name( Competition_Type $type, string $slug, string $event_prefix, string $league_name ): void {
        $league = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'title', 'Premier' );
        $model = $this->header( [], null, true, false, false, [ 'competition' => Competition_Test_Factory::create( type: $type ), 'league' => $league ] );

        $this->assertStringStartsWith( $event_prefix, $model->event_url );
        $this->assertStringStartsWith( '/' . $slug . '/premier/2026/', $model->league_url );
        $this->assertSame( $league_name, $model->league_name );
    }

    public function test_missing_competition_falls_back_to_league(): void {
        $model = $this->header( [], null );

        $this->assertStringStartsWith( '/leagues/', $model->event_url );
        $this->assertStringStartsWith( '/league/', $model->league_url );
    }

    public function test_map_to_header_read_model_with_domain_dto(): void {
        $fixture = $this->make_fixture( [
            'get_id'     => 99,
            'get_date'   => '2026-06-01 18:00:00',
            'get_season' => '2026',
            'is_pending' => true,
        ] );
        $league = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'title', 'Premier' );
        $event = new Event();
        $event->set_name( 'Summer Open' );
        $competition = Competition_Test_Factory::create();
        $access      = (object) [
            'user_can_update'     => true,
            'match_approval_mode' => false,
            'user_type'           => 'admin',
            'user_team'           => '',
        ];
        $dto = new Fixture_Details_DTO(
            fixture: $fixture,
            league: $league,
            event: $event,
            competition: $competition,
            home_team: $this->make_team_details( 'Home Team' ),
            prev_away_fixture_title: 'Winner M2',
            is_update_allowed: $access,
            link: '/match/99/'
        );

        $model = $this->make_presenter()->map_to_header_read_model( $dto );

        $this->assertSame( 99, $model->id );
        $this->assertSame( 'Home Team', $model->home_team_name );
        $this->assertSame( 'Winner M2', $model->away_team_name );
        $this->assertSame( '/match/99/', $model->match_link );
        $this->assertTrue( $model->allow_amend_score );
        $this->assertTrue( $model->allow_schedule_match );
        $this->assertTrue( $model->show_menu );
        $this->assertTrue( $model->user_can_update );
        $this->assertFalse( $model->match_approval_mode );
        $this->assertSame( '/leagues/summer-open/2026/', $model->event_url );
        $this->assertSame( '/league/premier/2026/', $model->league_url );
    }

    // -------------------------------------------------------------------------
    // Status descriptions
    // -------------------------------------------------------------------------

    public function test_no_status_gives_null_message_and_description(): void {
        $model = $this->header( [ 'get_status' => 0 ], null );

        $this->assertNull( $model->status_message );
        $this->assertNull( $model->status_description );
    }

    public static function walkover_provider(): array {
        return [
            'home winner, away absent' => [ 'home', 'Not played - Away Team did not show' ],
            'away winner, home absent' => [ 'away', 'Not played - Home Team did not show' ],
            'no walkover winner'       => [ null, null ],
        ];
    }

    #[DataProvider( 'walkover_provider' )]
    public function test_walkover_description( ?string $winner, ?string $expected ): void {
        $model = $this->header(
            [ 'get_status' => 1, 'get_walkover' => $winner ],
            null,
            props: [ 'home_team' => $this->make_team_details( 'Home Team' ), 'away_team' => $this->make_team_details( 'Away Team' ) ]
        );

        $this->assertSame( 'Not played', $model->status_message );
        $this->assertSame( $expected, $model->status_description );
    }

    public function test_walkover_without_absent_team_details_has_no_description(): void {
        $model = $this->header( [ 'get_status' => 1, 'get_walkover' => 'home' ], null, props: [ 'home_team' => $this->make_team_details( 'Home Team' ) ] );

        $this->assertNull( $model->status_description );
    }

    public function test_rescheduled_description_uses_original_date(): void {
        $model = $this->header( [ 'get_status' => 5, 'get_date_original' => '2026-05-20 19:30:00' ], null );

        $this->assertSame( 'Rescheduled', $model->status_message );
        $this->assertSame( 'Match rescheduled from 20 May 2026 19:30', $model->status_description );
        $this->assertSame( '20 May 2026 19:30', $model->original_date_formatted );
    }

    public function test_rescheduled_without_original_date_has_no_description(): void {
        $model = $this->header( [ 'get_status' => 5 ], null );

        $this->assertNull( $model->status_description );
        $this->assertNull( $model->original_date_formatted );
    }

    public function test_other_status_has_message_but_no_description(): void {
        $model = $this->header( [ 'get_status' => 2 ], null );

        $this->assertNotNull( $model->status_message );
        $this->assertNull( $model->status_description );
    }

    public function test_team_names_fall_back_to_previous_fixture_titles(): void {
        $model = $this->header( [], null, props: [ 'prev_home_fixture_title' => 'Winner M1' ] );
        $dto   = $this->make_app_details_dto( $this->make_fixture( [ 'get_season' => '2026', 'get_date' => '2026-06-01' ] ) );
        $dto->enriched_data = [ 'prev_away_fixture_title' => 'Winner M2' ];
        $enriched = $this->make_presenter()->map_to_header_read_model( $dto );

        $this->assertSame( 'Winner M1', $model->home_team_name );
        $this->assertSame( '', $model->away_team_name );
        $this->assertSame( 'Winner M2', $enriched->away_team_name );
        $this->assertTrue( $model->show_home_away_labels );
    }
}
