<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters\Fixture;

use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;


use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\DTOs\Fixture_Date_Update_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Detail_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Result_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Switch_Teams_Read_Model;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Fixture\Fixture_Update_Response;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Date_Update_Request;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Option_Request;
use Racketmanager\Application\Fixture\DTO\Fixture_Result_Update_Request;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Switch_Teams_Request;
use Racketmanager\Presentation\Presenters\Fixture_Presenter;
use Racketmanager\Presentation\View_Models\Team_Match_Row_View_Model;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Application\View\Template_Scope;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Creates_Team_Match_Row_Presenter;
use Racketmanager\Tests\Helpers\Event_Test_Factory;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use ReflectionClass;
use ReflectionMethod;

/**
 * Unit tests for Fixture_Presenter, grouped by feature area.
 */
class Fixture_Presenter_Test extends TestCase {
    use Creates_Team_Match_Row_Presenter;
    use Fixture_Presenter_Test_Helpers;

    private Fixture_Presenter $presenter;

    private ?string $probe_name = null;

    private ?string $probe_path = null;

    /**
     * Tracked temporary directories for cleanup.
     *
     * @var list<string>
     */
    private array $temp_dirs = [];

    protected function setUp(): void {
        parent::setUp();
        $this->temp_dirs = [];
        $this->presenter = $this->make_presenter( team_match_row_presenter: $this->create_team_match_row_presenter() );
    }

    protected function tearDown(): void {
        if ( null !== $this->probe_path && file_exists( $this->probe_path ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture file handling.
            unlink( $this->probe_path );
        }
        foreach ( $this->temp_dirs as $dir ) {
            $this->delete_directory( $dir );
        }
        $this->temp_dirs = [];
        unset( $GLOBALS['rm_fixture_scope_probe'], $GLOBALS['wp_stubs_stylesheet_directory'], $GLOBALS['wp_stubs_template_directory'] );
        parent::tearDown();
    }

    // -------------------------------------------------------------------------
    // 1. Formats and options
    // -------------------------------------------------------------------------

    public function test_present_header_uses_option_gateway_for_date_and_time_format(): void {
        $presenter = $this->make_presenter( options: [ 'date_format' => 'd/m/Y', 'time_format' => 'H:i' ] );
        $fixture   = $this->make_fixture(
            [
                'get_id'          => 42,
                'get_date'        => '2026-10-14 14:30:00',
                'get_season'      => '2026',
                'is_pending'      => false,
                'get_home_points' => '4',
                'get_away_points' => '2',
            ]
        );

        $league = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'title', 'Division 1' );
        $event = $this->createStub( Event::class );
        $event->set_name( 'Men Singles' );
        $comp = $this->createStub( \Racketmanager\Domain\Competition\Competition::class );
        $comp->method( 'get_type' )->willReturn( 'league' );

        $details = $this->make_app_details_dto( $fixture, [ 'league' => $league, 'event' => $event, 'competition' => $comp ] );

        $header = $presenter->map_to_header_read_model( $details );

        $this->assertSame( 42, $header->id );
        $this->assertSame( '14/10/2026', $header->formatted_date );
        $this->assertSame( '14:30', $header->match_time );
    }

    // -------------------------------------------------------------------------
    // 2. Status details and options
    // -------------------------------------------------------------------------

    #[DataProvider( 'resolve_match_status_provider' )]
    public function test_resolve_match_status( bool $is_walkover, ?string $walkover, bool $is_retired, ?string $retired, bool $is_shared, ?string $expected ): void {
        $fixture = $this->make_fixture(
            [
                'get_status'   => $is_walkover ? 1 : ( $is_retired ? 2 : ( $is_shared ? 3 : null ) ),
                'get_custom'   => array_filter( array( 'walkover' => $walkover, 'retired' => $retired ) ),
            ]
        );

        $method = ( new ReflectionClass( Fixture_Presenter::class ) )->getMethod( 'resolve_match_status' );
        $method->setAccessible( true );

        $this->assertEquals( $expected, $method->invoke( $this->presenter, $fixture ) );
    }

    public static function resolve_match_status_provider(): array {
        return [
            'walkover home' => [ true, 'home', false, null, false, 'walkover_player1' ],
            'walkover away' => [ true, 'away', false, null, false, 'walkover_player2' ],
            'retired home'  => [ false, null, true, 'home', false, 'retired_player1' ],
            'retired away'  => [ false, null, true, 'away', false, 'retired_player2' ],
            'shared'        => [ false, null, false, null, true, 'share' ],
            'none'          => [ false, null, false, null, false, null ],
        ];
    }

    // -------------------------------------------------------------------------
    // 3. Messages and alerts (covered in later steps)
    // 4. Last-5 tooltip (covered in later steps)
    // -------------------------------------------------------------------------

    // -------------------------------------------------------------------------
    // 5. Team match row and option/card vars
    // -------------------------------------------------------------------------

    public function test_map_to_match_option_vars(): void {
        $fixture = $this->make_fixture();
        $dto     = $this->make_details_dto( $fixture );
        $request = new Fixture_Option_Request( match_id: 123, modal: 'test-modal', option: 'test-option' );

        $vars = $this->presenter->map_to_fixture_option_vars( $dto, $request, 'Test Title', 'Test Button', 'testAction' );

        $this->assertIsArray( $vars );
        $this->assertSame( $dto, $vars['dto'] );
        $this->assertSame( $fixture, $vars['match'] );
        $this->assertEquals( 'Test Title', $vars['title'] );
        $this->assertEquals( 'test-modal', $vars['modal'] );
        $this->assertEquals( 'test-option', $vars['option'] );
        $this->assertEquals( 'testAction', $vars['action'] );
        $this->assertEquals( 'Test Button', $vars['button'] );
        $this->assertArrayHasKey( 'date_input_type', $vars );
        $this->assertArrayHasKey( 'date_input', $vars );

        // No object 'vm' key: the template $vm is the merged scope carrying every modal value,
        // and the team match row reaches the partial as an explicit child view model.
        $this->assertArrayNotHasKey( 'vm', $vars );
        $this->assertInstanceOf( Team_Match_Row_View_Model::class, $vars['match_row'] );
        $vm = Template_Scope::resolve_vm( $vars );
        $this->assertSame( 'Test Title', $vm->title );
        $this->assertSame( $dto, $vm->dto );
        $this->assertSame( $vars['match_row'], $vm->match_row );
    }

    public function test_map_to_match_card_vars_with_valid_date(): void {
        $fixture = $this->make_fixture( [ 'get_date' => '2026-10-18 19:30:00' ] );
        $dto     = $this->make_details_dto( $fixture );
        $vars    = $this->presenter->map_to_match_card_vars( $dto, $fixture, '<sponsor>' );

        $this->assertSame( '2026-10-18', $vars['date_display'] );
        $this->assertSame( $fixture, $vars['match'] );
        $this->assertSame( '<sponsor>', $vars['sponsor_html'] );
        $this->assertSame( $dto, $vars['dto'] );
    }

    public function test_map_to_match_card_vars_with_null_and_zero_date(): void {
        $vars_null = $this->presenter->map_to_match_card_vars( $this->make_details_dto( $this->make_fixture( [ 'get_date' => null ] ) ) );
        $this->assertSame( '', $vars_null['date_display'] );

        $vars_zero = $this->presenter->map_to_match_card_vars( $this->make_details_dto( $this->make_fixture( [ 'get_date' => '0000-00-00 00:00:00' ] ) ) );
        $this->assertSame( '', $vars_zero['date_display'] );
    }

    public function test_map_to_fixture_option_vars_with_and_without_start_time(): void {
        $request = new Fixture_Option_Request( 1, 'modal', 'schedule_match' );

        $dto_no_time  = $this->make_details_dto( $this->make_fixture( [ 'get_date' => '2026-10-18 00:00:00', 'get_start_time' => null ] ) );
        $vars_no_time = $this->presenter->map_to_fixture_option_vars( $dto_no_time, $request, 'Title', 'Button', 'action' );
        $this->assertSame( 'date', $vars_no_time['date_input_type'] );
        $this->assertSame( '2026-10-18', $vars_no_time['date_input'] );

        $dto_time  = $this->make_details_dto( $this->make_fixture( [ 'get_date' => '2026-10-18 19:30:00', 'get_start_time' => '19:30' ] ) );
        $vars_time = $this->presenter->map_to_fixture_option_vars( $dto_time, $request, 'Title', 'Button', 'action' );
        $this->assertSame( 'datetime-local', $vars_time['date_input_type'] );
        $this->assertSame( '2026-10-18 19:30:00', $vars_time['date_input'] );

        $dto_null  = $this->make_details_dto( $this->make_fixture( [ 'get_date' => null ] ) );
        $vars_null = $this->presenter->map_to_fixture_option_vars( $dto_null, $request, 'Title', 'Button', 'action' );
        $this->assertSame( 'date', $vars_null['date_input_type'] );
        $this->assertSame( '', $vars_null['date_input'] );
    }

    public function test_map_to_fixture_option_vars_with_real_hydrated_timed_and_midnight_fixtures(): void {
        $request = new Fixture_Option_Request( 1, 'modal', 'schedule_match' );
        $cases   = [
            [ 1, '2026-10-18 19:30:00', 'datetime-local', '2026-10-18 19:30:00' ], // Timed fixture.
            [ 2, '2026-10-18 00:00:00', 'date', '2026-10-18' ],                    // Midnight fixture.
            [ 3, '2026-10-18', 'date', '2026-10-18' ],                             // Date-only fixture.
        ];

        foreach ( $cases as [ $id, $date, $expected_type, $expected_input ] ) {
            $fixture = Fixture_Factory::from_object( (object) [ 'id' => $id, 'date' => $date ] );
            $vars    = $this->presenter->map_to_fixture_option_vars( $this->make_details_dto( $fixture ), $request, 'Schedule Match', 'Save', 'schedule_action' );

            $this->assertSame( $expected_type, $vars['date_input_type'] );
            $this->assertSame( $expected_input, $vars['date_input'] );
        }
    }

    // -------------------------------------------------------------------------
    // 6. Read models (result, date, switch teams)
    // -------------------------------------------------------------------------

    public function test_map_to_result_read_model(): void {
        $fixture  = $this->make_fixture( [ 'get_home_points' => '5', 'get_away_points' => '3', 'get_winner_id' => 10 ] );
        $response = $this->createStub( Fixture_Update_Response::class );
        // We'll let get_update_message return "Result saved" by default.
        $request = new Fixture_Result_Update_Request( fixture_id: 1, sets: [ 1 => [ 'home' => 6, 'away' => 2 ] ] );

        $read_model = $this->presenter->map_to_result_read_model( $fixture, $response, $request );

        $this->assertInstanceOf( Fixture_Result_Read_Model::class, $read_model );
        $this->assertEquals( 'Result saved', $read_model->msg );
        $this->assertEquals( 5, $read_model->home_points );
        $this->assertEquals( 3, $read_model->away_points );
        $this->assertEquals( 10, $read_model->winner_id );
        $this->assertEquals( $request->sets, $read_model->sets );
    }

    public function test_map_to_date_update_read_model(): void {
        $request = new Fixture_Date_Update_Request( match_id: 123, schedule_date: '2023-10-10', modal: 'test-modal' );

        $read_model = $this->presenter->map_to_date_update_read_model( $request, 'Tue 10 Oct' );

        $this->assertInstanceOf( Fixture_Date_Update_Read_Model::class, $read_model );
        $this->assertEquals( 'Match schedule updated', $read_model->msg );
        $this->assertEquals( 123, $read_model->match_id );
        $this->assertEquals( '2023-10-10', $read_model->schedule_date );
        $this->assertEquals( 'Tue 10 Oct', $read_model->schedule_date_formated );
        $this->assertEquals( 'test-modal', $read_model->modal );
    }

    public function test_map_to_switch_teams_read_model(): void {
        $link_service = $this->createStub( Fixture_Link_Service_Interface::class );
        $link_service->method( 'get_fixture_link' )->willReturn( 'https://example.com/match/123' );
        $presenter = $this->make_presenter( link_service: $link_service );

        $fixture = $this->make_fixture( [ 'get_id' => 123 ] );
        $details = $this->make_details_dto( $fixture );
        $request = new Fixture_Switch_Teams_Request( match_id: 123, modal: 'test-modal' );

        $read_model = $presenter->map_to_switch_teams_read_model( $fixture, $request, $details );

        $this->assertInstanceOf( Fixture_Switch_Teams_Read_Model::class, $read_model );
        $this->assertEquals( 'Home and away teams switched', $read_model->msg );
        $this->assertEquals( 123, $read_model->match_id );
        $this->assertEquals( 'https://example.com/match/123', $read_model->link );
        $this->assertEquals( 'test-modal', $read_model->modal );
    }

    // -------------------------------------------------------------------------
    // 7. Header read model
    // -------------------------------------------------------------------------

    public function test_map_to_header_read_model(): void {
        $fixture = $this->make_fixture(
            [
                'get_id'          => 123,
                'get_season'      => '2023-24',
                'get_date'        => '2023-10-10 19:00:00',
                'get_home_points' => '5',
                'get_away_points' => '3',
                'is_pending'      => false,
            ]
        );

        $league = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'title', 'Division 1' );

        $dto                = $this->make_app_details_dto( $fixture );
        $dto->enriched_data = [
            'league'            => $league,
            'event'             => Event_Test_Factory::create( name: 'Summer League' ),
            'competition'       => Competition_Test_Factory::create( type: Competition_Type::LEAGUE ),
            'home_team'         => $this->make_team_details( 'Home Team' ),
            'away_team'         => $this->make_team_details( 'Away Team' ),
            'is_update_allowed' => (object) [
                'user_can_update'     => true,
                'user_type'           => 'admin',
                'user_team'           => 'both',
                'match_approval_mode' => false,
            ],
            'link'              => 'https://example.com/match/123/',
        ];

        $model = $this->presenter->map_to_header_read_model( $dto );
        $this->assertFalse( $model->is_shortcode );

        $model_shortcode = $this->presenter->map_to_header_read_model( $dto, false, true );
        $this->assertTrue( $model_shortcode->is_shortcode );
    }

    public function test_map_to_header_read_model_with_real_hydrated_timed_and_midnight_fixtures(): void {
        $presenter = $this->make_presenter( options: [ 'date_format' => 'd/m/Y', 'time_format' => 'H:i' ] );
        $header    = fn( int $id, string $date ) => $presenter->map_to_header_read_model(
            $this->make_app_details_dto( Fixture_Factory::from_object( (object) [ 'id' => $id, 'date' => $date, 'season' => '2026', 'status' => 0 ] ) )
        );

        // Real fixture with scheduled time (19:30).
        $header_timed = $header( 101, '2026-10-14 19:30:00' );
        $this->assertSame( '19:30', $header_timed->start_time_display );
        $this->assertSame( '19:30', $header_timed->match_time );
        $this->assertTrue( $header_timed->is_pending );

        // Real fixture with midnight time (00:00:00) => start_time_display should be empty.
        $header_midnight = $header( 102, '2026-10-14 00:00:00' );
        $this->assertSame( '', $header_midnight->start_time_display );
        $this->assertSame( '00:00', $header_midnight->match_time );

        // Real fixture with date-only ('2026-10-14') => start_time_display should be empty.
        $this->assertSame( '', $header( 103, '2026-10-14' )->start_time_display );
    }

    // -------------------------------------------------------------------------
    // 8. Detail read model
    // -------------------------------------------------------------------------

    public function test_map_to_detail_read_model(): void {
        $rubber = (object) [
            'id'            => 456,
            'type'          => 'MD',
            'rubber_number' => 1,
            'winner_id'     => '1',
            'players'       => [
                'home' => [ 1 => (object) [ 'display_name' => 'Player 1', 'system_record' => false ] ],
                'away' => [ 1 => (object) [ 'display_name' => 'Player 2', 'system_record' => false ] ],
            ],
            'sets'          => [ 1 => [ 'player1' => 6, 'player2' => 4 ] ],
        ];
        $comments = [ 'home' => 'Home comment', 'away' => 'Away comment', 'result' => 'General comment' ];
        $fixture  = $this->make_fixture(
            [
                'get_id'        => 123,
                'get_home_team' => '1',
                'get_away_team' => '2',
                'get_host'      => 'home',
                'get_rubbers'   => [ $rubber ],
                'get_custom'    => [ 'stats' => [ 'rubbers' => [ 'home' => 0, 'away' => 0 ] ], 'comments' => $comments ],
                'get_comments'  => $comments,
            ]
        );

        $club = $this->createStub( Club::class );
        $club->method( 'get_name' )->willReturn( 'Home Club' );
        $club->method( 'get_address' )->willReturn( '123 Street' );
        $club->method( 'get_website' )->willReturn( 'https://homeclub.com' );

        $match_secretary = $this->createStub( Player::class );
        $match_secretary->method( 'get_fullname' )->willReturn( 'Sec Name' );
        $match_secretary->method( 'get_contactno' )->willReturn( '01234' );
        $match_secretary->method( 'get_email' )->willReturn( 'sec@example.com' );

        $home_team_details                  = $this->make_team_details( 'Home Team' );
        $home_team_details->club            = $club;
        $home_team_details->match_secretary = $match_secretary;

        $dto = $this->make_app_details_dto(
            $fixture,
            [
                'league'                 => $this->createStub( League::class ),
                'event'                  => Event_Test_Factory::create( name: 'Summer League', num_sets: 3, overrides: array( 'scoring' => 'TB' ) ),
                'competition'            => Competition_Test_Factory::create( type: Competition_Type::LEAGUE ),
                'home_team'              => $home_team_details,
                'away_team'              => $this->make_team_details( 'Away Team' ),
                'rubbers'                => [ $rubber ],
                'home_captain_name'      => 'Home Capt',
                'home_captain_contactno' => '0777',
                'home_captain_email'     => 'capt@home.com',
                'link'                   => 'https://example.com/match/123/',
                'is_update_allowed'      => (object) [ 'user_can_update' => true, 'match_approval_mode' => false, 'user_type' => 'admin' ],
            ]
        );

        $model = $this->presenter->map_to_detail_read_model( $dto );

        $this->assertInstanceOf( Fixture_Detail_Read_Model::class, $model );
        $this->assertNotEmpty( $model->scoring_info );
        $this->assertEquals( 'TB', $model->scoring_info[1][1]['set_type'] );
        $this->assertFalse( $model->is_standalone );

        $model_standalone = $this->presenter->map_to_detail_read_model( $dto, true );
        $this->assertTrue( $model_standalone->is_standalone );

        $this->assertCount( 1, $model->rubbers );
        $this->assertEquals( 'MD1', $model->rubbers[0]['title'] );
        $this->assertEquals( 'W', $model->rubbers[0]['opponents']['home']['status_text'] );
        $this->assertEquals( 'L', $model->rubbers[0]['opponents']['away']['status_text'] );
        $this->assertCount( 1, $model->rubbers[0]['sets'] );
        $this->assertEquals( 6, $model->rubbers[0]['sets'][1]['home'] );
        $this->assertEquals( 'General comment', $model->general_comments );

        // Sidebar assertions.
        $this->assertNotNull( $model->location );
        $this->assertEquals( 'Home Club', $model->location['club_name'] );
        $this->assertEquals( '123 Street', $model->location['address'] );
        $this->assertEquals( 'Sec Name', $model->location['match_secretary_name'] );
        $this->assertEquals( '01234', $model->location['match_secretary_contactno'] );
        $this->assertEquals( 'sec@example.com', $model->location['match_secretary_email'] );
        $this->assertEquals( 'https://homeclub.com', $model->location['website'] );

        $this->assertNotNull( $model->teams );
        $this->assertEquals( 'Home Capt', $model->teams['home']['captain_name'] );
        $this->assertEquals( 'Home Team', $model->teams['home']['team_name'] );
        $this->assertEquals( '0777', $model->teams['home']['contactno'] );
        $this->assertEquals( 'capt@home.com', $model->teams['home']['contactemail'] );

        // module__aside assertions.
        $this->assertTrue( $model->show_print_button );
        $this->assertTrue( $model->show_edit_button );
        $this->assertEquals( 123, $model->match_id );
        $this->assertEquals( 'https://example.com/match/123/result/', $model->edit_url );
    }

    public function test_map_to_detail_read_model_approvals_logic(): void {
        $fixture = $this->make_fixture(
            [
                'get_comments' => [ 'home' => 'Home comment', 'away' => 'Away comment', 'result' => 'General comment' ],
                'get_host'     => 'home',
            ]
        );
        $dto     = $this->make_app_details_dto( $fixture, [ 'rubbers' => [], 'home_approver_name' => 'Approver A', 'away_approver_name' => null ] );

        $model = $this->presenter->map_to_detail_read_model( $dto );

        $this->assertEquals( 'Approver A', $model->approvals['home']['approver_name'] );
        $this->assertEquals( 'Home comment', $model->approvals['home']['comment'] );
        $this->assertNull( $model->approvals['away']['approver_name'] );
        $this->assertEquals( 'Away comment', $model->approvals['away']['comment'] );
        $this->assertEquals( 'General comment', $model->general_comments );
    }

    public function test_missing_teams_produce_empty_teams_and_null_location(): void {
        $model = $this->presenter->map_to_detail_read_model( $this->make_app_details_dto( $this->make_fixture( [ 'get_host' => 'home' ] ) ) );

        $this->assertSame( [], $model->teams );
        $this->assertNull( $model->location );
        $this->assertSame( '', $model->approvals['home']['team_name'] );
        $this->assertSame( '', $model->approvals['away']['team_name'] );
    }

    public function test_missing_home_team_only_includes_away_team(): void {
        $dto = $this->make_app_details_dto(
            $this->make_fixture( [ 'get_host' => 'home' ] ),
            [
                'away_team'         => $this->make_team_details( 'Away Team', 'Away Club' ),
                'away_captain_name' => 'Away Capt',
            ]
        );

        $model = $this->presenter->map_to_detail_read_model( $dto );

        $this->assertSame( [ 'away' ], array_keys( $model->teams ) );
        $this->assertSame( 'Away Capt', $model->teams['away']['captain_name'] );
        $this->assertNull( $model->teams['away']['contactno'] );
        $this->assertNull( $model->location, 'Home host without a home team has no location.' );
        $this->assertSame( 'Away Team', $model->approvals['away']['team_name'] );
    }

    public function test_away_host_uses_away_club_for_location(): void {
        $dto = $this->make_app_details_dto(
            $this->make_fixture( [ 'get_host' => 'away' ] ),
            [
                'home_team' => $this->make_team_details( 'Home Team', 'Home Club' ),
                'away_team' => $this->make_team_details( 'Away Team', 'Away Club' ),
            ]
        );

        $model = $this->presenter->map_to_detail_read_model( $dto );

        $this->assertSame( 'Away Club', $model->location['club_name'] );
        $this->assertSame( '', $model->location['match_secretary_name'] );
    }

    public function test_empty_host_defaults_to_home_club(): void {
        $dto = $this->make_app_details_dto(
            $this->make_fixture( [ 'get_host' => null ] ),
            [
                'home_team' => $this->make_team_details( 'Home Team', 'Home Club' ),
                'away_team' => $this->make_team_details( 'Away Team', 'Away Club' ),
            ]
        );

        $this->assertSame( 'Home Club', $this->presenter->map_to_detail_read_model( $dto )->location['club_name'] );
    }

    public function test_away_host_without_away_team_has_no_location(): void {
        $dto = $this->make_app_details_dto(
            $this->make_fixture( [ 'get_host' => 'away' ] ),
            [
                'home_team' => $this->make_team_details( 'Home Team', 'Home Club' ),
            ]
        );

        $this->assertNull( $this->presenter->map_to_detail_read_model( $dto )->location );
    }

    public static function match_status_provider(): array {
        return [
            'walkover home'           => [ [ 'get_status' => 1, 'get_custom' => [ 'walkover' => 'home' ] ], 'walkover_player1' ],
            'walkover away'           => [ [ 'get_status' => 1, 'get_custom' => [ 'walkover' => 'away' ] ], 'walkover_player2' ],
            'shared'                  => [ [ 'get_status' => 3 ], 'share' ],
            'retired home'            => [ [ 'get_status' => 2, 'get_custom' => [ 'retired' => 'home' ] ], 'retired_player1' ],
            'retired away'            => [ [ 'get_status' => 2, 'get_custom' => [ 'retired' => 'away' ] ], 'retired_player2' ],
            'retired beats abandoned' => [ [ 'get_status' => 2, 'get_custom' => [ 'retired' => 'away' ], 'is_abandoned' => true ], 'retired_player2' ],
            'abandoned'               => [ [ 'is_abandoned' => true ], 'abandoned' ],
            'none'                    => [ [], null ],
        ];
    }

    #[DataProvider( 'match_status_provider' )]
    public function test_match_status_precedence( array $returns, ?string $expected ): void {
        $dto = $this->make_app_details_dto( $this->make_fixture( $returns ) );

        $this->assertSame( $expected, $this->presenter->map_to_detail_read_model( $dto )->match_status );
    }

    public function test_null_permissions_use_defaults_and_hide_edit_button(): void {
        $dto = $this->make_app_details_dto( properties: [ 'link' => 'https://example.com/match/1/' ] );

        $model = $this->presenter->map_to_detail_read_model( $dto );

        $this->assertSame(
            [
                'user_can_update'     => false,
                'match_approval_mode' => false,
                'user_type'           => '',
                'user_team'           => '',
                'match_update'        => false,
            ],
            $model->permissions
        );
        $this->assertFalse( $model->show_edit_button );
        $this->assertSame( 'https://example.com/match/1/result/', $model->edit_url );
    }

    public function test_permissions_are_cast_and_editing_hides_buttons(): void {
        $dto = $this->make_app_details_dto(
            properties: [
                'is_update_allowed' => (object) [
                    'user_can_update'     => 1,
                    'match_approval_mode' => 0,
                    'user_type'           => 'captain',
                    'user_team'           => 'home',
                    'match_update'        => true,
                ],
            ]
        );

        $model = $this->presenter->map_to_detail_read_model( $dto );
        $this->assertTrue( $model->permissions['user_can_update'] );
        $this->assertFalse( $model->permissions['match_approval_mode'] );
        $this->assertSame( 'home', $model->permissions['user_team'] );
        $this->assertTrue( $model->show_edit_button );
        $this->assertSame( '', $model->edit_url );

        $editing = $this->presenter->map_to_detail_read_model( $dto, false, true );
        $this->assertFalse( $editing->show_edit_button );
        $this->assertFalse( $editing->show_print_button );
    }

    public function test_num_sets_defaults_to_three_without_event(): void {
        $this->assertSame( 3, $this->presenter->map_to_detail_read_model( $this->make_app_details_dto() )->num_sets );
    }

    public function test_num_sets_uses_event_value(): void {
        $dto = $this->make_app_details_dto( properties: [ 'event' => Event_Test_Factory::create( name: 'Event', num_sets: 5 ) ] );

        $this->assertSame( 5, $this->presenter->map_to_detail_read_model( $dto )->num_sets );
    }

    public function test_map_rubber_provides_placeholders_for_empty_sets(): void {
        $rubber = (object) [ 'id' => 456, 'type' => 'MD', 'rubber_number' => 1, 'winner_id' => 0, 'players' => [], 'sets' => [] ];

        $mapped = $this->invoke_map_rubber( $rubber, $this->make_rubber_dto() );

        $this->assertCount( 3, $mapped['sets'] );
        $this->assertEquals( '', $mapped['sets'][1]['home'] );
        $this->assertEquals( '', $mapped['sets'][2]['home'] );
        $this->assertEquals( '', $mapped['sets'][3]['home'] );
    }

    public function test_map_rubber_mixed_doubles_assigns_slot_numbers_and_fallback_genders(): void {
        $rubber = (object) [
            'id'            => 456,
            'type'          => 'XD',
            'rubber_number' => 1,
            'winner_id'     => 0,
            'players'       => [
                'home' => [
                    1 => (object) [ 'display_name' => 'Male Player 1', 'system_record' => false ],
                    2 => (object) [ 'display_name' => 'Female Player 2', 'system_record' => false ],
                ],
                'away' => [
                    // Sparse array: only slot 2 provided with player_ref 2.
                    2 => (object) [ 'display_name' => 'Female Away 2', 'player_ref' => 2, 'system_record' => false ],
                ],
            ],
            'sets'          => [],
        ];

        $mapped = $this->invoke_map_rubber( $rubber, $this->make_rubber_dto() );

        // Home team: 2 players, slot 1 defaults to 'm', slot 2 defaults to 'f'.
        $home_players = $mapped['opponents']['home']['players'];
        $this->assertCount( 2, $home_players );
        $this->assertSame( 1, $home_players[0]['slot'] );
        $this->assertSame( 'm', $home_players[0]['gender'] );
        $this->assertSame( 2, $home_players[1]['slot'] );
        $this->assertSame( 'f', $home_players[1]['gender'] );

        // Away team: sparse player with player_ref 2.
        $away_players = $mapped['opponents']['away']['players'];
        $this->assertCount( 1, $away_players );
        $this->assertSame( 2, $away_players[0]['slot'] );
        $this->assertSame( 'f', $away_players[0]['gender'] );
    }

    public function test_map_rubber_ladies_doubles_assigns_female_fallback_gender_to_all_slots(): void {
        $rubber = (object) [
            'id'            => 789,
            'type'          => 'WD',
            'rubber_number' => 1,
            'winner_id'     => 0,
            'players'       => [
                'home' => [
                    1 => (object) [ 'display_name' => 'Ladies 1', 'system_record' => false ],
                    2 => (object) [ 'display_name' => 'Ladies 2', 'system_record' => false ],
                ],
            ],
            'sets'          => [],
        ];

        $mapped = $this->invoke_map_rubber( $rubber, $this->make_rubber_dto() );

        $home_players = $mapped['opponents']['home']['players'];
        $this->assertCount( 2, $home_players );
        $this->assertSame( 1, $home_players[0]['slot'] );
        $this->assertSame( 'f', $home_players[0]['gender'] );
        $this->assertSame( 2, $home_players[1]['slot'] );
        $this->assertSame( 'f', $home_players[1]['gender'] );
    }

    public function test_map_rubber_mixed_doubles_preserves_explicit_gender_and_assigns_slot(): void {
        $rubber = (object) [
            'id'            => 201,
            'type'          => 'XD',
            'rubber_number' => 1,
            'winner_id'     => 0,
            'players'       => [
                'home' => [
                    0 => [ 'id' => 11, 'display_name' => 'Player M', 'gender' => 'm' ],
                    1 => [ 'id' => 12, 'display_name' => 'Player F', 'gender' => 'f' ],
                ],
            ],
            'sets'          => [],
        ];

        $event = $this->createStub( Event::class );
        $event->method( 'get_num_sets' )->willReturn( 3 );
        $event->set_name( 'Mixed League' );
        $dto = $this->make_rubber_dto( $event, 100, '2026' );

        $mapped = $this->invoke_map_rubber( $rubber, $dto );

        $this->assertSame( 'XD1', $mapped['title'] );
        $home_players = $mapped['opponents']['home']['players'];
        $this->assertCount( 2, $home_players );
        $this->assertSame( 1, $home_players[0]['slot'] );
        $this->assertSame( 'm', $home_players[0]['gender'] );
        $this->assertSame( 2, $home_players[1]['slot'] );
        $this->assertSame( 'f', $home_players[1]['gender'] );
    }

    // -------------------------------------------------------------------------
    // 9. Rendering
    // -------------------------------------------------------------------------

    public function test_render_detail_outputs_model_content_from_real_fragment(): void {
        $model = new Fixture_Detail_Read_Model(
            rubbers: [],
            approvals: [],
            general_comments: null,
            is_standalone: true,
            show_print_button: true,
            show_edit_button: true,
            location: [
                'club_name'                 => 'Westcliff Tennis Club',
                'address'                   => '1 Court Road',
                'match_secretary_name'      => 'Pat Secretary',
                'match_secretary_contactno' => '0123456789',
                'match_secretary_email'     => 'pat@example.com',
                'website'                   => 'https://westcliff.example.com',
            ],
            match_id: 321,
            edit_url: 'https://example.com/match/321/edit',
        );

        $html = $this->make_render_presenter()->render_detail( $model );

        $this->assertStringContainsString( 'data-match-id="321"', $html );
        $this->assertStringContainsString( 'https://example.com/match/321/edit', $html );
        $this->assertStringContainsString( 'Westcliff Tennis Club', $html );
        $this->assertStringContainsString( '1 Court Road', $html );
        $this->assertStringContainsString( 'Pat Secretary', $html );
    }

    public function test_render_detail_uses_result_form_fragment_when_editing(): void {
        $model = new Fixture_Detail_Read_Model(
            rubbers: [],
            approvals: [],
            general_comments: 'Edited comment',
            match_id: 654,
            edit_url: 'https://example.com/match/654',
            is_editing: true,
            match_status: 'pending',
        );

        $html = $this->make_render_presenter()->render_detail( $model );

        $this->assertStringContainsString( 'id="form-match-654"', $html );
        $this->assertStringContainsString( 'name="current_match_id" id="current_match_id" value="654"', $html );
        $this->assertStringContainsString( 'Edited comment', $html );
        $this->assertStringContainsString( 'https://example.com/match/654', $html );
    }

    public function test_render_result_form_for_mixed_match_provides_male_and_female_dropdowns(): void {
        $html = $this->render_editing_form( 100, [ $this->build_test_rubber( 1, 'XD', 'XD1' ) ] );

        // Home Team Slot 1: Male players only.
        $home_s1_options = $this->extract_select_options( $html, 'players_1_home_1' );
        $this->assertNotEmpty( $home_s1_options );
        $home_s1_values = array_column( $home_s1_options, 'value' );
        $this->assertSame( [ '0', '101', '102' ], $home_s1_values );
        $this->assertContains( 'John Home (M) - BTM101', array_column( $home_s1_options, 'text' ) );
        $this->assertContains( 'Dave Home (M)', array_column( $home_s1_options, 'text' ) );
        $this->assertNotContains( '103', $home_s1_values );
        $this->assertNotContains( '104', $home_s1_values );

        // Home Team Slot 2: Female players only.
        $home_s2_options = $this->extract_select_options( $html, 'players_1_home_2' );
        $this->assertNotEmpty( $home_s2_options );
        $home_s2_values = array_column( $home_s2_options, 'value' );
        $this->assertSame( [ '0', '103', '104' ], $home_s2_values );
        $this->assertContains( 'Mary Home (F) - BTM103', array_column( $home_s2_options, 'text' ) );
        $this->assertContains( 'Sarah Home (F)', array_column( $home_s2_options, 'text' ) );
        $this->assertNotContains( '101', $home_s2_values );
        $this->assertNotContains( '102', $home_s2_values );

        // Away Team Slot 1: Male players only.
        $away_s1_options = $this->extract_select_options( $html, 'players_1_away_1' );
        $this->assertNotEmpty( $away_s1_options );
        $away_s1_values = array_column( $away_s1_options, 'value' );
        $this->assertSame( [ '0', '201', '202' ], $away_s1_values );
        $this->assertContains( 'Bob Away (M) - BTM201', array_column( $away_s1_options, 'text' ) );
        $this->assertContains( 'Tom Away (M)', array_column( $away_s1_options, 'text' ) );
        $this->assertNotContains( '203', $away_s1_values );
        $this->assertNotContains( '204', $away_s1_values );

        // Away Team Slot 2: Female players only.
        $away_s2_options = $this->extract_select_options( $html, 'players_1_away_2' );
        $this->assertNotEmpty( $away_s2_options );
        $away_s2_values = array_column( $away_s2_options, 'value' );
        $this->assertSame( [ '0', '203', '204' ], $away_s2_values );
        $this->assertContains( 'Alice Away (F) - BTM203', array_column( $away_s2_options, 'text' ) );
        $this->assertContains( 'Emma Away (F)', array_column( $away_s2_options, 'text' ) );
        $this->assertNotContains( '201', $away_s2_values );
        $this->assertNotContains( '202', $away_s2_values );
    }

    public function test_render_result_form_preserves_selected_players_in_mixed_match(): void {
        $rubber = $this->build_test_rubber(
            number: 1,
            type: 'XD',
            title: 'XD1',
            home_players: [
                [ 'id' => 101, 'slot' => 1, 'gender' => 'm' ],
                [ 'id' => 104, 'slot' => 2, 'gender' => 'f' ],
            ],
            away_players: [
                [ 'id' => 202, 'slot' => 1, 'gender' => 'm' ],
                [ 'id' => 203, 'slot' => 2, 'gender' => 'f' ],
            ]
        );

        $html = $this->render_editing_form( 101, [ $rubber ] );

        // Home Slot 1: Player 101 selected.
        $home_s1 = $this->extract_select_options( $html, 'players_1_home_1' );
        $this->assertTrue( $this->is_option_selected( $home_s1, '101' ) );
        $this->assertFalse( $this->is_option_selected( $home_s1, '0' ) );
        $this->assertFalse( $this->is_option_selected( $home_s1, '102' ) );

        // Home Slot 2: Player 104 selected.
        $home_s2 = $this->extract_select_options( $html, 'players_1_home_2' );
        $this->assertTrue( $this->is_option_selected( $home_s2, '104' ) );
        $this->assertFalse( $this->is_option_selected( $home_s2, '0' ) );
        $this->assertFalse( $this->is_option_selected( $home_s2, '103' ) );

        // Away Slot 1: Player 202 selected.
        $away_s1 = $this->extract_select_options( $html, 'players_1_away_1' );
        $this->assertTrue( $this->is_option_selected( $away_s1, '202' ) );
        $this->assertFalse( $this->is_option_selected( $away_s1, '0' ) );
        $this->assertFalse( $this->is_option_selected( $away_s1, '201' ) );

        // Away Slot 2: Player 203 selected.
        $away_s2 = $this->extract_select_options( $html, 'players_1_away_2' );
        $this->assertTrue( $this->is_option_selected( $away_s2, '203' ) );
        $this->assertFalse( $this->is_option_selected( $away_s2, '0' ) );
        $this->assertFalse( $this->is_option_selected( $away_s2, '204' ) );
    }

    public function test_render_result_form_pads_sparse_doubles_players_and_preserves_slots(): void {
        // Home has only slot 1 saved (1-based key); Away has only slot 2 saved (sparse key 2 with slot 2).
        $rubber = $this->build_test_rubber(
            number: 1,
            type: 'XD',
            title: 'XD1',
            home_players: [ 1 => [ 'id' => 102, 'slot' => 1, 'gender' => 'm' ] ],
            away_players: [ 2 => [ 'id' => 204, 'slot' => 2, 'gender' => 'f' ] ]
        );

        $html = $this->render_editing_form( 102, [ $rubber ] );

        // Home Slot 1: Male options, player 102 selected.
        $home_s1 = $this->extract_select_options( $html, 'players_1_home_1' );
        $this->assertSame( [ '0', '101', '102' ], array_column( $home_s1, 'value' ) );
        $this->assertTrue( $this->is_option_selected( $home_s1, '102' ) );

        // Home Slot 2: Padded with ID 0, female options, no player selected.
        $home_s2 = $this->extract_select_options( $html, 'players_1_home_2' );
        $this->assertSame( [ '0', '103', '104' ], array_column( $home_s2, 'value' ) );
        $this->assertFalse( $this->is_option_selected( $home_s2, '103' ) );
        $this->assertFalse( $this->is_option_selected( $home_s2, '104' ) );

        // Away Slot 1: Padded with ID 0, male options, no player selected.
        $away_s1 = $this->extract_select_options( $html, 'players_1_away_1' );
        $this->assertSame( [ '0', '201', '202' ], array_column( $away_s1, 'value' ) );
        $this->assertFalse( $this->is_option_selected( $away_s1, '201' ) );
        $this->assertFalse( $this->is_option_selected( $away_s1, '202' ) );

        // Away Slot 2: Female options, player 204 selected.
        $away_s2 = $this->extract_select_options( $html, 'players_1_away_2' );
        $this->assertSame( [ '0', '203', '204' ], array_column( $away_s2, 'value' ) );
        $this->assertTrue( $this->is_option_selected( $away_s2, '204' ) );
        $this->assertFalse( $this->is_option_selected( $away_s2, '203' ) );
    }

    public function test_render_result_form_pads_legacy_zero_indexed_single_player(): void {
        // Legacy 0-indexed array with single player (e.g. only player 1 entered).
        $rubber = $this->build_test_rubber( number: 1, type: 'XD', title: 'XD1', home_players: [ 0 => [ 'id' => 101, 'gender' => 'm' ] ] );

        $html = $this->render_editing_form( 103, [ $rubber ] );

        // Slot 1 has player 101 selected.
        $home_s1 = $this->extract_select_options( $html, 'players_1_home_1' );
        $this->assertTrue( $this->is_option_selected( $home_s1, '101' ) );
        $this->assertFalse( $this->is_option_selected( $home_s1, '102' ) );

        // Slot 2 is padded with female options and no player selected.
        $home_s2 = $this->extract_select_options( $html, 'players_1_home_2' );
        $this->assertSame( [ '0', '103', '104' ], array_column( $home_s2, 'value' ) );
        $this->assertFalse( $this->is_option_selected( $home_s2, '103' ) );
        $this->assertFalse( $this->is_option_selected( $home_s2, '104' ) );
    }

    public function test_render_result_form_non_mixed_and_singles_rubbers_gender_dropdowns(): void {
        $html = $this->render_editing_form(
            104,
            [
                $this->build_test_rubber( 1, 'WD', 'WD1' ),
                $this->build_test_rubber( 2, 'MD', 'MD1' ),
                $this->build_test_rubber( 3, 'WS', 'WS1' ),
                $this->build_test_rubber( 4, 'MS', 'MS1' ),
            ]
        );

        // Rubber 1 (WD): Both slots must have female options.
        $this->assertSame( [ '0', '103', '104' ], array_column( $this->extract_select_options( $html, 'players_1_home_1' ), 'value' ) );
        $this->assertSame( [ '0', '103', '104' ], array_column( $this->extract_select_options( $html, 'players_1_home_2' ), 'value' ) );

        // Rubber 2 (MD): Both slots must have male options.
        $this->assertSame( [ '0', '101', '102' ], array_column( $this->extract_select_options( $html, 'players_2_home_1' ), 'value' ) );
        $this->assertSame( [ '0', '101', '102' ], array_column( $this->extract_select_options( $html, 'players_2_home_2' ), 'value' ) );

        // Rubber 3 (WS): Slot 1 female options, Slot 2 must not exist.
        $this->assertSame( [ '0', '103', '104' ], array_column( $this->extract_select_options( $html, 'players_3_home_1' ), 'value' ) );
        $this->assertEmpty( $this->extract_select_options( $html, 'players_3_home_2' ) );

        // Rubber 4 (MS): Slot 1 male options, Slot 2 must not exist.
        $this->assertSame( [ '0', '101', '102' ], array_column( $this->extract_select_options( $html, 'players_4_home_1' ), 'value' ) );
        $this->assertEmpty( $this->extract_select_options( $html, 'players_4_home_2' ) );
    }

    public function test_render_result_form_uses_gender_options_per_rubber_in_league_fixture(): void {
        $html = $this->render_editing_form(
            105,
            [
                $this->build_test_rubber( 1, 'WD', 'WD1' ),
                $this->build_test_rubber( 2, 'MD', 'MD1' ),
                $this->build_test_rubber( 3, 'XD', 'XD1' ),
            ]
        );

        $expected_options    = [
            'home' => [ 'm' => [ '0', '101', '102' ], 'f' => [ '0', '103', '104' ] ],
            'away' => [ 'm' => [ '0', '201', '202' ], 'f' => [ '0', '203', '204' ] ],
        ];
        $rubber_slot_genders = [
            1 => [ 1 => 'f', 2 => 'f' ],
            2 => [ 1 => 'm', 2 => 'm' ],
            3 => [ 1 => 'm', 2 => 'f' ],
        ];

        foreach ( $rubber_slot_genders as $rubber_number => $slots ) {
            foreach ( [ 'home', 'away' ] as $opponent ) {
                foreach ( $slots as $slot => $gender ) {
                    $select_id = "players_{$rubber_number}_{$opponent}_{$slot}";
                    $this->assertSame(
                        $expected_options[ $opponent ][ $gender ],
                        array_column( $this->extract_select_options( $html, $select_id ), 'value' ),
                        "Unexpected options for rubber {$rubber_number}, {$opponent}, slot {$slot}."
                    );
                }
            }
        }
    }

    public function test_render_header_outputs_model_content(): void {
        $header_model = $this->make_header_model(
            [
                'id'             => 88,
                'event_name'     => 'Summer League',
                'league_name'    => 'Premier Division',
                'home_team_name' => 'LTC Hawks',
                'home_team_url'  => 'https://example.com/hawks',
                'away_team_name' => 'WTC Eagles',
                'away_team_url'  => 'https://example.com/eagles',
                'match_link'     => 'https://example.com/match/88',
            ]
        );

        $html = $this->make_render_presenter()->render_header( $header_model );

        $this->assertStringContainsString( 'LTC Hawks', $html );
        $this->assertStringContainsString( 'WTC Eagles', $html );
        $this->assertStringContainsString( 'Premier Division', $html );
    }

    public function test_render_header_fragment_html_with_extra_arg_renders_model(): void {
        $presenter    = $this->make_render_presenter();
        $header_model = $this->make_header_model(
            [
                'id'             => 99,
                'event_name'     => 'Scoped Event',
                'league_name'    => 'Scoped League',
                'home_team_name' => 'Team A',
                'home_team_url'  => 'https://example.com/a',
                'away_team_name' => 'Team B',
                'away_team_url'  => 'https://example.com/b',
                'match_link'     => 'https://example.com/match/99',
            ]
        );

        $html = ( new ReflectionMethod( $presenter, 'render' ) )->invoke(
            $presenter,
            'match/fragments/header',
            [ 'model' => $header_model, 'arbitrary_arg' => 'should_not_extract' ]
        );

        $this->assertStringContainsString( 'Team A', $html );
        $this->assertStringContainsString( 'Team B', $html );
        $this->assertStringContainsString( 'Scoped Event', $html );
    }

    public function test_render_binds_model_as_vm_and_does_not_extract_extra_args(): void {
        $model = new \stdClass();

        $probe = $this->render_probe( $model, [ 'arbitrary_arg' => 'should_not_extract' ] );

        $this->assertSame( $model, $probe['vm'] );
        $this->assertFalse( $probe['arbitrary_arg_set'] );
    }

    public function test_render_binds_explicit_vm_object_and_does_not_extract_extra_args(): void {
        $model = new \stdClass();
        $vm    = new \stdClass();

        $probe = $this->render_probe( $model, [ 'vm' => $vm, 'arbitrary_arg' => 'should_not_extract' ] );

        $this->assertSame( $vm, $probe['vm'] );
        $this->assertFalse( $probe['arbitrary_arg_set'] );
    }

    public function test_render_returns_empty_string_when_template_does_not_exist(): void {
        $presenter = $this->make_render_presenter();
        $html      = ( new ReflectionMethod( $presenter, 'render' ) )->invoke( $presenter, 'match/fragments/non_existent_template', [] );

        $this->assertSame( '', $html );
    }

    public function test_render_honors_child_theme_override(): void {
        $child_dir = $this->make_theme_override( 'rm_test_child_', 'child-theme-override', 'Child' );

        $GLOBALS['wp_stubs_stylesheet_directory'] = $child_dir;
        try {
            $html = $this->make_render_presenter()->render_header( $this->make_header_model( [ 'event_name' => 'Overridden Championship' ] ) );

            $this->assertStringContainsString( '<div class="child-theme-override">Child: Overridden Championship</div>', $html );
        } finally {
            $this->delete_directory( $child_dir );
            unset( $GLOBALS['wp_stubs_stylesheet_directory'] );
            $this->assertDirectoryDoesNotExist( $child_dir );
        }
    }

    public function test_render_honors_parent_theme_override_and_child_precedence(): void {
        $parent_dir   = $this->make_theme_override( 'rm_test_parent_', 'parent-theme-override', 'Parent' );
        $child_dir    = $this->make_theme_override( 'rm_test_child_', 'child-theme-override', 'Child' );
        $presenter    = $this->make_render_presenter();
        $header_model = $this->make_header_model( [ 'event_name' => 'Precedence Event' ] );

        try {
            // When only parent theme has override.
            $GLOBALS['wp_stubs_template_directory']   = $parent_dir;
            $GLOBALS['wp_stubs_stylesheet_directory'] = '';

            $html = $presenter->render_header( $header_model );
            $this->assertStringContainsString( '<div class="parent-theme-override">Parent: Precedence Event</div>', $html );

            // When child theme also has override: child takes precedence over parent.
            $GLOBALS['wp_stubs_stylesheet_directory'] = $child_dir;

            $html_child = $presenter->render_header( $header_model );
            $this->assertStringContainsString( '<div class="child-theme-override">Child: Precedence Event</div>', $html_child );
            $this->assertStringNotContainsString( 'Parent: Precedence Event', $html_child );
        } finally {
            $this->delete_directory( $parent_dir );
            $this->delete_directory( $child_dir );
            unset( $GLOBALS['wp_stubs_template_directory'], $GLOBALS['wp_stubs_stylesheet_directory'] );
            $this->assertDirectoryDoesNotExist( $parent_dir );
            $this->assertDirectoryDoesNotExist( $child_dir );
        }
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function make_rubber_dto( ?Event $event = null, int $fixture_id = 123, string $season = '2024' ): \Racketmanager\Application\Fixture\DTOs\Fixture_Details_DTO {
        $fixture = $this->make_fixture( [ 'get_id' => $fixture_id, 'get_home_team' => '1', 'get_away_team' => '2', 'get_season' => $season ] );

        return $this->make_app_details_dto(
            $fixture,
            [
                'event'       => $event ?? Event_Test_Factory::create( name: 'Event', num_sets: 3 ),
                'competition' => Competition_Test_Factory::create( type: Competition_Type::LEAGUE ),
            ]
        );
    }

    private function invoke_map_rubber( object $rubber, \Racketmanager\Application\Fixture\DTOs\Fixture_Details_DTO $dto ): array {
        $method = ( new ReflectionClass( Fixture_Presenter::class ) )->getMethod( 'map_rubber' );
        $method->setAccessible( true );

        return $method->invoke( $this->presenter, $rubber, $dto );
    }

    private function make_render_presenter(): Fixture_Presenter {
        return $this->make_presenter(
            new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
            $this->create_team_match_row_presenter()
        );
    }

    private function render_editing_form( int $match_id, array $rubbers ): string {
        $model = new Fixture_Detail_Read_Model(
            rubbers: $rubbers,
            approvals: [],
            general_comments: null,
            match_id: $match_id,
            edit_url: "https://example.com/match/{$match_id}/edit",
            is_editing: true,
            club_players: $this->build_test_club_players(),
            match_status: 'pending',
        );

        return $this->make_render_presenter()->render_detail( $model );
    }

    private function make_theme_override( string $prefix, string $css_class, string $label ): string {
        $dir               = sys_get_temp_dir() . '/' . $prefix . uniqid();
        $this->temp_dirs[] = $dir;
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Test fixture file handling.
        mkdir( $dir . '/racketmanager/match/fragments', 0777, true );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file handling.
        file_put_contents(
            $dir . '/racketmanager/match/fragments/header.php',
            '<div class="' . $css_class . '">' . $label . ': <?php echo esc_html( $vm->event_name ); ?></div>'
        );
        return $dir;
    }

    /**
     * Recursively delete a directory and its contents.
     *
     * @param string $dir Directory path.
     */
    private function delete_directory( string $dir ): void {
        if ( ! is_dir( $dir ) ) {
            return;
        }

        $items = scandir( $dir );
        if ( false === $items ) {
            return;
        }

        foreach ( $items as $item ) {
            if ( '.' === $item || '..' === $item ) {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if ( is_dir( $path ) ) {
                $this->delete_directory( $path );
            } else {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture file handling.
                unlink( $path );
            }
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture file handling.
        rmdir( $dir );
    }

    private function render_probe( object $model, array $extra ): array {
        $this->probe_name = 'match/fragments/zz-fixture-scope-probe-' . uniqid();
        $this->probe_path = RACKETMANAGER_PATH . 'templates/' . $this->probe_name . '.php';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file handling.
        file_put_contents(
            $this->probe_path,
            '<?php $GLOBALS["rm_fixture_scope_probe"] = array( "vm" => $vm ?? null, "arbitrary_arg_set" => isset( $arbitrary_arg ) );'
        );

        $presenter = $this->make_render_presenter();
        ( new ReflectionMethod( $presenter, 'render' ) )->invoke( $presenter, $this->probe_name, array_merge( [ 'model' => $model ], $extra ) );
        $this->assertArrayHasKey( 'rm_fixture_scope_probe', $GLOBALS );

        return $GLOBALS['rm_fixture_scope_probe'];
    }

    private function create_test_player( int $id, string $fullname, ?string $btm = null ): object {
        return new class( $id, $fullname, $btm ) {
            public function __construct(
                private int $id,
                private string $fullname,
                private ?string $btm
            ) {}

            public function get_id(): int {
                return $this->id;
            }

            public function get_fullname(): string {
                return $this->fullname;
            }

            public function get_btm(): ?string {
                return $this->btm;
            }
        };
    }

    private function build_test_club_players(): array {
        return [
            'home' => [
                'm' => [
                    $this->create_test_player( 101, 'John Home (M)', 'BTM101' ),
                    $this->create_test_player( 102, 'Dave Home (M)', null ),
                ],
                'f' => [
                    $this->create_test_player( 103, 'Mary Home (F)', 'BTM103' ),
                    $this->create_test_player( 104, 'Sarah Home (F)', null ),
                ],
            ],
            'away' => [
                'm' => [
                    $this->create_test_player( 201, 'Bob Away (M)', 'BTM201' ),
                    $this->create_test_player( 202, 'Tom Away (M)', null ),
                ],
                'f' => [
                    $this->create_test_player( 203, 'Alice Away (F)', 'BTM203' ),
                    $this->create_test_player( 204, 'Emma Away (F)', null ),
                ],
            ],
        ];
    }

    private function build_test_rubber(
        int $number = 1,
        string $type = 'XD',
        string $title = 'XD1',
        array $home_players = [],
        array $away_players = []
    ): array {
        $opponent = static fn( string $name, int $id, array $players ) => [
            'team_name'    => $name,
            'team_id'      => $id,
            'is_winner'    => false,
            'gender'       => 'm',
            'message'      => null,
            'status_class' => '',
            'status_text'  => '',
            'players'      => $players,
        ];

        return [
            'id'         => 100 + $number,
            'number'     => $number,
            'type'       => $type,
            'title'      => $title,
            'status_key' => '',
            'opponents'  => [
                'home' => $opponent( 'Home Team', 1, $home_players ),
                'away' => $opponent( 'Away Team', 2, $away_players ),
            ],
            'sets'       => [
                1 => [ 'home' => '', 'away' => '' ],
                2 => [ 'home' => '', 'away' => '' ],
                3 => [ 'home' => '', 'away' => '' ],
            ],
        ];
    }

    /**
     * @return list<array{value: string, text: string, selected: bool}>
     */
    private function extract_select_options( string $html, string $select_id ): array {
        $dom  = new \DOMDocument();
        $prev = libxml_use_internal_errors( true );
        $dom->loadHTML( $html );
        libxml_clear_errors();
        libxml_use_internal_errors( $prev );

        $xpath   = new \DOMXPath( $dom );
        $nodes   = $xpath->query( "//select[@id='{$select_id}']/option" );
        $options = [];
        if ( false !== $nodes ) {
            foreach ( $nodes as $node ) {
                /** @var \DOMElement $node */
                // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
                $text = trim( $node->textContent );

                $options[] = [
                    'value'    => $node->getAttribute( 'value' ),
                    'text'     => $text,
                    'selected' => $node->hasAttribute( 'selected' ),
                ];
            }
        }
        return $options;
    }

    /**
     * @param list<array{value: string, text: string, selected: bool}> $options
     */
    private function is_option_selected( array $options, string $value ): bool {
        foreach ( $options as $option ) {
            if ( $option['value'] === $value ) {
                return $option['selected'];
            }
        }
        return false;
    }
}
