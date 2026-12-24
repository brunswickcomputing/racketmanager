<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Controllers\Competition_Season_Modify_Admin_Controller;
use Racketmanager\Admin\Presenters\Admin_Competition_Page_Presenter;
use Racketmanager\Admin\View_Models\Season_Modify_Page_View_Model;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Services\Admin\Admin_Message_Service;
use Racketmanager\Services\Admin\Competition\Competition_Season_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition\Competition_Season_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Season_Service;
use stdClass;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Competition_Season_Modify_Admin_Controller_Test extends TestCase {

    private Competition_Service $competition_service;
    private Action_Guard_Interface $guard;
    private Competition_Season_Action_Dispatcher $dispatcher;
    private Admin_Competition_Page_Presenter $pages;
    private Competition_Season_Modify_Admin_Controller $controller;

    protected function setUp(): void {
        $this->competition_service = $this->createMock( Competition_Service::class );
        $this->guard               = $this->createMock( Action_Guard_Interface::class );
        $finance_service           = $this->createMock( Finance_Service::class );
        $season_service            = $this->createMock( Season_Service::class );
        $club_service        = $this->createMock( Club_Service::class );
        $club_service->method( 'get_clubs' )->willReturn( array() );
        $comp_season_service = $this->createMock( Competition_Season_Service::class );
        $event_repository    = $this->createMock( Event_Repository_Interface::class );

        $this->dispatcher = new Competition_Season_Action_Dispatcher(
            $this->competition_service,
            $finance_service,
            $this->guard,
            $comp_season_service,
            $event_repository,
            new \Racketmanager\Application\Admin\Commands\Competition_Season_Handler(
                $this->competition_service,
                $finance_service,
                $comp_season_service,
                $event_repository,
                new \Racketmanager\Services\Validator\Competition_Config_Validator_Factory( $this->competition_service ),
                new \Racketmanager\Infrastructure\Wordpress\Wp_Scheduler(),
                new \Racketmanager\Tests\Support\Null_Logger(),
                new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager()
            )
        );

        $this->pages = new Admin_Competition_Page_Presenter(
            $this->competition_service,
            $this->competition_service,
            $club_service,
            $season_service,
            $finance_service,
            new \Racketmanager\Infrastructure\Wordpress\Messages\Sport_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ),
            new \Racketmanager\Infrastructure\Wordpress\Messages\Point_Format_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ),
            new \Racketmanager\Admin\Presenters\Season_Modify_Form_Builder()
        );

        $this->controller = new Competition_Season_Modify_Admin_Controller(
            $this->competition_service,
            $this->dispatcher,
            $this->guard,
            $this->pages
        );
    }

    public function test_capability_check_fails(): void {
        $this->guard->expects( self::once() )
            ->method( 'assert_capability' )
            ->with( 'edit_seasons' )
            ->willThrowException( new Invalid_Status_Exception( 'Permission denied' ) );

        $this->expectException( Invalid_Status_Exception::class );
        $this->expectExceptionMessage( 'Permission denied' );

        $this->controller->season_modify_page( array(), array() );
    }

    public function test_missing_competition_id_throws(): void {
        $this->expectException( Competition_Not_Found_Exception::class );
        $this->expectExceptionMessage( 'Competition not found' );

        $this->controller->season_modify_page( array(), array() );
    }

    public function test_competition_not_found_throws(): void {
        $this->competition_service->expects( self::once() )
            ->method( 'get_by_id' )
            ->with( 99 )
            ->willThrowException( new Competition_Not_Found_Exception( 'Competition not found' ) );

        $this->expectException( Competition_Not_Found_Exception::class );
        $this->expectExceptionMessage( 'Competition not found' );

        $this->controller->season_modify_page( array( 'competition_id' => '99' ), array() );
    }

    public function test_edit_mode_with_no_seasons_throws(): void {
        $competition = $this->createStub( Competition::class );
        $competition->method( 'get_seasons' )->willReturn( array() );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $this->expectException( Season_Not_Found_Exception::class );
        $this->expectExceptionMessage( 'No seasons found' );

        $this->controller->season_modify_page(
            array( 'competition_id' => '1', 'season' => '2025' ),
            array()
        );
    }

    public function test_edit_mode_with_unknown_season_throws(): void {
        $competition = $this->createStub( Competition::class );
        $competition->method( 'get_seasons' )->willReturn( array( '2024' => array( 'name' => '2024' ) ) );
        $competition->method( 'get_season_by_name' )->willReturn( null );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $this->expectException( Season_Not_Found_Exception::class );
        $this->expectExceptionMessage( 'Season not found' );

        $this->controller->season_modify_page(
            array( 'competition_id' => '1', 'season' => '2025' ),
            array()
        );
    }

    public function test_get_new_season_page_returns_view_model_and_info_message(): void {
        $competition = $this->createStub( Competition::class );
        $competition->method( 'get_seasons' )->willReturn( array() );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $result = $this->controller->season_modify_page(
            array( 'competition_id' => '1' ),
            array()
        );

        self::assertArrayHasKey( 'view_model', $result );
        self::assertInstanceOf( Season_Modify_Page_View_Model::class, $result['view_model'] );
        self::assertSame( 'New season', $result['message'] );
        self::assertSame( 'info', $result['message_type'] );
    }

    public function test_get_new_season_page_does_not_override_message_when_flash_data_has_errors(): void {
        $competition = $this->createStub( Competition::class );
        $competition->method( 'get_seasons' )->willReturn( array() );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $flash_data = array(
            'errors'    => array( 'season' => 'Season is required', 'entry_events' => 'Invalid entry events format' ),
            'form_data' => array( 'max_teams' => '10' ),
        );

        $result = $this->controller->season_modify_page(
            array( 'competition_id' => '1' ),
            array(),
            $flash_data
        );

        self::assertArrayHasKey( 'view_model', $result );
        self::assertInstanceOf( Season_Modify_Page_View_Model::class, $result['view_model'] );
        self::assertArrayNotHasKey( 'message', $result );
        self::assertTrue( $result['view_model']->errors->has( 'season' ) );
        self::assertSame( 'Season is required', $result['view_model']->errors->message( 'season' ) );
        self::assertSame( 'Invalid entry events format', $result['view_model']->errors->message( 'entry_events' ) );
        self::assertSame( 10, $result['view_model']->current_season->max_teams );
    }

    public function test_get_new_season_page_does_not_override_message_when_flash_data_has_message(): void {
        $competition = $this->createStub( Competition::class );
        $competition->method( 'get_seasons' )->willReturn( array() );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $flash_data = array(
            'message' => 'Custom flash error message',
        );

        $result = $this->controller->season_modify_page(
            array( 'competition_id' => '1' ),
            array(),
            $flash_data
        );

        self::assertArrayHasKey( 'view_model', $result );
        self::assertArrayNotHasKey( 'message', $result );
    }

    public function test_get_new_season_page_does_not_override_message_when_message_service_has_message(): void {
        $competition = $this->createStub( Competition::class );
        $competition->method( 'get_seasons' )->willReturn( array() );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $message_service = new Admin_Message_Service( $this->createStub( \Racketmanager\Application\Admin\Ports\Flash_Message_Store_Interface::class ) );
        $message_service->set_message( 'Flash message already set in service', 'danger' );

        $controller = new Competition_Season_Modify_Admin_Controller(
            $this->competition_service,
            $this->dispatcher,
            $this->guard,
            $this->pages,
            $message_service
        );

        $result = $controller->season_modify_page(
            array( 'competition_id' => '1' ),
            array(),
            array()
        );

        self::assertArrayHasKey( 'view_model', $result );
        self::assertArrayNotHasKey( 'message', $result );
    }

    public function test_get_new_season_page_real_controller_to_presenter_handoff_with_flash_data(): void {
        $competition = $this->createStub( Competition::class );
        $competition->method( 'get_id' )->willReturn( 1 );
        $competition->method( 'get_seasons' )->willReturn( array() );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_events_for_competition' )->willReturn( array() );

        $flash_data = array(
            'form_data' => array(
                'season'          => 'Winter 2026',
                'venue'           => '12',
                'max_teams'       => '16',
                'grade'           => 'Premier',
                'homeAway'        => 'true',
                'fixedMatchDates' => 'true',
                'dateStart'       => '2026-10-01',
                'dateEnd'         => '2027-03-31',
            ),
            'errors'    => array(
                'date_start' => 'Start date is invalid',
            ),
        );

        $result = $this->controller->season_modify_page(
            array( 'competition_id' => '1' ),
            array(),
            $flash_data
        );

        self::assertArrayHasKey( 'view_model', $result );
        $vm = $result['view_model'];
        self::assertInstanceOf( Season_Modify_Page_View_Model::class, $vm );
        self::assertFalse( $vm->edit_mode );
        self::assertNotNull( $vm->current_season );
        self::assertSame( 'Winter 2026', $vm->current_season->name );
        self::assertSame( 12, $vm->current_season->venue );
        self::assertSame( 16, $vm->current_season->max_teams );
        self::assertSame( 'Premier', $vm->current_season->grade );
        self::assertTrue( $vm->current_season->home_away );
        self::assertTrue( $vm->current_season->fixed_match_dates );
        self::assertSame( '2026-10-01', $vm->current_season->date_start );
        self::assertSame( '2027-03-31', $vm->current_season->date_end );
        self::assertTrue( $vm->errors->has( 'date_start' ) );
        self::assertSame( 'Start date is invalid', $vm->errors->message( 'date_start' ) );
        self::assertArrayNotHasKey( 'message', $result );
    }

    public function test_post_add_season_modify_executes_cleanly_without_debug_call_or_undefined_function(): void {
        $this->guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_add-season', 'edit_seasons' );

        $competition = $this->createStub( Competition::class );
        $competition->method( 'get_id' )->willReturn( 1 );
        $this->competition_service->method( 'get_competition' )->willReturn( $competition );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $result = $this->controller->season_modify_page(
            array( 'competition_id' => '1' ),
            array(
                'addSeason'      => '1',
                'competition_id' => '1',
                'season'         => '2026',
            )
        );

        self::assertArrayHasKey( 'redirect', $result );
        self::assertStringContainsString( 'page=racketmanager-leagues', $result['redirect'] );
        self::assertArrayHasKey( 'message', $result );
        self::assertArrayHasKey( 'flash_data', $result );
    }

    public function test_get_edit_season_page_returns_view_model_without_info_message(): void {
        $competition = $this->createStub( Competition::class );
        $competition->method( 'get_id' )->willReturn( 1 );
        $competition->method( 'get_seasons' )->willReturn( array( 'Summer 2025' => array( 'name' => 'Summer 2025' ) ) );
        $competition->method( 'get_season_by_name' )->willReturn( array( 'name' => 'Summer 2025', 'entry_events' => null ) );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->expects( self::once() )->method( 'get_events_for_competition' )->with( 1, 'Summer 2025' )->willReturn( [ (object) [ 'id' => 10 ], (object) [ 'id' => 20 ] ] );

        $result = $this->controller->season_modify_page(
            array( 'competition_id' => '1', 'season' => 'Summer 2025' ),
            array()
        );

        self::assertArrayHasKey( 'view_model', $result );
        self::assertInstanceOf( Season_Modify_Page_View_Model::class, $result['view_model'] );
        self::assertArrayNotHasKey( 'message', $result );
        self::assertNull( $result['view_model']->current_season->entry_events );
        self::assertCount( 2, $result['view_model']->available_events );
    }

    protected function tearDown(): void {
        \Racketmanager\Admin\Controllers\Admin_Redirect_Url_Builder::set_resolver( null );
        parent::tearDown();
    }

    private function post_update_in_portal( string $section, ?\Racketmanager\Domain\Competition\Competition $competition ): array {
        $vars = new class( $section ) implements \Racketmanager\Application\Ports\Query_Vars_Interface {
            public function __construct( private string $section ) {}
            public function get( string $key, mixed $fallback = null ): mixed {
                return match ( $key ) {
                    'rm_manage'  => '1',
                    'rm_section' => $this->section,
                    default      => $fallback,
                };
            }
            public function has( string $key ): bool {
                return null !== $this->get( $key );
            }
            public function set( string $key, mixed $value ): void {}
            public function all(): array {
                return array();
            }
        };
        \Racketmanager\Admin\Controllers\Admin_Redirect_Url_Builder::set_resolver(
            new \Racketmanager\Infrastructure\Wordpress\Routing\Manage_Url_Resolver( new \Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper(), $vars )
        );

        $stub = $this->createStub( Competition::class );
        $stub->method( 'get_season_by_name' )->willReturn( array() );
        $this->competition_service->method( 'get_competition' )->willReturn( $stub );
        if ( null === $competition ) {
            $this->competition_service->method( 'get_by_id' )->willThrowException( new Competition_Not_Found_Exception( '1' ) );
        } else {
            $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        }

        return $this->controller->season_modify_page(
            array( 'competition_id' => '1', 'view' => 'modify' ),
            array( 'editSeason' => '1', 'competition_id' => '1', 'season' => '2025' )
        );
    }

    public function test_portal_cups_season_error_redirects_to_cups_modify(): void {
        $result = $this->post_update_in_portal( 'cups', null );
        self::assertSame( home_url( '/manage/cups/modify?competition_id=1' ), $result['redirect'] );
    }

    public function test_portal_leagues_season_error_redirects_to_leagues_modify(): void {
        $result = $this->post_update_in_portal( 'leagues', null );
        self::assertSame( home_url( '/manage/leagues/modify?competition_id=1' ), $result['redirect'] );
    }

    public function test_portal_unknown_section_uses_cup_type_hint(): void {
        $cup    = \Racketmanager\Tests\Helpers\Competition_Test_Factory::create( 1, 'Cup', \Racketmanager\Domain\Competition\Competition_Type::CUP );
        $result = $this->post_update_in_portal( '', $cup );
        self::assertSame( home_url( '/manage/cups/modify?competition_id=1' ), $result['redirect'] );
    }

    public function test_portal_unknown_section_missing_competition_still_redirects_with_message(): void {
        $result = $this->post_update_in_portal( '', null );
        self::assertSame( home_url( '/manage/leagues/modify?competition_id=1' ), $result['redirect'] );
        self::assertSame( 'competition_not_found', $result['message'] );
        self::assertTrue( $result['message_type'] );
        self::assertSame(
            array(
                'errors'        => array( 'competition' => 'competition_not_found' ),
                'form_data'     => array( 'competition_id' => '1', 'season' => '2025' ),
                'error_context' => array( 'competition' => array() ),
            ),
            $result['flash_data']
        );
    }

    public function test_post_season_modify_dispatches_and_redirects(): void {
        $this->guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_manage-season', 'edit_seasons' );

        $competition = $this->createStub( Competition::class );
        $competition->method( 'get_season_by_name' )->willReturn( array() );
        $this->competition_service->method( 'get_competition' )->willReturn( $competition );

        $result = $this->controller->season_modify_page(
            array( 'competition_id' => '1' ),
            array(
                'editSeason'     => '1',
                'competition_id' => '1',
                'season'         => '2025',
            )
        );

        self::assertArrayHasKey( 'redirect', $result );
        self::assertStringContainsString( 'page=racketmanager-leagues', $result['redirect'] );
        self::assertNotSame( '', strval( $result['message'] ) );
        self::assertArrayHasKey( 'message_type', $result );
    }

    public function test_post_season_modify_persists_entry_events(): void {
        $this->guard->method( 'assert_allowed' );

        $competition = \Racketmanager\Tests\Helpers\Competition_Test_Factory::create(
            id: 1,
            name: 'Test Tournament',
            type: \Racketmanager\Domain\Competition\Competition_Type::LEAGUE,
            seasons: [
                '2025' => [
                    'name'         => '2025',
                    'date_open'    => '2025-01-01',
                    'date_closing' => '2025-02-01',
                    'date_start'   => '2025-03-01',
                    'date_end'     => '2025-04-01',
                    'entry_events' => [ 10 ],
                ],
            ]
        );
        $this->competition_service->method( 'get_competition' )->willReturn( $competition );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_events_for_competition' )->willReturnCallback(
            static fn( $competition_id, $season = null ): array => null !== $season ? [ (object) [ 'id' => 10 ], (object) [ 'id' => 20 ] ] : [] // phpcs:ignore WordPress.CodeAnalysis.AssignmentInTernaryCondition.FoundInTernaryCondition
        );

        $updated_season = null;
        $this->competition_service->method( 'update_season' )->willReturnCallback(
            function ( $comp, $season ) use ( &$updated_season ) {
                $updated_season = $season;
                return true;
            }
        );

        $result = $this->controller->season_modify_page(
            [ 'competition_id' => '1' ],
            [
                'editSeason'             => '1',
                'competition_id'         => '1',
                'season'                 => '2025',
                'dateOpen'               => '2025-01-01',
                'dateClose'              => '2025-02-01',
                'dateStart'              => '2025-03-01',
                'dateEnd'                => '2025-04-01',
                'grade'                  => 'A',
                'max_teams'              => '10',
                'teams_per_club'         => '2',
                'teams_prom_relg'        => '2',
                'lowest_promotion'       => '1',
                'num_match_days'         => '10',
                'round_length'           => '7',
                'entry_events_submitted' => '1',
                'entry_events'           => [ '20' ],
            ]
        );

        self::assertNotNull( $updated_season );
        self::assertSame( [ 20 ], $updated_season['entry_events'] );
    }

    public function test_post_season_modify_with_all_checkboxes_unchecked_persists_empty_allowlist(): void {
        $this->guard->method( 'assert_allowed' );

        $competition = \Racketmanager\Tests\Helpers\Competition_Test_Factory::create(
            id: 1,
            name: 'Test Tournament',
            type: \Racketmanager\Domain\Competition\Competition_Type::LEAGUE,
            seasons: [
                '2025' => [
                    'name'         => '2025',
                    'date_open'    => '2025-01-01',
                    'date_closing' => '2025-02-01',
                    'date_start'   => '2025-03-01',
                    'date_end'     => '2025-04-01',
                    'entry_events' => [ 10 ],
                ],
            ]
        );
        $this->competition_service->method( 'get_competition' )->willReturn( $competition );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_events_for_competition' )->willReturnCallback(
            static fn( $competition_id, $season = null ): array => null !== $season ? [ (object) [ 'id' => 10 ] ] : [] // phpcs:ignore WordPress.CodeAnalysis.AssignmentInTernaryCondition.FoundInTernaryCondition
        );

        $updated_season = null;
        $this->competition_service->method( 'update_season' )->willReturnCallback(
            function ( $comp, $season ) use ( &$updated_season ) {
                $updated_season = $season;
                return true;
            }
        );

        $result = $this->controller->season_modify_page(
            [ 'competition_id' => '1' ],
            [
                'editSeason'             => '1',
                'competition_id'         => '1',
                'season'                 => '2025',
                'dateOpen'               => '2025-01-01',
                'dateClose'              => '2025-02-01',
                'dateStart'              => '2025-03-01',
                'dateEnd'                => '2025-04-01',
                'grade'                  => 'A',
                'max_teams'              => '10',
                'teams_per_club'         => '2',
                'teams_prom_relg'        => '2',
                'lowest_promotion'       => '1',
                'num_match_days'         => '10',
                'round_length'           => '7',
                'entry_events_submitted' => '1',
            ]
        );

        self::assertNotNull( $updated_season );
        self::assertSame( [], $updated_season['entry_events'] );
    }

    public function test_post_season_modify_persists_unchanged_entry_event_list(): void {
        $updated_season = $this->submit_season_edit( [ 10 ], true, [ '10' ] );

        self::assertNotNull( $updated_season );
        self::assertSame( [ 10 ], $updated_season['entry_events'] );
    }

    public function test_post_season_modify_without_allowlist_marker_preserves_null_configuration(): void {
        $updated_season = $this->submit_season_edit( null, false );

        self::assertNotNull( $updated_season );
        self::assertArrayHasKey( 'entry_events', $updated_season );
        self::assertNull( $updated_season['entry_events'] );
    }

    public function test_post_season_modify_rejects_entry_event_not_belonging_to_competition(): void {
        $this->guard->method( 'assert_allowed' );

        $competition = \Racketmanager\Tests\Helpers\Competition_Test_Factory::create(
            id: 1,
            name: 'Test League',
            type: \Racketmanager\Domain\Competition\Competition_Type::LEAGUE,
            seasons: [ 'Summer 2025' => [ 'name' => 'Summer 2025' ] ]
        );
        $this->competition_service->method( 'get_competition' )->willReturn( $competition );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->expects( self::once() )->method( 'get_events_for_competition' )->with( 1, 'Summer 2025' )->willReturn( [ (object) [ 'id' => 10 ] ] );

        $result = $this->controller->season_modify_page(
            [ 'competition_id' => '1' ],
            [
                'editSeason'             => '1',
                'competition_id'         => '1',
                'season'                 => 'Summer 2025',
                'dateOpen'               => '2025-01-01',
                'dateClose'              => '2025-02-01',
                'dateStart'              => '2025-03-01',
                'dateEnd'                => '2025-04-01',
                'entry_events_submitted' => '1',
                'entry_events'           => [ '999' ],
            ]
        );

        self::assertTrue( $result['message_type'] ); // In legacy admin format, true = error
        self::assertStringContainsString( 'entry_events_not_available', $result['message'] );
    }

    private function submit_season_edit( ?array $stored_entry_events, bool $submit_entry_events, array $entry_events = [] ): ?array {
        $this->guard->method( 'assert_allowed' );

        $competition = \Racketmanager\Tests\Helpers\Competition_Test_Factory::create(
            id: 1,
            name: 'Test League',
            type: \Racketmanager\Domain\Competition\Competition_Type::LEAGUE,
            seasons: [
                '2025' => [
                    'name'              => '2025',
                    'date_open'         => '2025-01-01',
                    'date_closing'      => '2025-02-01',
                    'date_start'        => '2025-03-01',
                    'date_end'          => '2025-04-01',
                    'max_teams'         => 10,
                    'teams_per_club'    => 2,
                    'teams_prom_relg'   => 2,
                    'lowest_promotion'  => 1,
                    'num_match_days'    => 10,
                    'round_length'      => 7,
                    'home_away_diff'    => 1,
                    'filler_weeks'      => 1,
                    'fixed_match_dates' => true,
                    'home_away'         => true,
                    'grade'             => 'B',
                    'entry_events'      => $stored_entry_events,
                ],
            ]
        );
        $this->competition_service->method( 'get_competition' )->willReturn( $competition );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_events_for_competition' )->willReturnCallback(
            static fn( $competition_id, $season = null ): array => null !== $season ? [ (object) [ 'id' => 10 ], (object) [ 'id' => 20 ] ] : [] // phpcs:ignore WordPress.CodeAnalysis.AssignmentInTernaryCondition.FoundInTernaryCondition
        );

        $updated_season = null;
        $this->competition_service->method( 'update_season' )->willReturnCallback(
            function ( $comp, $season ) use ( &$updated_season ) {
                $updated_season = $season;
                return true;
            }
        );

        $post = [
            'editSeason'        => '1',
            'competition_id'    => '1',
            'season'            => '2025',
            'dateOpen'          => '2025-01-01',
            'dateClose'         => '2025-02-01',
            'dateStart'         => '2025-03-01',
            'dateEnd'           => '2025-04-01',
            'grade'             => 'A',
            'max_teams'         => '10',
            'teams_per_club'    => '2',
            'teams_prom_relg'   => '2',
            'lowest_promotion'  => '1',
            'num_match_days'    => '10',
            'round_length'      => '7',
            'home_away_diff'    => '1',
            'filler_weeks'      => '1',
            'homeAway'          => 'true',
            'fixedMatchDates'   => 'true',
        ];
        if ( $submit_entry_events ) {
            $post['entry_events_submitted'] = '1';
            $post['entry_events']           = $entry_events;
        }

        $this->controller->season_modify_page( [ 'competition_id' => '1' ], $post );

        return $updated_season;
    }
}
