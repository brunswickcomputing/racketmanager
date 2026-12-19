<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Admin\Competition;

use Racketmanager\Application\Admin\DTO\Admin_Message_Item;
use Racketmanager\Application\Admin\DTO\Admin_Message_List;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Application\Admin\Commands\Competition_Handler;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Updated_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Services\Admin\Competition\Competition_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

require_once __DIR__ . '/../../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Competition_Action_Dispatcher_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private function create_dispatcher(
        Competition_Service $competition_service,
        Action_Guard_Interface $guard,
        ?Event_Repository_Interface $repository = null,
        ?Competition_Handler $commands = null,
    ): Competition_Action_Dispatcher {
        $repo = $repository ?? $this->createStub( Event_Repository_Interface::class );
        return new Competition_Action_Dispatcher(
            $competition_service,
            $guard,
            $repo,
            $commands ?? new Competition_Handler( $competition_service, $competition_service, $repo )
        );
    }

    public function test_unhandled_action_returns_empty_dto(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );
        $guard->expects( self::never() )->method( 'assert_allowed' );

        $dispatcher = $this->create_dispatcher( $competition_service, $guard );
        $result     = $dispatcher->handle( array(), array() );

        self::assertNull( $result->message );
    }

    public function test_update_competition_config_guard_failure(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );
        $guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_manage-competition-config', 'edit_leagues' )
            ->willThrowException( new Invalid_Status_Exception( 'Forbidden' ) );

        $competition_service->expects( self::never() )->method( 'amend_details' );

        $dispatcher = $this->create_dispatcher( $competition_service, $guard );
        $result     = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            array(
                'updateCompetitionConfig' => '1',
                'competition_id'          => '1',
            )
        );

        self::assertSame( 'Forbidden', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    public function test_update_competition_config_mismatched_id(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );

        $competition_service->expects( self::never() )->method( 'amend_details' );

        $dispatcher = $this->create_dispatcher( $competition_service, $guard );
        $result     = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            array(
                'updateCompetitionConfig' => '1',
                'competition_id'          => '2',
            )
        );

        self::assertSame( 'invalid_competition_id', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    public function test_update_competition_config_success(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );

        $competition_service->expects( self::once() )
            ->method( 'amend_details' )
            ->with( 1, self::isObject() )
            ->willReturn( 1 );

        $dispatcher = $this->create_dispatcher( $competition_service, $guard );
        $result     = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            array(
                'updateCompetitionConfig' => '1',
                'competition_id'          => '1',
                'competition_title'       => 'Summer League',
                'type'                    => 'league',
            )
        );

        self::assertSame( 'competition_updated', $result->message );
        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
    }

    public function test_update_competition_config_no_updates(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );

        $competition_service->expects( self::once() )
            ->method( 'amend_details' )
            ->willReturn( 0 );

        $dispatcher = $this->create_dispatcher( $competition_service, $guard );
        $result     = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            array(
                'updateCompetitionConfig' => '1',
                'competition_id'          => '1',
            )
        );

        self::assertSame( 'no_updates', $result->message );
        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
    }

    public function test_update_competition_config_wp_error(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );

        $wp_error = new Validation_Failed_Exception( array( 'name' => 'Name is required' ) );
        $competition_service->expects( self::once() )
            ->method( 'amend_details' )
            ->willThrowException( $wp_error );

        $dispatcher = $this->create_dispatcher( $competition_service, $guard );
        $result     = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            array(
                'updateCompetitionConfig' => '1',
                'competition_id'          => '1',
            )
        );

        self::assertSame( 'error_with_competition_details', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame(
            array(
                'errors'    => array( 'name' => 'Name is required' ),
                'form_data' => array(),
            ),
            $result->flash_data
        );
    }

    public function test_update_competition_config_whitelists_form_data_and_excludes_nonces_and_secrets(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $guard               = $this->createStub( Action_Guard_Interface::class );

        $wp_error = new Validation_Failed_Exception( array( 'name' => 'Invalid name' ) );
        $competition_service->expects( self::once() )
            ->method( 'amend_details' )
            ->willThrowException( $wp_error );

        $dispatcher = $this->create_dispatcher( $competition_service, $guard );
        $result     = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            array(
                'updateCompetitionConfig'   => '1',
                'competition_id'            => '1',
                'racketmanager_nonce'       => 'secret_nonce_value',
                '_wpnonce'                  => 'another_nonce',
                'user_password'             => 'supersecret',
                'random_injected_param'     => 'malicious_payload',
                'competition_title'         => 'Premier League',
                'sport'                     => 'tennis',
                'grade'                     => 'A',
                'max_teams'                 => '16',
                'min_start_time_weekday'    => '18:00',
                'max_start_time_weekday'    => '21:00',
                'rules'                     => array(
                    'rule1' => ' 1 ',
                    'nested' => array(
                        'sub_key' => ' sub_value ',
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
        self::assertArrayNotHasKey( 'random_injected_param', $form_data );
        self::assertArrayNotHasKey( 'updateCompetitionConfig', $form_data );

        self::assertSame( 'Premier League', $form_data['competition_title'] );
        self::assertSame( 'tennis', $form_data['sport'] );
        self::assertSame( 'A', $form_data['grade'] );
        self::assertSame( '16', $form_data['max_teams'] );
        self::assertSame( '18:00', $form_data['min_start_time_weekday'] );
        self::assertSame( '21:00', $form_data['max_start_time_weekday'] );
        self::assertSame(
            array(
                'rule1'  => '1',
                'nested' => array(
                    'sub_key' => 'sub_value',
                ),
            ),
            $form_data['rules']
        );
    }

    public function test_update_competition_config_exceptions(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );

        $competition_service->expects( self::once() )
            ->method( 'amend_details' )
            ->willThrowException( new Competition_Not_Updated_Exception( 'Could not update' ) );

        $dispatcher = $this->create_dispatcher( $competition_service, $guard );
        $result     = $dispatcher->handle(
            array( 'competition_id' => '1' ),
            array(
                'updateCompetitionConfig' => '1',
                'competition_id'          => '1',
            )
        );

        self::assertSame( 'Could not update', $result->message );
        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
    }

    public function test_bulk_delete_events_no_action(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );

        $dispatcher = $this->create_dispatcher( $competition_service, $guard );
        $result     = $dispatcher->handle(
            array(),
            array(
                'doActionEvent' => '1',
            )
        );

        self::assertSame( 'No action specified', $result->message );
        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
        self::assertSame( 'events', $result->tab_override );
    }

    public function test_bulk_delete_events_empty_list(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );

        $dispatcher = $this->create_dispatcher( $competition_service, $guard );
        $result     = $dispatcher->handle(
            array(),
            array(
                'doActionEvent' => '1',
                'action'        => 'delete',
                'event'         => array(),
            )
        );

        self::assertSame( 'no_events_were_found_to_delete', $result->message );
        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
        self::assertSame( 'events', $result->tab_override );
    }

    public function test_bulk_delete_events_success(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );

        $event = Event::from_object(
            (object) array(
                'id'             => 5,
                'name'           => 'Men Singles',
                'type'           => 'singles',
                'competition_id' => 1,
            )
        );
        $repository = $this->createMock( Event_Repository_Interface::class );
        $repository->expects( self::once() )->method( 'find_by_id' )->with( 5 )->willReturn( $event );
        $competition_service->expects( self::once() )->method( 'delete_event' )->with( $event );

        $dispatcher = $this->create_dispatcher( $competition_service, $guard, $repository );
        $result     = $dispatcher->handle(
            array(),
            array(
                'doActionEvent' => '1',
                'action'        => 'delete',
                'event'         => array( '5' ),
            )
        );

        self::assertEquals( new Admin_Message_List( array( new Admin_Message_Item( Admin_Message::EVENT_DELETED, array( 'name' => 'Men Singles' ) ) ) ), $result->message );
        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( 'events', $result->tab_override );
    }

    public function test_bulk_delete_uses_injected_repository_instead_of_global_event_lookup(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $guard               = $this->createMock( Action_Guard_Interface::class );
        $repository          = $this->createMock( Event_Repository_Interface::class );
        $event               = Event::from_object( (object) array( 'id' => 905, 'name' => 'Repository Event', 'type' => 'singles', 'competition_id' => 1 ) );
        $GLOBALS['wp_stubs_events'][905] = Event::from_object( (object) array( 'id' => 905, 'name' => 'Wrong Global Event', 'type' => 'singles', 'competition_id' => 1 ) );

        $guard->expects( self::once() )->method( 'assert_allowed' )
            ->with( 'racketmanager_event_nonce', 'racketmanager_events-bulk', 'edit_leagues' );
        $repository->expects( self::once() )->method( 'find_by_id' )->with( 905 )->willReturn( $event );
        $competition_service->expects( self::once() )->method( 'delete_event' )->with( $event );

        $result = $this->create_dispatcher( $competition_service, $guard, $repository )->handle(
            array(),
            array( 'doActionEvent' => '1', 'action' => 'delete', 'event' => array( '905' ) )
        );

        self::assertEquals( new Admin_Message_List( array( new Admin_Message_Item( Admin_Message::EVENT_DELETED, array( 'name' => 'Repository Event' ) ) ) ), $result->message );
    }

    public function test_bulk_delete_events_reports_service_failure(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::once() )->method( 'delete_event' )
            ->willThrowException( new \RuntimeException( 'Fixture delete failed' ) );
        $event = Event::from_object( (object) array( 'id' => 58, 'name' => 'Women Singles', 'type' => 'singles', 'competition_id' => 1 ) );
        $repository = $this->createStub( Event_Repository_Interface::class );
        $repository->method( 'find_by_id' )->willReturn( $event );

        $result = $this->create_dispatcher( $competition_service, $this->createStub( Action_Guard_Interface::class ), $repository )->handle(
            array(),
            array( 'doActionEvent' => '1', 'action' => 'delete', 'event' => array( 58 ) )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertEquals( new Admin_Message_List( array( 'Fixture delete failed' ) ), $result->message );
        self::assertSame( 'events', $result->tab_override );
    }

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $GLOBALS['wpdb'] = new class() { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            public string $racketmanager_events = 'events';
            public $racketmanager = 'leagues';

            public function prepare( string $query, mixed ...$args ): string {
                return $query;
            }

            public function query( string $query ): int {
                return 1;
            }

            public function get_var( string $query ): int {
                return 0;
            }

            public function get_results( string $query ): array {
                return array();
            }
        };
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }
}
