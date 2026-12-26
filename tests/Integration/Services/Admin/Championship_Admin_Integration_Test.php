<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Integration\Services\Admin;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Application\Tournament\DTO\Draw_Action_Request_DTO;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Result\Result;
use Racketmanager\Domain\Tournament\Championship;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\League_Team;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Tournament\Championship_Settings;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Services\Admin\Championship_Admin_Service;
use Racketmanager\Services\Championship_Manager;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Fixture_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Result_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Tests\Support\Fixed_Clock;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use stdClass;

#[AllowMockObjectsWithoutExpectations]
class Championship_Admin_Integration_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function create_real_instance_without_constructor( string $class_name ) {
        $reflection = new ReflectionClass( $class_name );
        return $reflection->newInstanceWithoutConstructor();
    }

    private function create_admin_service(
        ?League_Service $league_service = null,
        ?Fixture_Service $fixture_service = null,
        ?Tournament_Service $tournament_service = null,
        ?League_Team_Repository_Interface $league_team_repository = null,
        ?Team_Repository_Interface $team_repository = null,
        ?Fixture_Repository_Interface $fixture_repository = null,
        ?Championship_Manager $championship_manager = null,
        ?Event_Repository_Interface $event_repository = null
    ): Championship_Admin_Service {
        $fixture_repo = $fixture_repository ?? $this->createStub( Fixture_Repository_Interface::class );
        $league_service = $league_service ?? $this->createMock( League_Service::class );
        $event_repo = $event_repository ?? $this->createStub( Event_Repository_Interface::class );
        return new Championship_Admin_Service(
            $league_service,
            $fixture_service ?? $this->createMock( Fixture_Service::class ),
            $tournament_service ?? $this->createMock( Tournament_Service::class ),
            $league_team_repository ?? $this->createStub( League_Team_Repository_Interface::class ),
            $team_repository ?? $this->createStub( Team_Repository_Interface::class ),
            $fixture_repo,
            $championship_manager ?? new Championship_Manager(
                $this->createStub( Result_Service::class ),
                $fixture_repo,
                $league_service,
                $event_repo,
                $this->createStub( League_Query_Service::class ),
                $this->createStub( \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class ),
                new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
            ),
            $event_repo,
            $this->createStub( League_Query_Service::class )
        );
    }

    private function create_draw_dto( int $league_id = 123, int $season = 2024, array $post = [] ): Draw_Action_Request_DTO {
        return new Draw_Action_Request_DTO(
            tournament_id: 1,
            league_id: $league_id,
            season: (string) $season,
            post: $post
        );
    }

    public function test_build_fixtures_for_round_creates_fixtures_via_factory_with_slot_teams_and_defaults(): void {
        $league                = new stdClass();
        $league->id            = 5;
        $league->num_rubbers   = 3;
        $league->championship  = new stdClass();
        $teams                 = [
            '1_' => (object) [ 'id' => 11 ],
            '4_' => (object) [ 'id' => 14 ],
        ];
        $round                 = [
            'key'          => 'quarter',
            'round'        => 1,
            'fixture_date' => '2026-05-01',
            'num_fixtures' => 2,
        ];
        $team_array            = [];
        $admin_service         = $this->create_admin_service();

        $method = new ReflectionMethod( $admin_service, 'build_fixtures_for_round' );
        $args   = [ $league, 2026, $round, $teams, 4, &$team_array ];
        $result = $method->invokeArgs( $admin_service, $args );

        self::assertCount( 2, $result['fixtures'] );
        [ $first, $second ] = $result['fixtures'];

        self::assertInstanceOf( Fixture::class, $first );
        self::assertSame( '2026-05-01 00:00:00', $first->get_date() );
        self::assertNull( $first->get_match_day() );
        self::assertNull( $first->get_location() );
        self::assertSame( 5, $first->get_league_id() );
        self::assertSame( '2026', $first->get_season() );
        self::assertSame( 'quarter', $first->final );
        self::assertSame( 'home', $first->get_host() );
        self::assertSame( [ 'num_rubbers' => 3 ], $first->get_custom() );
        self::assertSame( '11', $first->get_home_team() );
        self::assertSame( '14', $first->get_away_team() );

        self::assertInstanceOf( Fixture::class, $second );
        self::assertNull( $second->get_home_team() );
        self::assertNull( $second->get_away_team() );
        self::assertSame( [ 1, 3 ], $team_array );
    }

    public function test_championship_admin_service_handles_team_has_matches_exception(): void {
        $league_id      = 123;
        $season         = 2024;
        $league_team_id = 456;

        $league = $this->create_real_instance_without_constructor( League::class );
        $league->set_id( $league_id );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( self::once() )
            ->method( 'get_league' )
            ->with( $league_id )
            ->willReturn( $league );
        $league_service->expects( self::once() )
                       ->method( 'remove_teams_from_league' )
                       ->with( [ $league_team_id ], $league_id, $season )
                    ->willReturn(
                        [
                            'messages'  => [ $league_team_id . ': Matches exist' ],
                            'any_error' => true,
                        ]
                    );

        $admin_service = $this->create_admin_service( league_service: $league_service );

        $dto = $this->create_draw_dto(
            league_id: $league_id,
            season: $season,
            post: [
                'action' => 'delete',
                'team'   => [ $league_team_id ],
                'season' => $season,
            ]
        );

        $result = $admin_service->handle_league_teams_action( $dto );

        self::assertEquals( Admin_Message_Type::ERROR, $result->message_type );
        self::assertStringContainsString( 'Matches exist', $result->message );
    }

    public function test_add_teams_to_league_creates_team_if_not_exists_by_name(): void {
        $league_id = 123;
        $season = 2024;
        $team_name = '2_round_match_456';

        $league_service = $this->createMock( League_Service::class );
        $team_repository = $this->createMock( Team_Repository_Interface::class );

        // Mock Team_Repository::find_by_id to return null (team doesn't exist by name)
        $team_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( $team_name )
            ->willReturn( null );

        // Mock Team_Repository::save to return a new team ID
        $new_team_id = 999;
        $team_repository->expects( self::once() )
            ->method( 'save' )
            ->with(
                self::callback(
                    function ( $team ) use ( $team_name ) {
                        return $team instanceof Team && $team->get_name() === $team_name && $team->get_type() === 'S';
                    }
                )
            )
            ->willReturn( $new_team_id );

        // Mock League_Service::add_team_to_league to be called with the new team ID
        $league_service->expects( self::once() )
            ->method( 'add_team_to_league' )
            ->with( $new_team_id, $league_id, $season );

        $admin_service = $this->create_admin_service(
            league_service: $league_service,
            team_repository: $team_repository
        );

        $dto = $this->create_draw_dto(
            league_id: $league_id,
            season: $season,
            post: [
                'team'   => [ $team_name ],
                'action' => 'add',
            ]
        );

        $admin_service->add_teams_to_league( $dto );
    }

    public function test_add_teams_to_league_uses_existing_team_if_exists_by_name(): void {
        $league_id = 123;
        $season = 2024;
        $team_name = 'Existing Team';
        $team_id = 555;

        $team = $this->createMock( Team::class );
        $team->method( 'get_id' )->willReturn( $team_id );

        $league_service = $this->createMock( League_Service::class );
        $team_repository = $this->createMock( Team_Repository_Interface::class );

        $team_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( $team_name )
            ->willReturn( $team );

        $league_service->expects( self::once() )
            ->method( 'add_team_to_league' )
            ->with( $team_id, $league_id, $season );

        $admin_service = $this->create_admin_service(
            league_service: $league_service,
            team_repository: $team_repository
        );

        $dto = $this->create_draw_dto(
            league_id: $league_id,
            season: $season,
            post: [
                'team'   => [ $team_name ],
                'action' => 'add',
            ]
        );

        $admin_service->add_teams_to_league( $dto );
    }

    public function test_update_final_results_includes_updated_fixture_count_in_message(): void {
        $championship = $this->createStub( Championship::class );
        $league = $this->createMock( League::class );
        League_Test_Factory::set_property( $league, 'championship', $championship );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( self::once() )
            ->method( 'get_league' )
            ->with( 123 )
            ->willReturn( $league );

        $championship->method( 'num_rounds' )->willReturn( 1 );
        $fixture = $this->createStub( Fixture::class );
        $fixture_repository = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( $fixture );
        $result_service = $this->createMock( Result_Service::class );
        $result_service->expects( self::once() )
            ->method( 'apply_to_fixture' )
            ->with( $fixture, self::isInstanceOf( Result::class ) );
        $championship_manager = new Championship_Manager(
            $result_service,
            $fixture_repository,
            $league_service,
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( League_Query_Service::class ),
            $this->createStub( \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class ),
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );

        $admin_service = $this->create_admin_service(
            league_service: $league_service,
            fixture_repository: $fixture_repository,
            championship_manager: $championship_manager
        );
        $result = $admin_service->update_final_results(
            $this->create_draw_dto(
                league_id: 123,
                post: [
                    'fixtures'    => [ 10 ],
                    'home_points' => [ 10 => 6 ],
                    'away_points' => [ 10 => 3 ],
                    'custom'      => [ 10 => [] ],
                    'round'       => 1,
                ]
            )
        );

        self::assertSame( 'Updated Results of 1 fixtures', $result->message );
        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
    }

    public function test_withdraw_teams_from_league_success(): void {
        $league = $this->create_real_instance_without_constructor( League::class );
        $league->set_id( 123 );

        $league_team = $this->createMock( League_Team::class );
        $league_team->method( 'get_team_id' )->willReturn( 70 );

        $team        = new Team();
        $team->set_title( 'Team A' );

        $league_team_repository = $this->createMock( League_Team_Repository_Interface::class );
        $league_team_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 456 )
            ->willReturn( $league_team );

        $team_repository = $this->createMock( Team_Repository_Interface::class );
        $team_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 70 )
            ->willReturn( $team );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( self::once() )
            ->method( 'get_league' )
            ->with( 123 )
            ->willReturn( $league );
        $league_service->expects( self::once() )
            ->method( 'withdraw_team' )
            ->with( $league, 70, '2024' );

        $admin_service = $this->create_admin_service(
            league_service: $league_service,
            league_team_repository: $league_team_repository,
            team_repository: $team_repository
        );

        $result = $admin_service->handle_league_teams_action(
            $this->create_draw_dto(
                league_id: 123,
                season: 2024,
                post: [
                    'action' => 'withdraw',
                    'season' => '2024',
                    'team'   => [ 456 ],
                ]
            )
        );

        self::assertSame( 'Team A withdrawn', $result->message );
        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
    }

    public function test_withdraw_teams_from_league_keeps_earlier_messages_on_error(): void {
        $league = $this->create_real_instance_without_constructor( League::class );
        $league->set_id( 123 );

        $first_league_team = $this->createMock( League_Team::class );
        $first_league_team->method( 'get_team_id' )->willReturn( 70 );
        $second_league_team = $this->createMock( League_Team::class );
        $second_league_team->method( 'get_team_id' )->willReturn( 71 );

        $first_team        = new Team();
        $first_team->set_title( 'Team A' );

        $league_team_repository = $this->createMock( League_Team_Repository_Interface::class );
        $league_team_repository->expects( self::exactly( 2 ) )
            ->method( 'find_by_id' )
            ->willReturnMap(
                [
                    [ 456, $first_league_team ],
                    [ 457, $second_league_team ],
                ]
            );

        $team_repository = $this->createMock( Team_Repository_Interface::class );
        $team_repository->method( 'find_by_id' )->willReturnMap(
            [
                [ 70, $first_team ],
                [ 71, null ],
            ]
        );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( self::once() )
            ->method( 'get_league' )
            ->with( 123 )
            ->willReturn( $league );
        $league_service->expects( self::exactly( 2 ) )
            ->method( 'withdraw_team' )
            ->willReturnCallback(
                function ( object $passed_league, int $team_id ) use ( $league ): void {
                    self::assertSame( $league, $passed_league );
                    if ( 71 === $team_id ) {
                        throw new RuntimeException( 'Cannot withdraw team' );
                    }
                }
            );

        $admin_service = $this->create_admin_service(
            league_service: $league_service,
            league_team_repository: $league_team_repository,
            team_repository: $team_repository
        );

        $result = $admin_service->handle_league_teams_action(
            $this->create_draw_dto(
                league_id: 123,
                season: 2024,
                post: [
                    'action' => 'withdraw',
                    'season' => '2024',
                    'team'   => [ 456, 457 ],
                ]
            )
        );

        self::assertSame( 'Team A withdrawn<br>Cannot withdraw team', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    public function test_manage_fixtures_in_league_add_with_single_digit_time_pads_correctly(): void {
        $league = new League();
        $league->set_id( 123 );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( self::once() )->method( 'get_league' )->with( 123 )->willReturn( $league );

        $created_fixtures = [];
        $fixture_service = $this->createMock( Fixture_Service::class );
        $fixture_service->expects( self::once() )
            ->method( 'create_fixture' )
            ->willReturnCallback(
                function ( Fixture $f ) use ( &$created_fixtures ) {
                    $created_fixtures[] = $f;
                    return $f;
                }
            );

        $admin_service = $this->create_admin_service(
            league_service: $league_service,
            fixture_service: $fixture_service
        );

        $dto = $this->create_draw_dto(
            league_id: 123,
            season: 2024,
            post: [
                'mode'          => 'add',
                'fixture'       => [ 0 ],
                'home_team'     => [ '1' ],
                'away_team'     => [ '2' ],
                'myDatePicker'  => [ '2026-05-15' ],
                'begin_hour'    => [ '9' ],
                'begin_minutes' => [ '5' ],
            ]
        );

        $result = $admin_service->manage_fixtures_in_league( $dto );
        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertCount( 1, $created_fixtures );
        self::assertSame( '2026-05-15 09:05:00', $created_fixtures[0]->get_date() );
        self::assertSame( '09:05', $created_fixtures[0]->get_start_time() );
    }

    public function test_manage_fixtures_in_league_add_with_year_month_day_single_digits(): void {
        $league = new League();
        $league->set_id( 123 );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( self::once() )->method( 'get_league' )->with( 123 )->willReturn( $league );

        $created_fixtures = [];
        $fixture_service = $this->createMock( Fixture_Service::class );
        $fixture_service->expects( self::once() )
            ->method( 'create_fixture' )
            ->willReturnCallback(
                function ( Fixture $f ) use ( &$created_fixtures ) {
                    $created_fixtures[] = $f;
                    return $f;
                }
            );

        $admin_service = $this->create_admin_service(
            league_service: $league_service,
            fixture_service: $fixture_service
        );

        $dto = $this->create_draw_dto(
            league_id: 123,
            season: 2024,
            post: [
                'mode'          => 'add',
                'fixture'       => [ 0 ],
                'home_team'     => [ '1' ],
                'away_team'     => [ '2' ],
                'year'          => [ '2026' ],
                'month'         => [ '5' ],
                'day'           => [ '1' ],
                'begin_hour'    => [ '8' ],
                'begin_minutes' => [ '0' ],
            ]
        );

        $result = $admin_service->manage_fixtures_in_league( $dto );
        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertCount( 1, $created_fixtures );
        self::assertSame( '2026-05-01 08:00:00', $created_fixtures[0]->get_date() );
        self::assertSame( '08:00', $created_fixtures[0]->get_start_time() );
    }

    public function test_manage_fixtures_in_league_add_with_invalid_date_returns_error_result(): void {
        $league = new League();
        $league->set_id( 123 );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( self::once() )->method( 'get_league' )->with( 123 )->willReturn( $league );

        $fixture_service = $this->createMock( Fixture_Service::class );
        $fixture_service->expects( self::never() )->method( 'create_fixture' );

        $admin_service = $this->create_admin_service(
            league_service: $league_service,
            fixture_service: $fixture_service
        );

        $dto = $this->create_draw_dto(
            league_id: 123,
            season: 2024,
            post: [
                'mode'          => 'add',
                'fixture'       => [ 0 ],
                'home_team'     => [ '1' ],
                'away_team'     => [ '2' ],
                'myDatePicker'  => [ '2026-02-31' ],
                'begin_hour'    => [ '19' ],
                'begin_minutes' => [ '30' ],
            ]
        );

        $result = $admin_service->manage_fixtures_in_league( $dto );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    public function test_add_fixtures_validates_all_rows_before_creating_any_fixture(): void {
        $league = new League();
        $league->set_id( 123 );
        $league_service = $this->createMock( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );
        $fixture_service = $this->createMock( Fixture_Service::class );
        $fixture_service->expects( self::never() )->method( 'create_fixture' );
        $admin_service = $this->create_admin_service( league_service: $league_service, fixture_service: $fixture_service );

        $result = $admin_service->manage_fixtures_in_league(
            $this->create_draw_dto(
                post: [
                    'mode'          => 'add',
                    'fixture'       => [ 0, 1 ],
                    'home_team'     => [ '1', '3' ],
                    'away_team'     => [ '2', '4' ],
                    'myDatePicker'  => [ '2026-05-15', '2026-02-31' ],
                    'begin_hour'    => [ '19', '18' ],
                    'begin_minutes' => [ '30', '00' ],
                ]
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertStringContainsString( 'row 2', $result->message );
        self::assertStringContainsString( '2026-02-31', $result->message );
    }

    public function test_edit_fixtures_validates_all_rows_before_updating_any_fixture(): void {
        $league = new League();
        $league->set_id( 123 );
        $league_service = $this->createMock( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );
        $fixtures = [
            55 => Fixture_Factory::from_object( (object) [ 'id' => 55, 'date' => '2026-05-01 19:30:00' ] ),
            56 => Fixture_Factory::from_object( (object) [ 'id' => 56, 'date' => '2026-05-02 19:30:00' ] ),
        ];
        $fixture_repository = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repository->method( 'find_by_id' )->willReturnCallback( static fn( int $id ) => $fixtures[ $id ] );
        $fixture_service = $this->createMock( Fixture_Service::class );
        $fixture_service->expects( self::never() )->method( 'update_fixture' );
        $admin_service = $this->create_admin_service(
            league_service: $league_service,
            fixture_service: $fixture_service,
            fixture_repository: $fixture_repository
        );

        $result = $admin_service->manage_fixtures_in_league(
            $this->create_draw_dto(
                post: [
                    'mode'          => 'edit',
                    'fixture'       => [ 55, 56 ],
                    'myDatePicker'  => [ '2026-06-01', 'invalid-date' ],
                    'begin_hour'    => [ '18', '18' ],
                    'begin_minutes' => [ '30', '30' ],
                ]
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertStringContainsString( 'row 2', $result->message );
        self::assertSame( '2026-05-01 19:30:00', $fixtures[55]->get_date() );
    }

    public function test_manage_fixtures_in_league_edit_synchronizes_start_time(): void {
        $league = new League();
        $league->set_id( 123 );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( self::once() )->method( 'get_league' )->with( 123 )->willReturn( $league );

        $fixture = Fixture_Factory::from_object(
            (object) [
                'id'   => 55,
                'date' => '2026-05-01 00:00:00',
            ]
        );

        $fixture_repository = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repository->expects( self::once() )->method( 'find_by_id' )->with( 55 )->willReturn( $fixture );

        $updated_fixtures = [];
        $fixture_service = $this->createMock( Fixture_Service::class );
        $fixture_service->expects( self::once() )
            ->method( 'update_fixture' )
            ->willReturnCallback(
                function ( Fixture $f ) use ( &$updated_fixtures ) {
                    $updated_fixtures[] = $f;
                    return $f;
                }
            );

        $admin_service = $this->create_admin_service(
            league_service: $league_service,
            fixture_service: $fixture_service,
            fixture_repository: $fixture_repository
        );

        $dto = $this->create_draw_dto(
            league_id: 123,
            season: 2024,
            post: [
                'mode'          => 'edit',
                'fixture'       => [ 55 ],
                'myDatePicker'  => [ '2026-06-10' ],
                'begin_hour'    => [ '18' ],
                'begin_minutes' => [ '30' ],
            ]
        );

        $result = $admin_service->manage_fixtures_in_league( $dto );
        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertCount( 1, $updated_fixtures );
        self::assertSame( '2026-06-10 18:30:00', $updated_fixtures[0]->get_date() );
        self::assertSame( '18:30', $updated_fixtures[0]->get_start_time() );
    }

    public function test_manage_fixtures_in_league_edit_with_invalid_date_returns_error_result(): void {
        $league = new League();
        $league->set_id( 123 );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( self::once() )->method( 'get_league' )->with( 123 )->willReturn( $league );

        $fixture = Fixture_Factory::from_object(
            (object) [
                'id'   => 55,
                'date' => '2026-05-01 00:00:00',
            ]
        );

        $fixture_repository = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repository->expects( self::once() )->method( 'find_by_id' )->with( 55 )->willReturn( $fixture );

        $fixture_service = $this->createMock( Fixture_Service::class );
        $fixture_service->expects( self::never() )->method( 'update_fixture' );

        $admin_service = $this->create_admin_service(
            league_service: $league_service,
            fixture_service: $fixture_service,
            fixture_repository: $fixture_repository
        );

        $dto = $this->create_draw_dto(
            league_id: 123,
            season: 2024,
            post: [
                'mode'          => 'edit',
                'fixture'       => [ 55 ],
                'myDatePicker'  => [ 'invalid-date' ],
                'begin_hour'    => [ '18' ],
                'begin_minutes' => [ '30' ],
            ]
        );

        $result = $admin_service->manage_fixtures_in_league( $dto );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    /**
     * Test start finals advances teams and assigns resolved team id without type error.
     */
    public function test_start_finals_advances_teams_and_assigns_resolved_team_id_without_type_error(): void {
        $championship = new Championship(
            123,
            false,
            new Championship_Settings(),
            1,
            1,
            2,
            2,
            0,
            array( 1 => 'final' ),
            array( 'final' => array() ),
            array(),
            'final'
        );

        $season = array( 'name' => '2026', 'home_away' => false );
        $event = new Event();
        $event->set_current_season( $season );

        $league = new League();
        $league->set_id( 123 );
        $league->set_championship( $championship );
        $league->set_event( $event );
        $league->set_current_season( $season );
        $league->set_season_name( '2026' );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( $this->once() )
                       ->method( 'get_league' )
                       ->with( 123 )
                       ->willReturn( $league );

        $fixture = Fixture_Factory::from_object(
            (object) [
                'id'        => 88,
                'home_team' => '1_',
                'away_team' => '2_',
            ]
        );

        $fixture_repository = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repository->expects( $this->once() )
                           ->method( 'find_by_league_and_final' )
                           ->with( 123, '2026', 'final', null )
                           ->willReturn( [ $fixture ] );
        $fixture_repository->expects( $this->atLeastOnce() )
                           ->method( 'find_by_id' )
                           ->with( 88 )
                           ->willReturn( $fixture );
        $fixture_repository->expects( self::once() )->method( 'save' )->with( $fixture );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( $this->exactly( 2 ) )->method( 'get_league_teams' )->willReturnCallback(
            function ( $l, array $args ) use ( $league ) {
                self::assertSame( $league, $l );
                self::assertSame( '', $args['group'] ?? null );
                $rank = (string) ( $args['rank'] ?? '' );
                if ( '1' === $rank ) {
                    return [ (object) [ 'id' => 201 ] ];
                }
                if ( '2' === $rank ) {
                    return [ (object) [ 'id' => 202 ] ];
                }
                return [];
            }
        );
        $league_query_service->method( 'get_team_dtls' )->willReturnCallback(
            fn( object $l, int $id, ?string $season = null ) => (object) [ 'id' => $id, 'title' => 'Team ' . $id ]
        );

        $event_repository = $this->createStub( Event_Repository_Interface::class );

        $championship_manager = new Championship_Manager(
            $this->createStub( Result_Service::class ),
            $fixture_repository,
            $league_service,
            $event_repository,
            $league_query_service,
            $this->createStub( Domain_Event_Dispatcher_Interface::class ),
            new Fixed_Clock( '2026-01-15 10:00:00' )
        );

        $admin_service = new Championship_Admin_Service(
            $league_service,
            $this->createStub( Fixture_Service::class ),
            $this->createStub( Tournament_Service::class ),
            $this->createStub( League_Team_Repository_Interface::class ),
            $this->createStub( Team_Repository_Interface::class ),
            $fixture_repository,
            $championship_manager,
            $event_repository,
            $league_query_service
        );

        $dto = $this->create_draw_dto(
            league_id: 123,
            season: 2026,
            post: []
        );

        $result = $admin_service->start_finals( $dto );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( '201', $fixture->get_home_team() );
        self::assertSame( '202', $fixture->get_away_team() );
    }

    /**
     * Test fixture accepts integer and string home and away teams.
     */
    public function test_fixture_accepts_integer_and_string_home_and_away_teams(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( 501 );
        $fixture->set_away_team( 502 );

        self::assertSame( '501', $fixture->get_home_team() );
        self::assertSame( '502', $fixture->get_away_team() );

        $fixture->set_home_team( 601 );
        $fixture->set_away_team( '602' );

        self::assertSame( '601', $fixture->get_home_team() );
        self::assertSame( '602', $fixture->get_away_team() );
    }

    public function test_update_final_results_catches_database_operation_exception_and_returns_error_dto_with_partial_count(): void {
        $championship = new Championship(
            123,
            false,
            new Championship_Settings(),
            1,
            1,
            2,
            2,
            0,
            array( 1 => 'final' ),
            array( 'final' => array() ),
            array(),
            'final'
        );

        $league = new League();
        $league->set_id( 123 );
        $league->set_championship( $championship );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( $this->once() )->method( 'get_league' )->with( 123 )->willReturn( $league );

        $fixture1 = Fixture_Factory::from_object( (object) [ 'id' => 88, 'home_team' => '201', 'away_team' => '202' ] );
        $fixture2 = Fixture_Factory::from_object( (object) [ 'id' => 89, 'home_team' => '203', 'away_team' => '204' ] );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturnMap(
            [
                [ 88, $fixture1 ],
                [ 89, $fixture2 ],
            ]
        );

        $result_service = $this->createMock( Result_Service::class );
        $result_service->expects( $this->exactly( 2 ) )
            ->method( 'apply_to_fixture' )
            ->willReturnCallback(
                function ( $fixture ) use ( $fixture1 ) {
                    if ( $fixture === $fixture1 ) {
                          return;
                    }
                    throw new Database_Operation_Exception( 'Simulated write failure', 0, null, 1 );
                }
            );

        $championship_manager = new Championship_Manager(
            $result_service,
            $fixture_repo,
            $league_service,
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( League_Query_Service::class ),
            $this->createStub( \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class ),
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );

        $admin_service = $this->create_admin_service(
            league_service: $league_service,
            fixture_repository: $fixture_repo,
            championship_manager: $championship_manager
        );

        $dto = $this->create_draw_dto(
            league_id: 123,
            season: 2026,
            post: [
                'fixtures'    => [ 88, 89 ],
                'home_points' => [ 88 => 4, 89 => 5 ],
                'away_points' => [ 88 => 2, 89 => 1 ],
                'round'       => 1,
            ]
        );

        $result = $admin_service->update_final_results( $dto );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertStringContainsString( 'Updated 1 fixtures before error: Simulated write failure', $result->message );
    }

    public function test_update_final_results_catches_database_operation_exception_and_returns_error_dto_with_zero_count(): void {
        $championship = new Championship(
            123,
            false,
            new Championship_Settings(),
            1,
            1,
            2,
            2,
            0,
            array( 1 => 'final' ),
            array( 'final' => array() ),
            array(),
            'final'
        );

        $league = new League();
        $league->set_id( 123 );
        $league->set_championship( $championship );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( $this->once() )->method( 'get_league' )->with( 123 )->willReturn( $league );

        $fixture1 = Fixture_Factory::from_object( (object) [ 'id' => 88, 'home_team' => '201', 'away_team' => '202' ] );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 88 )->willReturn( $fixture1 );

        $result_service = $this->createMock( Result_Service::class );
        $result_service->expects( $this->once() )
            ->method( 'apply_to_fixture' )
            ->willThrowException( new Database_Operation_Exception( 'Direct write error', 0, null, 0 ) );

        $championship_manager = new Championship_Manager(
            $result_service,
            $fixture_repo,
            $league_service,
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( League_Query_Service::class ),
            $this->createStub( \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class ),
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );

        $admin_service = $this->create_admin_service(
            league_service: $league_service,
            fixture_repository: $fixture_repo,
            championship_manager: $championship_manager
        );

        $dto = $this->create_draw_dto(
            league_id: 123,
            season: 2026,
            post: [
                'fixtures'    => [ 88 ],
                'home_points' => [ 88 => 4 ],
                'away_points' => [ 88 => 2 ],
                'round'       => 1,
            ]
        );

        $result = $admin_service->update_final_results( $dto );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertStringContainsString( 'Error saving results: Direct write error', $result->message );
    }

    public function test_start_finals_catches_database_operation_exception_and_returns_error_dto(): void {
        $championship = new Championship(
            123,
            false,
            new Championship_Settings(),
            1,
            1,
            2,
            2,
            0,
            array( 1 => 'final' ),
            array( 'final' => array() ),
            array(),
            'final'
        );

        $season = array( 'name' => '2026', 'home_away' => false );
        $event = new Event();
        $event->set_current_season( $season );

        $league = new League();
        $league->set_id( 123 );
        $league->set_championship( $championship );
        $league->set_event( $event );

        $league_service = $this->createMock( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $fixture = Fixture_Factory::from_object(
            (object) [
                'id'        => 88,
                'home_team' => '1_',
                'away_team' => '2_',
            ]
        );

        $fixture_repository = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repository->method( 'find_by_league_and_final' )->willReturn( [ $fixture ] );
        $fixture_repository->expects( $this->atLeastOnce() )->method( 'find_by_id' )->with( 88 )->willReturn( $fixture );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->method( 'get_league_teams' )->willReturnCallback(
            function ( $l, array $args ) {
                $rank = (string) ( $args['rank'] ?? '' );
                if ( '1' === $rank ) {
                    return [ (object) [ 'id' => 201 ] ];
                }
                if ( '2' === $rank ) {
                    return [ (object) [ 'id' => 202 ] ];
                }
                return [];
            }
        );
        $league_query_service->method( 'get_team_dtls' )->willReturnCallback(
            fn( $l, int $id ) => (object) [ 'id' => $id, 'title' => 'Team ' . $id ]
        );

        $result_service = $this->createMock( Result_Service::class );
        $result_service->method( 'apply_to_fixture' )
            ->willThrowException( new Database_Operation_Exception( 'Failed updating round 1' ) );

        $championship_manager = new Championship_Manager(
            $result_service,
            $fixture_repository,
            $league_service,
            $this->createStub( Event_Repository_Interface::class ),
            $league_query_service,
            $this->createStub( \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class ),
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );

        $admin_service = new Championship_Admin_Service(
            $league_service,
            $this->createStub( Fixture_Service::class ),
            $this->createStub( Tournament_Service::class ),
            $this->createStub( League_Team_Repository_Interface::class ),
            $this->createStub( Team_Repository_Interface::class ),
            $fixture_repository,
            $championship_manager,
            $this->createStub( Event_Repository_Interface::class ),
            $league_query_service
        );

        $dto = $this->create_draw_dto(
            league_id: 123,
            season: 2026,
            post: []
        );

        $result = $admin_service->start_finals( $dto );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertStringContainsString( 'Failed updating round 1', $result->message );
        self::assertSame( 'preliminary', $result->tab_override );
    }
}
