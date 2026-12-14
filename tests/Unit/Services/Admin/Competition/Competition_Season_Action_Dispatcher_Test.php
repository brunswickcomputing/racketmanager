<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Admin\Competition;

use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\Commands\Competition_Season_Handler;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Services\Admin\Competition\Competition_Season_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Competition\Competition_Season_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Validator\Competition_Config_Validator_Factory;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;

require_once __DIR__ . '/../../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Competition_Season_Action_Dispatcher_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Competition_Season_Service $season_service;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $this->season_service         = $this->createMock( Competition_Season_Service::class );
        $container                    = new \Racketmanager\Services\Container\Simple_Container();
        $existence_service            = $this->createStub( Competition_Service::class );
        $existence_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );
        $container->set( Competition_Service::class, fn() => $existence_service );
        $container->set( Competition_Event_Removal_Interface::class, fn() => $existence_service );
        $racketmanager            = $this->createStub( \Racketmanager\RacketManager::class );
        $racketmanager->container = $container;
        $GLOBALS['racketmanager'] = $racketmanager;
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function create_competition_mock(
        int $id = 1,
        bool $is_league = true,
        bool $is_team_entry = true,
        mixed $season_data = false
    ): Competition {
        $competition = $this->getMockBuilder( Competition::class )
            ->disableOriginalConstructor()
            ->onlyMethods( array( 'add_season', 'update_season', 'get_season_by_name' ) )
            ->getMock();
        $competition->set_id( $id );
        $competition->set_is_league( $is_league );
        $competition->set_is_team_entry( $is_team_entry );
        if ( false !== $season_data ) {
            $competition->method( 'get_season_by_name' )->willReturn( $season_data );
        }
        return $competition;
    }

    private function create_dispatcher(
        Competition_Service $competition_service,
        Finance_Service $finance_service,
        Action_Guard_Interface $guard,
        ?Event_Repository_Interface $event_repository = null,
        ?Competition_Season_Handler $commands = null,
    ): Competition_Season_Action_Dispatcher {
        $event_repo = $event_repository ?? $this->createStub( Event_Repository_Interface::class );
        return new Competition_Season_Action_Dispatcher(
            $competition_service,
            $finance_service,
            $guard,
            $this->season_service,
            $event_repo,
            $commands ?? new Competition_Season_Handler(
                $competition_service,
                $finance_service,
                $this->season_service,
                $event_repo,
                new Competition_Config_Validator_Factory( $competition_service ),
                new \Racketmanager\Infrastructure\Wordpress\Wp_Scheduler(),
                new \Racketmanager\Tests\Support\Null_Logger(),
                new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager()
            )
        );
    }

    private function create_season_payload( array $overrides = [], string $action = 'addSeason' ): array {
        $payload = array(
            'competition_id'   => '1',
            'season'           => '2025',
            'grade'            => 'A',
            'dateOpen'         => '2025-01-01',
            'dateEnd'          => '2025-06-30',
            'dateClose'        => '2025-01-15',
            'dateStart'        => '2025-02-01',
            'max_teams'        => '10',
            'teams_per_club'   => '2',
            'teams_prom_relg'  => '2',
            'lowest_promotion' => '1',
            'num_match_days'   => '10',
            'round_length'     => '7',
        );
        if ( '' !== $action ) {
            $payload[ $action ] = '1';
        }
        return array_merge( $payload, $overrides );
    }

    public function test_unhandled_action_returns_empty_dto(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );
        $guard->expects( self::never() )->method( 'assert_allowed' );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result     = $dispatcher->handle( array(), array() );

        self::assertNull( $result->message );
    }

    public function test_add_season_guard_failure(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );
        $guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_add-season', 'edit_seasons' )
            ->willThrowException( new Invalid_Status_Exception( 'Unauthorized' ) );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result     = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            array(
                'addSeason'           => '1',
                'competition_id'      => '1',
                'season'              => '2025',
                'grade'               => '<b>A</b>',
                'racketmanager_nonce' => 'secret_nonce_value',
                '_wp_http_referer'    => '/admin.php?page=competition',
            )
        );

        self::assertSame( 'Unauthorized', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'general' => 'Unauthorized' ), $result->flash_data['errors'] );
        self::assertSame(
            array(
                'competition_id' => '1',
                'season'         => '2025',
                'grade'          => 'A',
            ),
            $result->flash_data['form_data']
        );
    }

    public function test_add_season_invalid_competition_or_season(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result     = $dispatcher->handle(
            array(),
            array(
                'addSeason' => '1',
                'season'    => '',
            )
        );

        self::assertSame( 'Competition not specified', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'competition' => 'Competition not specified' ), $result->flash_data['errors'] );
        self::assertSame( array( 'season' => '' ), $result->flash_data['form_data'] );
    }

    public function test_add_season_non_scalar_competition_id_returns_flash_data(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result     = $dispatcher->handle(
            array(),
            array(
                'addSeason'           => '1',
                'competition_id'      => array( '1' ),
                'season'              => '2025',
                'grade'               => '<b>A</b>',
                'racketmanager_nonce' => 'secret_nonce_value',
                '_wp_http_referer'    => '/admin.php?page=competition',
            )
        );

        self::assertSame( 'Invalid field: competition_id', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( array( 'general' => 'Invalid field: competition_id' ), $result->flash_data['errors'] );
        self::assertSame(
            array(
                'competition_id' => array( '1' ),
                'season'         => '2025',
                'grade'          => 'A',
            ),
            $result->flash_data['form_data']
        );
    }

    public function test_add_season_validation_error(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );
        $competition         = $this->create_competition_mock();

        $competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willReturn( $competition );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        // Missing required dates and fields
        $result = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            array(
                'addSeason'      => '1',
                'competition_id' => '1',
                'season'         => '2025',
                'grade'          => '',
            )
        );

        self::assertSame( 'Errors found', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertIsArray( $result->flash_data['errors'] ?? null );
    }

    public function test_add_season_success(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );
        $competition         = $this->create_competition_mock( season_data: null );
        $competition->expects( self::never() )->method( 'add_season' );
        $competition_service->expects( self::once() )
            ->method( 'add_season' )
            ->with( $competition, self::isInstanceOf( \stdClass::class ) )
            ->willReturn( true );

        $competition_service->expects( self::atLeastOnce() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willReturn( $competition );

        $this->season_service->expects( self::once() )
            ->method( 'cascade_season_to_events' )
            ->with(
                $competition,
                self::callback(
                    static fn( object $season ): bool => $season instanceof \stdClass
                        && '2025' === $season->name
                        && 10 === $season->num_match_days
                        && 2 === $season->teams_prom_relg
                        && 1 === $season->lowest_promotion
                )
            );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            $this->create_season_payload()
        );

        self::assertSame( 'Season added to competition', $result->message );
        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( array( 'season' => '2025', 'view' => 'modify' ), $result->query_params );
    }

    public function test_add_season_with_fees_but_no_lead_time_returns_field_error(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );

        $competition = $this->create_competition_mock( season_data: null );
        $competition->expects( self::never() )->method( 'add_season' );
        $competition_service->method( 'get_competition' )->willReturn( $competition );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result     = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            $this->create_season_payload(
                array(
                    'feeClub' => '25.50',
                    'feeTeam' => '10',
                )
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertArrayHasKey( 'feeLeadTime', $result->flash_data['errors'] );
    }

    public function test_add_season_with_fees_and_lead_time_succeeds(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );

        $competition = $this->create_competition_mock( season_data: null );
        $competition->expects( self::never() )->method( 'add_season' );
        $competition_service->expects( self::once() )->method( 'add_season' )->with( $competition )->willReturn( true );
        $competition_service->method( 'get_competition' )->willReturn( $competition );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result     = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            $this->create_season_payload(
                array(
                    'feeClub'     => '25.50',
                    'feeTeam'     => '10',
                    'feeLeadTime' => '14',
                )
            )
        );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
    }

    public function test_edit_season_success(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );

        $competition = $this->create_competition_mock(
            season_data: array(
                'name'           => '2025',
                'grade'          => 'B',
                'date_open'      => '2025-01-01',
                'date_end'       => '2025-06-30',
                'date_closing'   => '2025-01-15',
                'date_start'     => '2025-02-01',
                'max_teams'      => 10,
                'teams_per_club' => 2,
                'teams_prom_relg' => 2,
                'lowest_promotion' => 1,
                'num_match_days' => 10,
                'round_length'   => 7,
                'home_away_diff' => 0,
                'filler_weeks'   => 0,
                'match_dates'    => array(),
            )
        );
        $competition->expects( self::never() )->method( 'update_season' );
        $competition_service->expects( self::once() )
            ->method( 'update_season' )
            ->with(
                $competition,
                self::callback( static fn( array $season ): bool => '2025' === $season['name'] && 'A' === $season['grade'] )
            )
            ->willReturn( true );

        $competition_service->expects( self::atLeastOnce() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willReturn( $competition );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            $this->create_season_payload(
                array(
                    'grade' => 'A', // Changed grade triggers updates
                ),
                'editSeason'
            )
        );

        self::assertSame( 'Season updated', $result->message );
        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( array( 'season' => '2025', 'view' => 'modify' ), $result->query_params );
    }

    public function test_edit_season_no_updates(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );

        $competition = $this->create_competition_mock(
            season_data: array(
                'name'           => '2025',
                'grade'          => 'A',
                'date_open'      => '2025-01-01',
                'date_end'       => '2025-06-30',
                'date_closing'   => '2025-01-15',
                'date_start'     => '2025-02-01',
                'max_teams'      => 10,
                'teams_per_club' => 2,
                'teams_prom_relg' => 2,
                'lowest_promotion' => 1,
                'num_match_days' => 10,
                'round_length'   => 7,
                'home_away_diff' => 1,
                'filler_weeks'   => 1,
                'competition_code' => 'C1',
                'fixed_match_dates' => true,
                'home_away'      => true,
                'match_dates'    => array(),
            )
        );
        $competition->expects( self::never() )->method( 'update_season' );
        $competition_service->expects( self::never() )->method( 'update_season' );

        $competition_service->expects( self::atLeastOnce() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willReturn( $competition );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            $this->create_season_payload(
                array(
                    'home_away_diff'   => '1',
                    'filler_weeks'     => '1',
                    'competition_code' => 'C1',
                    'fixedMatchDates'  => 'true',
                    'homeAway'         => 'true',
                ),
                'editSeason'
            )
        );

        self::assertSame( 'No updates', $result->message );
        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
        self::assertSame( array( 'season' => '2025', 'view' => 'modify' ), $result->query_params );
    }

    public function test_add_season_whitelists_form_data_and_excludes_nonces_and_secrets(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Summer League',
            type: Competition_Type::LEAGUE,
        );

        $competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willReturn( $competition );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        // Missing dates to trigger validation error
        $result = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            array(
                'addSeason'             => '1',
                'competition_id'        => '1',
                'racketmanager_nonce'   => 'secret_nonce_value',
                '_wpnonce'              => 'another_nonce',
                'user_password'         => 'supersecret',
                'unknown_param'         => 'malicious',
                'season'                => '2026',
                'grade'                 => 'B',
                'venue'                 => '12',
                'homeAway'              => 'true',
                'fixedMatchDates'       => 'true',
                'feeClub'               => '50.00',
                'feeTeam'               => '20.00',
                'match_dates'           => array(
                    '1' => ' 2026-06-01 ',
                    'nested' => array(
                        'final' => ' 2026-07-01 ',
                    ),
                ),
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertIsArray( $result->flash_data );
        self::assertArrayHasKey( 'form_data', $result->flash_data );
        $form_data = $result->flash_data['form_data'];

        self::assertArrayNotHasKey( 'racketmanager_nonce', $form_data );
        self::assertArrayNotHasKey( '_wpnonce', $form_data );
        self::assertArrayNotHasKey( 'user_password', $form_data );
        self::assertArrayNotHasKey( 'unknown_param', $form_data );
        self::assertArrayNotHasKey( 'addSeason', $form_data );

        self::assertSame( '2026', $form_data['season'] );
        self::assertSame( 'B', $form_data['grade'] );
        self::assertSame( '12', $form_data['venue'] );
        self::assertSame( 'true', $form_data['homeAway'] );
        self::assertSame( 'true', $form_data['fixedMatchDates'] );
        self::assertSame( '50.00', $form_data['feeClub'] );
        self::assertSame( '20.00', $form_data['feeTeam'] );
        self::assertSame(
            array(
                '1'      => '2026-06-01',
                'nested' => array(
                    'final' => '2026-07-01',
                ),
            ),
            $form_data['match_dates']
        );
    }

    public function test_edit_season_guard_failure(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );
        $guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_manage-season', 'edit_seasons' )
            ->willThrowException( new Invalid_Status_Exception( 'Unauthorized edit' ) );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result     = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            array(
                'editSeason'          => '1',
                'competition_id'      => '1',
                'season'              => '2025',
                'grade'               => '<b>B</b>',
                'racketmanager_nonce' => 'secret_nonce_value',
                '_wp_http_referer'    => '/admin.php?page=competition',
            )
        );

        self::assertSame( 'Unauthorized edit', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'general' => 'Unauthorized edit' ), $result->flash_data['errors'] );
        self::assertSame(
            array(
                'competition_id' => '1',
                'season'         => '2025',
                'grade'          => 'B',
            ),
            $result->flash_data['form_data']
        );
    }

    public function test_edit_season_invalid_competition_or_season(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );
        $competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result     = $dispatcher->handle(
            array(),
            array(
                'editSeason'          => '1',
                'competition_id'      => '1',
                'season'              => '',
                'grade'               => '<b>B</b>',
                'racketmanager_nonce' => 'secret_nonce_value',
                '_wp_http_referer'    => '/admin.php?page=competition',
            )
        );

        self::assertSame( 'Season is required', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'season' => 'Season is required' ), $result->flash_data['errors'] );
        self::assertSame(
            array(
                'competition_id' => '1',
                'season'         => '',
                'grade'          => 'B',
            ),
            $result->flash_data['form_data']
        );
    }

    public function test_edit_season_non_scalar_season_returns_flash_data(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result     = $dispatcher->handle(
            array(),
            array(
                'editSeason'          => '1',
                'competition_id'      => '1',
                'season'              => array( '2025' ),
                'grade'               => '<b>B</b>',
                'racketmanager_nonce' => 'secret_nonce_value',
                '_wp_http_referer'    => '/admin.php?page=competition',
            )
        );

        self::assertSame( 'Invalid field: season', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( array( 'general' => 'Invalid field: season' ), $result->flash_data['errors'] );
        self::assertSame(
            array(
                'competition_id' => '1',
                'season'         => array( '2025' ),
                'grade'          => 'B',
            ),
            $result->flash_data['form_data']
        );
    }

    public function test_add_season_competition_not_found(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );

        $competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 999 )
            ->willThrowException( new \Racketmanager\Exceptions\Competition_Not_Found_Exception( 'Competition not found' ) );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result     = $dispatcher->handle(
            array( 'competition_id' => '999' ),
            $this->create_season_payload( array( 'competition_id' => '999' ) )
        );

        self::assertSame( 'Competition not found', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'competition' => 'Competition not found' ), $result->flash_data['errors'] );
        self::assertSame( '999', $result->flash_data['form_data']['competition_id'] );
    }

    public function test_edit_season_competition_not_found(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $finance_service     = $this->createMock( Finance_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );

        $competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 999 )
            ->willThrowException( new \Racketmanager\Exceptions\Competition_Not_Found_Exception( 'Competition not found' ) );

        $dispatcher = $this->create_dispatcher( $competition_service, $finance_service, $guard );
        $result     = $dispatcher->handle(
            array( 'competition_id' => '999' ),
            $this->create_season_payload( array( 'competition_id' => '999' ), 'editSeason' )
        );

        self::assertSame( 'Competition not found', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'competition' => 'Competition not found' ), $result->flash_data['errors'] );
        self::assertSame( '999', $result->flash_data['form_data']['competition_id'] );
    }
}
