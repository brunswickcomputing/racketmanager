<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Admin\Commands;

use Racketmanager\Infrastructure\Wordpress\Wp_Scheduler;
use Racketmanager\Application\Competition\Ports\Competition_Season_Command_Interface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Application\Admin\Commands\Add_Competition_Season_Command;
use Racketmanager\Application\Admin\Commands\Competition_Season_Handler;
use Racketmanager\Application\Admin\Commands\Edit_Competition_Season_Command;
use Racketmanager\Application\Competition\Ports\Competition_Season_Config_Validator_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Application\Ports\Competition_Config_Validator_Factory_Interface;
use Racketmanager\Application\Ports\Finance_Service_Interface;
use Racketmanager\Application\Ports\Scheduler_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once __DIR__ . '/../../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Competition_Season_Handler_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Competition_Season_Command_Interface&MockObject $competition_service;
    private Finance_Service_Interface $finance_service;
    private Competition_Season_Service_Interface $season_service;
    private Event_Repository_Interface $event_repository;
    private Competition_Config_Validator_Factory_Interface $validator_factory;
    private Competition_Season_Config_Validator_Interface $validator;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $this->competition_service = $this->createMock( Competition_Season_Command_Interface::class );
        $this->finance_service     = $this->createMock( Finance_Service_Interface::class );
        $this->season_service      = $this->createMock( Competition_Season_Service_Interface::class );
        $this->event_repository    = $this->createMock( Event_Repository_Interface::class );
        $this->validator_factory   = $this->createMock( Competition_Config_Validator_Factory_Interface::class );
        $this->validator           = $this->createMock( Competition_Season_Config_Validator_Interface::class );

        $this->validator_factory->method( 'create' )->willReturn( $this->validator );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function create_handler(): Competition_Season_Handler {
        return new Competition_Season_Handler(
            $this->competition_service,
            $this->finance_service,
            $this->season_service,
            $this->event_repository,
            $this->validator_factory,
            new Wp_Scheduler(),
            new \Racketmanager\Tests\Support\Null_Logger(),
            new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager(),
        );
    }

    private function create_handler_with_scheduler( Scheduler_Interface $scheduler ): Competition_Season_Handler {
        return new Competition_Season_Handler(
            $this->competition_service,
            $this->finance_service,
            $this->season_service,
            $this->event_repository,
            $this->validator_factory,
            $scheduler,
            new \Racketmanager\Tests\Support\Null_Logger(),
            new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager(),
        );
    }

    public function test_schedule_team_ratings_clears_then_schedules_with_expected_args(): void {
        $calls     = array();
        $scheduler = $this->createMock( Scheduler_Interface::class );
        $scheduler->method( 'clear_event' )->willReturnCallback(
            static function ( string $name, array $args ) use ( &$calls ): void {
                $calls[] = array( 'clear', $name, $args );
            }
        );
        $scheduler->method( 'schedule_single_event' )->willReturnCallback(
            static function ( int $ts, string $name, array $args ) use ( &$calls ): bool {
                $calls[] = array( 'schedule', $name, $args );
                return true;
            }
        );

        $method = new \ReflectionMethod( Competition_Season_Handler::class, 'schedule_team_ratings' );
        $method->invoke( $this->create_handler_with_scheduler( $scheduler ), 7, (object) array( 'name' => '2026', 'date_closing' => '2030-05-10' ) );

        self::assertSame(
            array(
                array( 'clear', 'rm_calculate_team_ratings', array( 7, 2026 ) ),
                array( 'schedule', 'rm_calculate_team_ratings', array( 7, 2026 ) ),
            ),
            $calls
        );
    }

    public function test_create_finance_charge_ignores_validation_failure_and_schedules_nothing(): void {
        $this->finance_service->expects( self::once() )
            ->method( 'add_charge' )
            ->willThrowException( new \Racketmanager\Domain\Shared\Validation_Failed_Exception( [ 'competition' => 'Charge already exists' ] ) );
        $scheduler = $this->createMock( Scheduler_Interface::class );
        $scheduler->expects( self::never() )->method( 'schedule_single_event' );
        $scheduler->expects( self::never() )->method( 'clear_event' );

        $competition = \Racketmanager\Tests\Helpers\Competition_Test_Factory::create( id: 3 );
        $season      = (object) array( 'name' => '2030', 'fee_competition' => 10, 'fee_event' => 5 );
        $method      = new \ReflectionMethod( Competition_Season_Handler::class, 'create_finance_charge' );

        self::assertTrue( $method->invoke( $this->create_handler_with_scheduler( $scheduler ), $season, $competition, '2030-01-01' ) );
    }

    public function test_schedule_invoice_send_uses_charge_id_args(): void {
        $charge = new \Racketmanager\Domain\Finance\Charge();
        $charge->set_date( '2999-01-01' );
        $this->finance_service->method( 'get_charge' )->willReturn( $charge );
        $scheduler = $this->createMock( Scheduler_Interface::class );
        $scheduler->expects( self::once() )->method( 'clear_event' )->with( 'rm_send_invoices', array( 9 ) );
        $scheduler->expects( self::once() )->method( 'schedule_single_event' )->with( self::isInt(), 'rm_send_invoices', array( 9 ) )->willReturn( true );

        $method = new \ReflectionMethod( Competition_Season_Handler::class, 'schedule_invoice_send' );
        $method->invoke( $this->create_handler_with_scheduler( $scheduler ), 9 );
    }

    public function test_schedule_team_competition_emails_logs_failure_when_scheduler_returns_false(): void {
        $scheduler = $this->createMock( Scheduler_Interface::class );
        $scheduler->expects( self::once() )->method( 'clear_event' )->with( 'rm_notify_team_entry_open', array( 3, 2030 ) );
        $scheduler->expects( self::once() )->method( 'schedule_single_event' )->with( self::isInt(), 'rm_notify_team_entry_open', array( 3, 2030 ) )->willReturn( false );

        $logger = $this->createMock( \Racketmanager\Application\Ports\Logger_Interface::class );
        $logger->expects( self::once() )->method( 'error' )->with( 'Failed to schedule rm_notify_team_entry_open event' );
        $handler = new Competition_Season_Handler(
            $this->competition_service,
            $this->finance_service,
            $this->season_service,
            $this->event_repository,
            $this->validator_factory,
            $scheduler,
            $logger,
            new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager(),
        );
        $method = new \ReflectionMethod( Competition_Season_Handler::class, 'schedule_team_competition_emails' );
        $method->invoke( $handler, 3, (object) array( 'name' => '2030', 'date_open' => '2999-01-01' ) );
    }

    public function test_handle_add_season_validation_failure_returns_flash_data_with_errors_and_form_data(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( true );
        $this->validator->expects( self::once() )
            ->method( 'get_error_fields' )
            ->willReturn( array( 'competition' ) );
        $this->validator->expects( self::once() )
            ->method( 'get_error_messages' )
            ->willReturn( array( 'Competition not found' ) );
        $this->validator->expects( self::once() )
            ->method( 'get_first_error_message' )
            ->willReturn( 'Competition not found' );

        $form_data = array(
            'competition_id' => '1',
            'season'         => '2025',
            'venue'          => '5',
        );
        $command   = new Add_Competition_Season_Command(
            competition_id: 1,
            season: '2025',
            season_data: array(),
            form_data: $form_data,
        );

        $handler = $this->create_handler();
        $result  = $handler->handle_add_season( $command );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'Competition not found', $result->message );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'competition' => 'Competition not found' ), $result->flash_data['errors'] );
        self::assertSame( $form_data, $result->flash_data['form_data'] );
    }

    public function test_handle_add_season_competition_not_found_returns_flash_data(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::once() )
            ->method( 'season' )
            ->with( '2025' )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( false );

        $this->competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willThrowException( new Competition_Not_Found_Exception( 'Competition not found' ) );

        $form_data = array( 'competition_id' => '1', 'season' => '2025' );
        $command   = new Add_Competition_Season_Command(
            competition_id: 1,
            season: '2025',
            season_data: array(),
            form_data: $form_data,
        );

        $handler = $this->create_handler();
        $result  = $handler->handle_add_season( $command );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'Competition not found', $result->message );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'competition' => 'Competition not found' ), $result->flash_data['errors'] );
        self::assertSame( $form_data, $result->flash_data['form_data'] );
    }

    public function test_handle_add_season_entry_events_validation_failure_returns_flash_data(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::once() )
            ->method( 'season' )
            ->with( '2025' )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( false );

        $competition = new Competition( 'League 1', 'league', 'open', null, array(), 1 );
        $this->competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willReturn( $competition );

        $form_data = array( 'competition_id' => '1', 'season' => '2025' );
        $command   = new Add_Competition_Season_Command(
            competition_id: 1,
            season: '2025',
            season_data: array( 'entry_events' => 'invalid_format' ),
            form_data: $form_data,
        );

        $handler = $this->create_handler();
        $result  = $handler->handle_add_season( $command );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'invalid_entry_events_format', $result->message );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'entry_events' => 'invalid_entry_events_format' ), $result->flash_data['errors'] );
        self::assertSame( $form_data, $result->flash_data['form_data'] );
    }

    public function test_handle_add_season_dates_validation_failure_returns_flash_data(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::once() )
            ->method( 'season' )
            ->with( '2025' )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( false );

        $competition = new Competition( 'League 1', 'league', 'open', null, array(), 1 );
        $this->competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willReturn( $competition );

        $dates_validator = $this->createMock( Competition_Season_Config_Validator_Interface::class );
        $dates_validator->method( 'season' )->willReturnSelf();
        $dates_validator->method( 'grade' )->willReturnSelf();
        $dates_validator->method( 'date' )->willReturnSelf();
        $dates_validator->method( 'max_teams' )->willReturnSelf();
        $dates_validator->method( 'teams_per_club' )->willReturnSelf();
        $dates_validator->method( 'teams_prom_relg' )->willReturnSelf();
        $dates_validator->method( 'lowest_promotion' )->willReturnSelf();
        $dates_validator->method( 'num_match_days' )->willReturnSelf();
        $dates_validator->method( 'venue' )->willReturnSelf();
        $dates_validator->method( 'match_date_option' )->willReturnSelf();
        $dates_validator->method( 'fixture_type' )->willReturnSelf();
        $dates_validator->method( 'round_length' )->willReturnSelf();
        $dates_validator->method( 'fixture_gap' )->willReturnSelf();
        $dates_validator->method( 'filler_weeks' )->willReturnSelf();
        $dates_validator->method( 'fees' )->willReturnSelf();
        $dates_validator->expects( self::once() )
            ->method( 'has_errors' )
            ->willReturn( true );

        $details           = new \stdClass();
        $details->error    = true;
        $details->err_flds = array( 'date_start' );
        $details->err_codes   = array( 'date_must_be_set' );
        $details->err_context = array( array( 'type' => 'start' ) );
        $dates_validator->expects( self::once() )
            ->method( 'get_details' )
            ->willReturn( $details );

        $validator_factory = $this->createMock( Competition_Config_Validator_Factory_Interface::class );
        $validator_factory->expects( self::exactly( 2 ) )
            ->method( 'create' )
            ->willReturnOnConsecutiveCalls( $this->validator, $dates_validator );

        $form_data = array( 'competition_id' => '1', 'season' => '2025' );
        $command   = new Add_Competition_Season_Command(
            competition_id: 1,
            season: '2025',
            season_data: array(
                'name'              => '2025',
                'grade'             => null,
                'date_open'         => null,
                'date_end'          => null,
                'date_closing'      => null,
                'date_start'        => 'invalid-date',
                'max_teams'         => null,
                'teams_per_club'    => null,
                'teams_prom_relg'   => null,
                'lowest_promotion'  => null,
                'num_match_days'    => null,
                'fixed_match_dates' => null,
                'home_away'         => null,
                'round_length'      => null,
                'home_away_diff'    => null,
                'filler_weeks'      => null,
                'fee_lead_time'     => null,
                'fee_competition'   => null,
                'fee_event'         => null,
            ),
            form_data: $form_data,
        );

        $handler = new Competition_Season_Handler(
            $this->competition_service,
            $this->finance_service,
            $this->season_service,
            $this->event_repository,
            $validator_factory,
            new Wp_Scheduler(),
            new \Racketmanager\Tests\Support\Null_Logger(),
            new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager(),
        );
        $result  = $handler->handle_add_season( $command );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'errors_found', $result->message );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'date_start' => 'date_must_be_set' ), $result->flash_data['errors'] );
        self::assertSame( array( 'date_start' => array( 'type' => 'start' ) ), $result->flash_data['error_context'] );
        self::assertSame( $form_data, $result->flash_data['form_data'] );
    }

    public function test_handle_add_season_success(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::once() )
            ->method( 'season' )
            ->with( '2025' )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( false );

        $competition = new Competition( 'League 1', 'league', 'open', null, array(), 1 );
        $this->competition_service->expects( self::exactly( 2 ) )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willReturn( $competition );
        $this->competition_service->expects( self::once() )
            ->method( 'add_season' )
            ->willReturn( true );
        $this->season_service->expects( self::once() )
            ->method( 'cascade_season_to_events' );

        $dates_validator = $this->createMock( Competition_Season_Config_Validator_Interface::class );
        $dates_validator->method( 'season' )->willReturnSelf();
        $dates_validator->method( 'grade' )->willReturnSelf();
        $dates_validator->method( 'date' )->willReturnSelf();
        $dates_validator->method( 'max_teams' )->willReturnSelf();
        $dates_validator->method( 'teams_per_club' )->willReturnSelf();
        $dates_validator->method( 'teams_prom_relg' )->willReturnSelf();
        $dates_validator->method( 'lowest_promotion' )->willReturnSelf();
        $dates_validator->method( 'num_match_days' )->willReturnSelf();
        $dates_validator->method( 'venue' )->willReturnSelf();
        $dates_validator->method( 'match_date_option' )->willReturnSelf();
        $dates_validator->method( 'fixture_type' )->willReturnSelf();
        $dates_validator->method( 'round_length' )->willReturnSelf();
        $dates_validator->method( 'fixture_gap' )->willReturnSelf();
        $dates_validator->method( 'filler_weeks' )->willReturnSelf();
        $dates_validator->method( 'fees' )->willReturnSelf();
        $dates_validator->expects( self::once() )
            ->method( 'has_errors' )
            ->willReturn( false );

        $validator_factory = $this->createMock( Competition_Config_Validator_Factory_Interface::class );
        $validator_factory->expects( self::exactly( 2 ) )
            ->method( 'create' )
            ->willReturnOnConsecutiveCalls( $this->validator, $dates_validator );

        $form_data = array( 'competition_id' => '1', 'season' => '2025' );
        $command   = new Add_Competition_Season_Command(
            competition_id: 1,
            season: '2025',
            season_data: array(
                'name'              => '2025',
                'grade'             => null,
                'date_open'         => null,
                'date_end'          => null,
                'date_closing'      => null,
                'date_start'        => '2025-05-01',
                'max_teams'         => null,
                'teams_per_club'    => null,
                'teams_prom_relg'   => null,
                'lowest_promotion'  => null,
                'num_match_days'    => null,
                'fixed_match_dates' => null,
                'home_away'         => null,
                'round_length'      => 7,
                'home_away_diff'    => null,
                'filler_weeks'      => null,
                'fee_lead_time'     => null,
                'fee_competition'   => null,
                'fee_event'         => null,
            ),
            form_data: $form_data,
        );

        $handler = new Competition_Season_Handler(
            $this->competition_service,
            $this->finance_service,
            $this->season_service,
            $this->event_repository,
            $validator_factory,
            new Wp_Scheduler(),
            new \Racketmanager\Tests\Support\Null_Logger(),
            new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager(),
        );
        $result  = $handler->handle_add_season( $command );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( 'season_added_to_competition', $result->message );
        self::assertSame( array( 'season' => '2025', 'view' => 'modify' ), $result->query_params );
    }

    public function test_handle_edit_season_validation_failure_returns_flash_data_with_errors_and_form_data(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( true );
        $this->validator->expects( self::once() )
            ->method( 'get_error_fields' )
            ->willReturn( array( 'season' ) );
        $this->validator->expects( self::once() )
            ->method( 'get_error_messages' )
            ->willReturn( array( 'Season is required' ) );
        $this->validator->expects( self::once() )
            ->method( 'get_first_error_message' )
            ->willReturn( 'Season is required' );

        $form_data = array( 'competition_id' => '1', 'season' => '' );
        $command   = new Edit_Competition_Season_Command(
            competition_id: 1,
            season: '',
            season_data: array(),
            form_data: $form_data,
        );

        $handler = $this->create_handler();
        $result  = $handler->handle_edit_season( $command );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'Season is required', $result->message );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'season' => 'Season is required' ), $result->flash_data['errors'] );
        self::assertSame( $form_data, $result->flash_data['form_data'] );
    }

    public function test_handle_edit_season_competition_not_found_returns_flash_data(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::once() )
            ->method( 'season' )
            ->with( '2025' )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( false );

        $this->competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willThrowException( new Competition_Not_Found_Exception( 'Competition not found' ) );

        $form_data = array( 'competition_id' => '1', 'season' => '2025' );
        $command   = new Edit_Competition_Season_Command(
            competition_id: 1,
            season: '2025',
            season_data: array(),
            form_data: $form_data,
        );

        $handler = $this->create_handler();
        $result  = $handler->handle_edit_season( $command );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'Competition not found', $result->message );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'competition' => 'Competition not found' ), $result->flash_data['errors'] );
        self::assertSame( $form_data, $result->flash_data['form_data'] );
    }

    public function test_handle_edit_season_entry_events_validation_failure_returns_flash_data(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::once() )
            ->method( 'season' )
            ->with( '2025' )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( false );

        $competition = new Competition( 'League 1', 'league', 'open', null, array(), 1 );
        $this->competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willReturn( $competition );

        $form_data = array( 'competition_id' => '1', 'season' => '2025' );
        $command   = new Edit_Competition_Season_Command(
            competition_id: 1,
            season: '2025',
            season_data: array( 'entry_events' => 'invalid_format' ),
            form_data: $form_data,
        );

        $handler = $this->create_handler();
        $result  = $handler->handle_edit_season( $command );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'invalid_entry_events_format', $result->message );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'entry_events' => 'invalid_entry_events_format' ), $result->flash_data['errors'] );
        self::assertSame( $form_data, $result->flash_data['form_data'] );
    }

    public function test_handle_edit_season_dates_validation_failure_returns_flash_data(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::once() )
            ->method( 'season' )
            ->with( '2025' )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( false );

        $competition = new Competition( 'League 1', 'league', 'open', null, array(), 1 );
        $this->competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willReturn( $competition );

        $dates_validator = $this->createMock( Competition_Season_Config_Validator_Interface::class );
        $dates_validator->method( 'season' )->willReturnSelf();
        $dates_validator->method( 'grade' )->willReturnSelf();
        $dates_validator->method( 'date' )->willReturnSelf();
        $dates_validator->method( 'max_teams' )->willReturnSelf();
        $dates_validator->method( 'teams_per_club' )->willReturnSelf();
        $dates_validator->method( 'teams_prom_relg' )->willReturnSelf();
        $dates_validator->method( 'lowest_promotion' )->willReturnSelf();
        $dates_validator->method( 'num_match_days' )->willReturnSelf();
        $dates_validator->method( 'venue' )->willReturnSelf();
        $dates_validator->method( 'match_date_option' )->willReturnSelf();
        $dates_validator->method( 'fixture_type' )->willReturnSelf();
        $dates_validator->method( 'round_length' )->willReturnSelf();
        $dates_validator->method( 'fixture_gap' )->willReturnSelf();
        $dates_validator->method( 'filler_weeks' )->willReturnSelf();
        $dates_validator->method( 'fees' )->willReturnSelf();
        $dates_validator->expects( self::once() )
            ->method( 'has_errors' )
            ->willReturn( true );

        $details           = new \stdClass();
        $details->error    = true;
        $details->err_flds = array( 'date_start' );
        $details->err_codes   = array( 'date_must_be_set' );
        $details->err_context = array( array( 'type' => 'start' ) );
        $dates_validator->expects( self::once() )
            ->method( 'get_details' )
            ->willReturn( $details );

        $validator_factory = $this->createMock( Competition_Config_Validator_Factory_Interface::class );
        $validator_factory->expects( self::exactly( 2 ) )
            ->method( 'create' )
            ->willReturnOnConsecutiveCalls( $this->validator, $dates_validator );

        $form_data = array( 'competition_id' => '1', 'season' => '2025' );
        $command   = new Edit_Competition_Season_Command(
            competition_id: 1,
            season: '2025',
            season_data: array(
                'name'              => '2025',
                'grade'             => null,
                'date_open'         => null,
                'date_end'          => null,
                'date_closing'      => null,
                'date_start'        => 'invalid-date',
                'max_teams'         => null,
                'teams_per_club'    => null,
                'teams_prom_relg'   => null,
                'lowest_promotion'  => null,
                'num_match_days'    => null,
                'fixed_match_dates' => null,
                'home_away'         => null,
                'round_length'      => null,
                'home_away_diff'    => null,
                'filler_weeks'      => null,
                'fee_lead_time'     => null,
                'fee_competition'   => null,
                'fee_event'         => null,
            ),
            form_data: $form_data,
        );

        $handler = new Competition_Season_Handler(
            $this->competition_service,
            $this->finance_service,
            $this->season_service,
            $this->event_repository,
            $validator_factory,
            new Wp_Scheduler(),
            new \Racketmanager\Tests\Support\Null_Logger(),
            new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager(),
        );
        $result  = $handler->handle_edit_season( $command );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'errors_found', $result->message );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'date_start' => 'date_must_be_set' ), $result->flash_data['errors'] );
        self::assertSame( array( 'date_start' => array( 'type' => 'start' ) ), $result->flash_data['error_context'] );
        self::assertSame( $form_data, $result->flash_data['form_data'] );
    }

    public function test_handle_edit_season_success_with_updates(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::once() )
            ->method( 'season' )
            ->with( '2025' )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( false );

        $season_array = array(
            'name'              => '2025',
            'grade'             => null,
            'date_open'         => null,
            'date_end'          => null,
            'date_closing'      => null,
            'date_start'        => '2025-01-01',
            'max_teams'         => null,
            'teams_per_club'    => null,
            'teams_prom_relg'   => null,
            'lowest_promotion'  => null,
            'num_match_days'    => null,
            'fixed_match_dates' => null,
            'home_away'         => null,
            'round_length'      => 7,
            'home_away_diff'    => null,
            'filler_weeks'      => null,
            'fee_lead_time'     => null,
            'fee_competition'   => null,
            'fee_event'         => null,
        );

        $competition = new Competition( 'League 1', 'league', 'open', array( '2025' => $season_array ), null, 1 );

        $this->competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willReturn( $competition );
        $this->competition_service->expects( self::once() )
            ->method( 'get_events_for_competition' )
            ->with( 1 )
            ->willReturn( array() );
        $this->competition_service->expects( self::once() )
            ->method( 'update_season' )
            ->willReturn( true );

        $dates_validator = $this->createMock( Competition_Season_Config_Validator_Interface::class );
        $dates_validator->method( 'season' )->willReturnSelf();
        $dates_validator->method( 'grade' )->willReturnSelf();
        $dates_validator->method( 'date' )->willReturnSelf();
        $dates_validator->method( 'max_teams' )->willReturnSelf();
        $dates_validator->method( 'teams_per_club' )->willReturnSelf();
        $dates_validator->method( 'teams_prom_relg' )->willReturnSelf();
        $dates_validator->method( 'lowest_promotion' )->willReturnSelf();
        $dates_validator->method( 'num_match_days' )->willReturnSelf();
        $dates_validator->method( 'venue' )->willReturnSelf();
        $dates_validator->method( 'match_date_option' )->willReturnSelf();
        $dates_validator->method( 'fixture_type' )->willReturnSelf();
        $dates_validator->method( 'round_length' )->willReturnSelf();
        $dates_validator->method( 'fixture_gap' )->willReturnSelf();
        $dates_validator->method( 'filler_weeks' )->willReturnSelf();
        $dates_validator->method( 'fees' )->willReturnSelf();
        $dates_validator->expects( self::once() )
            ->method( 'has_errors' )
            ->willReturn( false );

        $validator_factory = $this->createMock( Competition_Config_Validator_Factory_Interface::class );
        $validator_factory->expects( self::exactly( 2 ) )
            ->method( 'create' )
            ->willReturnOnConsecutiveCalls( $this->validator, $dates_validator );

        $form_data = array( 'competition_id' => '1', 'season' => '2025' );
        $command   = new Edit_Competition_Season_Command(
            competition_id: 1,
            season: '2025',
            season_data: array(
                'name'              => '2025',
                'grade'             => null,
                'date_open'         => null,
                'date_end'          => null,
                'date_closing'      => null,
                'date_start'        => '2025-05-01',
                'max_teams'         => null,
                'teams_per_club'    => null,
                'teams_prom_relg'   => null,
                'lowest_promotion'  => null,
                'num_match_days'    => null,
                'fixed_match_dates' => null,
                'home_away'         => null,
                'round_length'      => 7,
                'home_away_diff'    => null,
                'filler_weeks'      => null,
                'fee_lead_time'     => null,
                'fee_competition'   => null,
                'fee_event'         => null,
            ),
            form_data: $form_data,
        );

        $handler = new Competition_Season_Handler(
            $this->competition_service,
            $this->finance_service,
            $this->season_service,
            $this->event_repository,
            $validator_factory,
            new Wp_Scheduler(),
            new \Racketmanager\Tests\Support\Null_Logger(),
            new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager(),
        );
        $result  = $handler->handle_edit_season( $command );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( 'season_updated', $result->message );
        self::assertSame( array( 'season' => '2025', 'view' => 'modify' ), $result->query_params );
    }

    public function test_handle_edit_season_no_updates_returns_warning(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::once() )
            ->method( 'season' )
            ->with( '2025' )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( false );

        $season_array = array(
            'name'              => '2025',
            'grade'             => null,
            'date_open'         => null,
            'date_end'          => null,
            'date_closing'      => null,
            'date_start'        => '2025-05-01',
            'max_teams'         => null,
            'teams_per_club'    => null,
            'teams_prom_relg'   => null,
            'lowest_promotion'  => null,
            'num_match_days'    => null,
            'fixed_match_dates' => null,
            'home_away'         => null,
            'round_length'      => 7,
            'home_away_diff'    => null,
            'filler_weeks'      => null,
            'fee_lead_time'     => null,
            'fee_competition'   => null,
            'fee_event'         => null,
        );

        $competition = new Competition( 'League 1', 'league', 'open', array( '2025' => $season_array ), null, 1 );

        $this->competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willReturn( $competition );

        $dates_validator = $this->createMock( Competition_Season_Config_Validator_Interface::class );
        $dates_validator->method( 'season' )->willReturnSelf();
        $dates_validator->method( 'grade' )->willReturnSelf();
        $dates_validator->method( 'date' )->willReturnSelf();
        $dates_validator->method( 'max_teams' )->willReturnSelf();
        $dates_validator->method( 'teams_per_club' )->willReturnSelf();
        $dates_validator->method( 'teams_prom_relg' )->willReturnSelf();
        $dates_validator->method( 'lowest_promotion' )->willReturnSelf();
        $dates_validator->method( 'num_match_days' )->willReturnSelf();
        $dates_validator->method( 'venue' )->willReturnSelf();
        $dates_validator->method( 'match_date_option' )->willReturnSelf();
        $dates_validator->method( 'fixture_type' )->willReturnSelf();
        $dates_validator->method( 'round_length' )->willReturnSelf();
        $dates_validator->method( 'fixture_gap' )->willReturnSelf();
        $dates_validator->method( 'filler_weeks' )->willReturnSelf();
        $dates_validator->method( 'fees' )->willReturnSelf();
        $dates_validator->expects( self::once() )
            ->method( 'has_errors' )
            ->willReturn( false );

        $validator_factory = $this->createMock( Competition_Config_Validator_Factory_Interface::class );
        $validator_factory->expects( self::exactly( 2 ) )
            ->method( 'create' )
            ->willReturnOnConsecutiveCalls( $this->validator, $dates_validator );

        $form_data = array( 'competition_id' => '1', 'season' => '2025' );
        $command   = new Edit_Competition_Season_Command(
            competition_id: 1,
            season: '2025',
            season_data: array(
                'name'              => '2025',
                'grade'             => null,
                'date_open'         => null,
                'date_end'          => null,
                'date_closing'      => null,
                'date_start'        => '2025-05-01',
                'max_teams'         => null,
                'teams_per_club'    => null,
                'teams_prom_relg'   => null,
                'lowest_promotion'  => null,
                'num_match_days'    => null,
                'fixed_match_dates' => null,
                'home_away'         => null,
                'round_length'      => 7,
                'home_away_diff'    => null,
                'filler_weeks'      => null,
                'fee_lead_time'     => null,
                'fee_competition'   => null,
                'fee_event'         => null,
            ),
            form_data: $form_data,
        );

        $handler = new Competition_Season_Handler(
            $this->competition_service,
            $this->finance_service,
            $this->season_service,
            $this->event_repository,
            $validator_factory,
            new Wp_Scheduler(),
            new \Racketmanager\Tests\Support\Null_Logger(),
            new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager(),
        );
        $result  = $handler->handle_edit_season( $command );

        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
        self::assertSame( 'no_updates', $result->message );
        self::assertSame( array( 'season' => '2025', 'view' => 'modify' ), $result->query_params );
    }
}
