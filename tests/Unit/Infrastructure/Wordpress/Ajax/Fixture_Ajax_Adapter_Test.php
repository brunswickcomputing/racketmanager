<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Ajax;

use Exception;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\DTOs\Fixture_Details_DTO as App_Fixture_Details_DTO;
use Racketmanager\Application\Fixture\DTOs\Fixture_Header_Read_Model;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Details_Handler;
use Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Domain\DTO\Fixture\Fixture_Reset_Response;
use Racketmanager\Domain\DTO\Fixture\Team_Result_Response;
use Racketmanager\Domain\Enums\Fixture_Reset_Status;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Adapter;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Json_Result;
use Racketmanager\Presentation\Presenters\Fixture_Presenter;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Result_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
use Racketmanager\Domain\Communication\Ports\Results_Report_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Services\Competition\Knockout_Progression_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Application\Fixture\Ports\Fixture_Maintenance_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Manager_Interface;
use Racketmanager\Services\Fixture\Fixture_Detail_Service;
use Racketmanager\Services\Fixture\Fixture_Link_Service;
use Racketmanager\Services\Fixture\Fixture_Maintenance_Service;
use Racketmanager\Services\Fixture\Fixture_Permission_Service;
use Racketmanager\Services\Fixture\Fixture_Result_Manager;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Notification\Notification_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Result\Result_Reporting_Service;
use Racketmanager\Services\Result_Service;
use Racketmanager\Services\Settings_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Validator\Player_Validation_Service;
use Racketmanager\Services\Validator\Score_Validation_Service;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Tests\Helpers\Creates_Team_Match_Row_Presenter;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

class Fixture_Ajax_Adapter_Test extends TestCase {
    use Manages_Wordpress_Globals;
    use Creates_Team_Match_Row_Presenter;

    private MockObject|Security_Service_Interface $security_service;
    private MockObject|Json_Response_Factory_Interface $response_factory;
    private MockObject|Fixture_Detail_Service $fixture_detail_service;
    private MockObject|View_Renderer_Interface $view_renderer;
    private Fixture_Presenter $presenter;
    private Get_Fixture_Details_Handler $fixture_details_handler;
    private Fixture_Repository_Interface $fixture_repository;
    private Rubber_Repository_Interface $rubber_repository;
    private League_Repository_Interface $league_repository;
    private Event_Repository_Interface $event_repository;
    private Fixture_Maintenance_Service_Interface $fixture_maintenance_service;
    private Fixture_Result_Manager_Interface $fixture_result_manager;
    private Fixture_Ajax_Adapter $adapter;

    /**
     * @return void
     */
    public function test_print_match_card_fails_security_check(): void {
        $post = [ 'security' => 'invalid_nonce' ];

        $this->security_service
            ->expects( $this->once() )
            ->method( 'verify_nonce' )
            ->with( 'invalid_nonce', 'ajax-nonce' )
            ->willReturn( false );

        $this->fixture_detail_service
            ->expects( $this->never() )
            ->method( 'get_fixture_with_details' );

        $this->view_renderer
            ->expects( $this->never() )
            ->method( 'render_to_string' );

        $response = $this->adapter->print_match_card( $post );
        $data     = $response->get_content();

        $this->assertSame( 403, $response->get_status_code() );
        $this->assertIsArray( $data );
        $this->assertArrayHasKey( 'msg', $data );
        $this->assertStringContainsString( 'Security', $data['msg'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_print_match_card_missing_id(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [ 'racketmanager_nonce' => 'valid' ];

        $response = $this->adapter->print_match_card( $post );
        $data     = $response->get_content();
        $this->assertSame( 400, $response->get_status_code() );
        $this->assertStringContainsString( 'not supplied', $data['msg'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_print_match_card_not_found(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'racketmanager_nonce' => 'valid',
            'matchId'             => 123,
        ];

        $this->fixture_detail_service->expects( $this->once() )->method( 'get_fixture_with_details' )->with( 123 )->willReturn( null );

        $response = $this->adapter->print_match_card( $post );
        $data     = $response->get_content();
        $this->assertSame( 404, $response->get_status_code() );
        $this->assertStringContainsString( 'not found', $data['msg'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_print_match_card_success_no_rubbers(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'racketmanager_nonce' => 'valid',
            'matchId'             => 123,
        ];

        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_date' )->willReturn( '2026-10-18 19:30:00' );
        $league  = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'num_rubbers', 0 );

        $dto = new Fixture_Details_DTO( $fixture, $league, $this->createStub( Event::class ), $this->createStub( Competition::class ) );

        $this->fixture_detail_service->expects( $this->once() )->method( 'get_fixture_with_details' )->with( 123 )->willReturn( $dto );

        $this->view_renderer->expects( $this->once() )->method( 'render_to_string' )->with(
            'match/match-card',
            $this->callback(
                function ( $args ) use ( $dto, $fixture ) {
                    return $dto === $args['dto'] && $fixture === $args['match'] && '2026-10-18' === $args['date_display'];
                }
            )
        )->willReturn( 'Rendered Content' );

        $response = $this->adapter->print_match_card( $post );
        $this->assertSame( 'Rendered Content', $response->get_content() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_print_match_card_success_with_rubbers(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'racketmanager_nonce' => 'valid',
            'matchId'             => 123,
        ];

        $fixture = $this->getMockBuilder( Fixture::class )
            ->onlyMethods( [ 'get_date', 'get_rubbers' ] )
            ->getMock();
        $fixture->method( 'get_date' )->willReturn( '2026-10-18 19:30:00' );
        $fixture->expects( $this->once() )->method( 'get_rubbers' )->willReturn( [ 'rubber1' ] );

        $league = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'num_rubbers', 3 );

        $dto = new Fixture_Details_DTO( $fixture, $league, $this->createStub( Event::class ), $this->createStub( Competition::class ) );

        $this->fixture_detail_service->expects( $this->once() )->method( 'get_fixture_with_details' )->with( 123 )->willReturn( $dto );

        $this->view_renderer->expects( $this->once() )->method( 'render_to_string' )->with(
            'match/match-card-rubbers',
            $this->callback(
                function ( $args ) use ( $dto, $fixture ) {
                    return $dto === $args['dto'] && $fixture === $args['match'] && [ 'rubber1' ] === $fixture->rubbers && '2026-10-18' === $args['date_display'];
                }
            )
        )->willReturn( 'Rendered Rubbers Content' );

        $response = $this->adapter->print_match_card( $post );
        $this->assertSame( 'Rendered Rubbers Content', $response->get_content() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_update_fixture_result_fails_security_check(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );

        $response = $this->adapter->update_fixture_result( [] );
        $data     = $response->get_content();
        $this->assertSame( 403, $response->get_status_code() );
        $this->assertStringContainsString( 'Security', $data['msg'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_update_fixture_result_fixture_not_found(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'racketmanager_nonce' => 'valid',
            'current_match_id'    => 123,
        ];

        $fixture_repo = $this->createStub( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( null );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $response = $this->adapter->update_fixture_result( $post );
        $data     = $response->get_content();
        $this->assertSame( 404, $response->get_status_code() );
        $this->assertStringContainsString( 'not found', $data['msg'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_set_match_status_fails_security_check(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );

        $response = $this->adapter->set_fixture_status( [] );
        $data     = $response->get_content();
        $this->assertSame( 403, $response->get_status_code() );
        $this->assertStringContainsString( 'Security', $data['msg'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_set_match_status_invalid_data(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'racketmanager_nonce' => 'valid',
            'match_id'            => 0,
        ];

        $response = $this->adapter->set_fixture_status( $post );
        $data     = $response->get_content();
        $this->assertSame( 400, $response->get_status_code() );
        $this->assertNotEmpty( $data['err_msgs'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_match_status_options_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'security' => 'valid',
            'match_id' => 123,
            'modal'    => 'test-modal',
        ];

        $fixture     = $this->createStub( Fixture::class );
        $league      = $this->createStub( League::class );
        $event       = $this->createStub( Event::class );
        $competition = $this->createStub( Competition::class );
        $dto         = new Fixture_Details_DTO( $fixture, $league, $event, $competition );

        $this->fixture_detail_service->expects( $this->once() )->method( 'get_fixture_with_details' )->with( 123 )->willReturn( $dto );

        $this->view_renderer->expects( $this->once() )->method( 'render_to_string' )->with(
            'match/match-status-modal',
            $this->callback(
                function ( $vars ) use ( $dto ) {
                    return $dto === $vars['dto'] && 'test-modal' === $vars['modal'];
                }
            )
        )->willReturn( '<html lang="">modal content</html>' );

        $response = $this->adapter->fixture_status_options( $post );
        $this->assertSame( '<html lang="">modal content</html>', $response->get_content() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_match_status_options_fails_validation(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [ 'security' => 'valid' ];
        // Missing match_id and modal

        $response = $this->adapter->fixture_status_options( $post );
        $data     = $response->get_content();
        $this->assertSame( 400, $response->get_status_code() );
        $this->assertStringContainsString( 'Match id not found', $data['msg'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_match_status_options_match_not_found(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'security' => 'valid',
            'match_id' => 999,
            'modal'    => 'test-modal',
        ];

        $this->fixture_detail_service->method( 'get_fixture_with_details' )->willReturn( null );

        $response = $this->adapter->fixture_status_options( $post );
        $data     = $response->get_content();
        $this->assertSame( 404, $response->get_status_code() );
        $this->assertStringContainsString( 'not found', $data['msg'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_set_match_status_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'racketmanager_nonce' => 'valid',
            'match_id'            => 123,
            'score_status'        => 'walkover_player1',
            'modal'               => 'some_modal',
        ];

        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_home_team' )->willReturn( '1' );
        $fixture->method( 'get_away_team' )->willReturn( '2' );
        $fixture->method( 'get_league_id' )->willReturn( 456 );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $fixture );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $league      = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'num_rubbers', 3 );
        $league_repo = $this->createMock( League_Repository_Interface::class );
        $league_repo->expects( $this->once() )->method( 'find_by_id' )->with( 456 )->willReturn( $league );
        $this->adapter = $this->make_adapter(
            [
                'league_repository' => $league_repo,
            ]
        );

        $response = $this->adapter->set_fixture_status( $post );
        $data     = $response->get_content();
        $this->assertSame( 123, $data['match_id'] );
        $this->assertSame( 'walkover_player1', $data['match_status'] );
        $this->assertSame( 'some_modal', $data['modal'] );
        $this->assertSame( 3, $data['num_rubbers'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_set_match_rubber_status_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'racketmanager_nonce' => 'valid',
            'match_id'            => 123,
            'score_status'        => 'retired_player2',
            'rubber_number'       => 1,
        ];

        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_home_team' )->willReturn( '1' );
        $fixture->method( 'get_away_team' )->willReturn( '2' );
        $fixture->method( 'get_league_id' )->willReturn( 456 );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $fixture );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $league      = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'num_rubbers', 3 );
        $league_repo = $this->createMock( League_Repository_Interface::class );
        $league_repo->expects( $this->once() )->method( 'find_by_id' )->with( 456 )->willReturn( $league );
        $this->adapter = $this->make_adapter(
            [
                'league_repository' => $league_repo,
            ]
        );

        $response = $this->adapter->set_rubber_status( $post );
        $data     = $response->get_content();
        $this->assertSame( 123, $data['match_id'] );
        $this->assertSame( 1, $data['rubber_number'] );
        $this->assertSame( 'retired_player2', $data['match_status'] );
        $this->assertSame( 'retired_player2', $data['score_status'] );
        $this->assertSame( 3, $data['num_rubbers'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_match_rubber_status_options_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'security'  => 'valid',
            'rubber_id' => 456,
            'modal'     => 'rubberStatusModal',
        ];

        $rubber = new \Racketmanager\Domain\Fixture\Rubber();
        $rubber->set_match_id( 123 );
        $rubber_repo      = $this->createMock( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class );
        $rubber_repo->expects( $this->once() )->method( 'find_by_id' )->with( 456 )->willReturn( $rubber );
        $this->adapter = $this->make_adapter(
            [
                'rubber_repository' => $rubber_repo,
            ]
        );

        $league      = $this->createStub( League::class );
        $fixture     = $this->createStub( Fixture::class );
        $event       = $this->createStub( Event::class );
        $competition = $this->createStub( Competition::class );
        $dto         = new Fixture_Details_DTO( $fixture, $league, $event, $competition );

        $this->fixture_detail_service->expects( $this->once() )->method( 'get_fixture_with_details' )->with( 123 )->willReturn( $dto );

        $this->view_renderer->expects( $this->once() )->method( 'render_to_string' )->with(
            'match/rubber-status-modal',
            $this->callback(
                function ( $vars ) use ( $dto, $rubber ) {
                    return $dto === $vars['dto'] && $rubber === $vars['rubber'] && 'Not played' === $vars['not_played'];
                }
            )
        )->willReturn( '<html lang="">Modal Content</html>' );

        $response = $this->adapter->match_rubber_status_options( $post );
        $this->assertSame( '<html lang="">Modal Content</html>', $response->get_content() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_match_rubber_status_options_fails_validation(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [ 'security' => 'valid' ];
        // Missing rubber_id

        $this->view_renderer->expects( $this->once() )->method( 'render_to_string' )->with(
            'alert-modal',
            $this->callback(
                function ( $vars ) {
                    return isset( $vars['msg'] ) && 'danger' === $vars['class'];
                }
            )
        )->willReturn( 'ALERT: rubber_id is required' );

        $response = $this->adapter->match_rubber_status_options( $post );
        $this->assertSame( 400, $response->get_status_code() );
        $this->assertSame( 'ALERT: rubber_id is required', $response->get_content() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_match_rubber_status_options_security_fails(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );

        $this->view_renderer->expects( $this->once() )->method( 'render_to_string' )->with(
            'alert-modal',
            $this->callback(
                function ( $vars ) {
                    return 'Security check failed' === $vars['msg'] && 'danger' === $vars['class'];
                }
            )
        )->willReturn( 'ALERT: Security check failed' );

        $response = $this->adapter->match_rubber_status_options( [] );
        $this->assertSame( 403, $response->get_status_code() );
        $this->assertSame( 'ALERT: Security check failed', $response->get_content() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_match_rubber_status_options_rubber_not_found(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'security'  => 'valid',
            'rubber_id' => 999,
            'modal'     => 'someModal',
        ];

        $rubber_repo = $this->createMock( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class );
        $rubber_repo->expects( $this->once() )->method( 'find_by_id' )->with( 999 )->willReturn( null );
        $this->adapter = $this->make_adapter(
            [
                'rubber_repository' => $rubber_repo,
            ]
        );

        $this->view_renderer->expects( $this->once() )->method( 'render_to_string' )->with(
            'alert-modal',
            $this->callback(
                function ( $vars ) {
                    return 'Rubber not found' === $vars['msg'] && 'danger' === $vars['class'];
                }
            )
        )->willReturn( 'ALERT: Rubber not found' );

        $response = $this->adapter->match_rubber_status_options( $post );
        $this->assertSame( 404, $response->get_status_code() );
        $this->assertSame( 'ALERT: Rubber not found', $response->get_content() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_match_rubber_status_options_match_not_found(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'security'  => 'valid',
            'rubber_id' => 456,
            'modal'     => 'someModal',
        ];

        $rubber = new \Racketmanager\Domain\Fixture\Rubber();
        $rubber->set_match_id( 123 );
        $rubber_repo = $this->createMock( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class );
        $rubber_repo->expects( $this->once() )->method( 'find_by_id' )->with( 456 )->willReturn( $rubber );
        $this->adapter = $this->make_adapter(
            [
                'rubber_repository' => $rubber_repo,
            ]
        );

        $this->fixture_detail_service->expects( $this->once() )->method( 'get_fixture_with_details' )->willReturn( null );

        $this->view_renderer->expects( $this->once() )->method( 'render_to_string' )->with(
            'alert-modal',
            $this->callback(
                function ( $vars ) {
                    return 'Fixture not found' === $vars['msg'] && 'danger' === $vars['class'];
                }
            )
        )->willReturn( 'ALERT: Fixture not found' );

        $response = $this->adapter->match_rubber_status_options( $post );
        $this->assertSame( 404, $response->get_status_code() );
        $this->assertSame( 'ALERT: Fixture not found', $response->get_content() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_match_rubber_status_options_unexpected_error(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'security'  => 'valid',
            'rubber_id' => 456,
            'modal'     => 'someModal',
        ];

        $rubber = new \Racketmanager\Domain\Fixture\Rubber();
        $rubber->set_match_id( 123 );
        $rubber_repo = $this->createMock( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class );
        $rubber_repo->expects( $this->once() )->method( 'find_by_id' )->with( 456 )->willReturn( $rubber );
        $this->adapter = $this->make_adapter(
            [
                'rubber_repository' => $rubber_repo,
            ]
        );

        $this->fixture_detail_service->expects( $this->once() )->method( 'get_fixture_with_details' )->willThrowException( new Exception( 'Boom' ) );

        $this->view_renderer->expects( $this->once() )->method( 'render_to_string' )->with(
            'alert-modal',
            $this->callback(
                function ( $vars ) {
                    return 'An unexpected error occurred' === $vars['msg'] && 'danger' === $vars['class'];
                }
            )
        )->willReturn( 'ALERT: Unexpected' );

        $response = $this->adapter->match_rubber_status_options( $post );
        $this->assertSame( 500, $response->get_status_code() );
        $this->assertSame( 'ALERT: Unexpected', $response->get_content() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_show_match_option_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'match_id'            => 123,
            'modal'               => 'test-modal',
            'option'              => 'schedule_match',
            'racketmanager_nonce' => 'valid',
        ];

        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_date' )->willReturn( '2026-10-18 19:30:00' );
        $fixture->method( 'get_start_time' )->willReturn( '19:30' );
        $league = $this->createMock( League::class );
        $event = $this->createMock( Event::class );
        $competition = $this->createMock( Competition::class );

        $dto = new Fixture_Details_DTO(
            $fixture,
            $league,
            $event,
            $competition
        );

        $this->fixture_detail_service->expects( $this->once() )->method( 'get_fixture_with_details' )->with( 123 )->willReturn( $dto );

        $this->view_renderer->expects( $this->once() )->method( 'render_to_string' )
            ->with(
                'match/match-option-modal',
                $this->callback(
                    function ( $vars ) use ( $dto ) {
                        return $dto === $vars['dto'] && '(Re)schedule fixture' === $vars['title'] && 'setMatchDate' === $vars['action'] && 'datetime-local' === $vars['date_input_type'] && '2026-10-18 19:30:00' === $vars['date_input'];
                    }
                )
            )->willReturn( 'rendered content' );

        $response = $this->adapter->show_fixture_option( $post );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'rendered content', $response->get_content() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_show_fixture_option_anonymous_user_skips_membership_lookup(): void {
        $clubs = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( $this->never() )->method( 'is_player_in_club' );

        $this->assertFalse( $this->render_fixture_option_for_user( 0, $clubs ) );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_show_fixture_option_home_member_short_circuits_away_lookup(): void {
        $clubs = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( $this->once() )->method( 'is_player_in_club' )
            ->with( array( 'team' => 10, 'player' => 7, 'active' => true ) )->willReturn( true );

        $this->assertTrue( $this->render_fixture_option_for_user( 7, $clubs ) );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_show_fixture_option_selects_member_of_away_club(): void {
        $clubs = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( $this->exactly( 2 ) )->method( 'is_player_in_club' )
            ->willReturnCallback(
                static fn( array $args ): bool => array( 'team' => 20, 'player' => 7, 'active' => true ) === $args
            );

        $this->assertTrue( $this->render_fixture_option_for_user( 7, $clubs ) );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_show_fixture_option_does_not_select_nonmember(): void {
        $clubs = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( $this->exactly( 2 ) )->method( 'is_player_in_club' )->willReturn( false );

        $this->assertFalse( $this->render_fixture_option_for_user( 7, $clubs ) );
    }

    /**
     * Runs the schedule option modal for a fixture between teams 10 and 20.
     *
     * @param int                       $user_id Current user id.
     * @param Club_Repository_Interface $clubs   Club membership lookup.
     */
    private function render_fixture_option_for_user( int $user_id, Club_Repository_Interface $clubs ): bool {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $fixture = new Fixture();
        $fixture->set_home_team( '10' );
        $fixture->set_away_team( '20' );
        $fixture->set_date( '2026-10-18 19:30:00' );
        $dto = new Fixture_Details_DTO( $fixture, $this->createStub( League::class ), $this->createStub( Event::class ), $this->createStub( Competition::class ) );
        $this->fixture_detail_service->method( 'get_fixture_with_details' )->willReturn( $dto );
        $is_selected = null;
        $this->view_renderer->method( 'render_to_string' )->willReturnCallback(
            static function ( string $template, array $vars ) use ( &$is_selected, $dto ): string {
                self::assertSame( 'match/match-option-modal', $template );
                self::assertSame( $dto, $vars['dto'] );
                $is_selected = $vars['match_row']->is_selected;
                return 'rendered content';
            }
        );
        $current_user = $this->createStub( \Racketmanager\Application\Ports\Current_User_Interface::class );
        $current_user->method( 'id' )->willReturn( $user_id );
        $adapter = $this->make_adapter( [ 'club_repository' => $clubs, 'current_user' => $current_user ] );

        $response = $adapter->show_fixture_option( [ 'match_id' => 123, 'modal' => 'test-modal', 'option' => 'schedule_match', 'security' => 'valid' ] );

        $this->assertSame( 200, $response->get_status_code() );
        $this->assertIsBool( $is_selected );
        $this->assertFalse( property_exists( $dto, 'player_in_either_club' ) );
        return $is_selected;
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_update_match_header_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'match_id' => 123,
            'security' => 'valid',
        ];

        $fixture = $this->createStub( Fixture::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $fixture );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $dto = new App_Fixture_Details_DTO( $fixture );

        $fixture_details_handler = $this->createMock( Get_Fixture_Details_Handler::class );
        $fixture_details_handler->expects( $this->once() )->method( 'handle' )->willReturn( $dto );

        $presenter = $this->createMock( Fixture_Presenter::class );
        $header_model = $this->createStub( Fixture_Header_Read_Model::class );
        $presenter->expects( $this->once() )->method( 'map_to_header_read_model' )->with( $dto, false )->willReturn( $header_model );
        $presenter->expects( $this->once() )->method( 'render_header' )->willReturn( 'match header content' );

        $this->adapter = $this->make_adapter(
            [
                'presenter'                => $presenter,
                'fixture_details_handler'  => $fixture_details_handler,
            ]
        );

        $response = $this->adapter->update_fixture_header( $post );
        $this->assertSame( 200, $response->get_status_code(), 'Response status should be 200. Content: ' . wp_json_encode( $response->get_content() ) );
        $this->assertSame( 'match header content', $response->get_content() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_update_match_header_when_edit_mode_is_string_false_evaluates_to_false(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'match_id'  => 123,
            'security'  => 'valid',
            'edit_mode' => 'false',
        ];

        $fixture = $this->createStub( Fixture::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $fixture );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $dto = new App_Fixture_Details_DTO( $fixture );

        $fixture_details_handler = $this->createMock( Get_Fixture_Details_Handler::class );
        $fixture_details_handler->expects( $this->once() )->method( 'handle' )->willReturn( $dto );

        $presenter = $this->createMock( Fixture_Presenter::class );
        $header_model = $this->createStub( Fixture_Header_Read_Model::class );
        $presenter->expects( $this->once() )->method( 'map_to_header_read_model' )->with( $dto, false )->willReturn( $header_model );
        $presenter->expects( $this->once() )->method( 'render_header' )->willReturn( 'match header content' );

        $this->adapter = $this->make_adapter(
            [
                'presenter'               => $presenter,
                'fixture_details_handler' => $fixture_details_handler,
            ]
        );

        $response = $this->adapter->update_fixture_header( $post );
        $this->assertSame( 200, $response->get_status_code() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_update_match_header_when_edit_mode_is_string_true_evaluates_to_true(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'match_id'  => 123,
            'security'  => 'valid',
            'edit_mode' => 'true',
        ];

        $fixture = $this->createStub( Fixture::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $fixture );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $dto = new App_Fixture_Details_DTO( $fixture );

        $fixture_details_handler = $this->createMock( Get_Fixture_Details_Handler::class );
        $fixture_details_handler->expects( $this->once() )->method( 'handle' )->willReturn( $dto );

        $presenter = $this->createMock( Fixture_Presenter::class );
        $header_model = $this->createStub( Fixture_Header_Read_Model::class );
        $presenter->expects( $this->once() )->method( 'map_to_header_read_model' )->with( $dto, true )->willReturn( $header_model );
        $presenter->expects( $this->once() )->method( 'render_header' )->willReturn( 'match header content' );

        $this->adapter = $this->make_adapter(
            [
                'presenter'               => $presenter,
                'fixture_details_handler' => $fixture_details_handler,
            ]
        );

        $response = $this->adapter->update_fixture_header( $post );
        $this->assertSame( 200, $response->get_status_code() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_header_and_team_match_missing_nonce_ignore_request_global(): void {
        $_REQUEST = array( 'security' => 'global-valid', 'racketmanager_nonce' => 'global-valid' );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;

        $header_response = $this->adapter->update_fixture_header( array() );
        $team_response   = $this->adapter->update_team_match( array() );

        foreach ( array( $header_response, $team_response ) as $response ) {
            $this->assertSame( 403, $response->get_status_code() );
            $this->assertStringContainsString( 'problem with your request', $response->get_content()->msg );
        }
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_header_and_team_match_invalid_nonce_blocks_handler_and_returns_403(): void {
        $post_header = [
            'security' => 'invalid-header-token',
            'match_id' => 123,
        ];
        $post_team   = [
            'racketmanager_nonce' => 'invalid-team-token',
            'match_id'            => 123,
        ];

        $security_service = $this->createMock( Security_Service_Interface::class );
        $security_service->expects( $this->exactly( 2 ) )
            ->method( 'verify_nonce' )
            ->willReturnMap(
                [
                    [ 'invalid-header-token', 'ajax-nonce', false ],
                    [ 'invalid-team-token', 'rubbers-match', false ],
                ]
            );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->never() )->method( 'find_by_id' );

        $result_manager = $this->createMock( Fixture_Result_Manager_Interface::class );
        $result_manager->expects( $this->never() )->method( 'handle_team_result_update' );
        $result_manager->expects( $this->never() )->method( 'handle_team_result_confirmation' );

        $adapter = $this->make_adapter(
            [
                'security_service'       => $security_service,
                'fixture_repository'     => $fixture_repo,
                'fixture_result_manager' => $result_manager,
            ]
        );

        $header_response = $adapter->update_fixture_header( $post_header );
        $team_response   = $adapter->update_team_match( $post_team );

        foreach ( [ $header_response, $team_response ] as $response ) {
            $this->assertSame( 403, $response->get_status_code() );
            $this->assertStringContainsString( 'expired or is invalid', $response->get_content()->msg );
        }
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_set_match_date_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'racketmanager_nonce' => 'valid',
            'match_id'            => 123,
            'modal'               => 'test-modal',
            'schedule-date'       => '2023-10-10',
        ];

        $match = new Fixture();
        $match->set_id( 123 );
        $match->set_date( '2023-10-09' );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $match );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $maintenance_service = $this->createMock( Fixture_Maintenance_Service::class );
        $maintenance_service->expects( $this->once() )->method( 'update_fixture_date' )->with( 123, '2023-10-10', '2023-10-09' )->willReturn( true );
        $maintenance_service->expects( $this->once() )->method( 'update_fixture_status' )->with( 123, 5 );
        $this->adapter = $this->make_adapter(
            [
                'fixture_maintenance_service' => $maintenance_service,
            ]
        );

        $response = $this->adapter->set_fixture_date( $post );
        $this->assertSame( 200, $response->get_status_code(), 'Response should be 200, content: ' . wp_json_encode( $response->get_content() ) );
        $data = $response->get_content();
        $this->assertSame( 'Match schedule updated', $data['msg'] );
        $this->assertSame( 123, $data['match_id'] );
        $this->assertSame( '2023-10-10', $data['schedule_date'] );
        $this->assertSame( 'Tue 10 Oct', $data['schedule_date_formated'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_set_match_date_with_time_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'racketmanager_nonce' => 'valid',
            'match_id'            => 123,
            'modal'               => 'test-modal',
            'schedule-date'       => '2026-10-10 19:30:00',
        ];

        $match = new Fixture();
        $match->set_id( 123 );
        $match->set_date( '2026-10-09 18:00:00' );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $match );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $maintenance_service = $this->createMock( Fixture_Maintenance_Service::class );
        $maintenance_service->expects( $this->once() )->method( 'update_fixture_date' )->with( 123, '2026-10-10 19:30:00', '2026-10-09 18:00:00' )->willReturn( true );
        $maintenance_service->expects( $this->once() )->method( 'update_fixture_status' )->with( 123, 5 );
        $this->adapter = $this->make_adapter(
            [
                'fixture_maintenance_service' => $maintenance_service,
            ]
        );

        $response = $this->adapter->set_fixture_date( $post );
        $this->assertSame( 200, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertSame( 'Match schedule updated', $data['msg'] );
        $this->assertSame( 123, $data['match_id'] );
        $this->assertSame( '2026-10-10 19:30:00', $data['schedule_date'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_set_match_date_repository_failure_returns_error(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'racketmanager_nonce' => 'valid',
            'match_id'            => 123,
            'modal'               => 'test-modal',
            'schedule-date'       => '2026-10-10 19:30:00',
        ];

        $match = new Fixture();
        $match->set_id( 123 );
        $match->set_date( '2026-10-09 18:00:00' );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $match );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $maintenance_service = $this->createMock( Fixture_Maintenance_Service::class );
        $maintenance_service->expects( $this->once() )->method( 'update_fixture_date' )->with( 123, '2026-10-10 19:30:00', '2026-10-09 18:00:00' )->willReturn( false );
        $maintenance_service->expects( $this->never() )->method( 'update_fixture_status' );
        $this->adapter = $this->make_adapter(
            [
                'fixture_maintenance_service' => $maintenance_service,
            ]
        );

        $response = $this->adapter->set_fixture_date( $post );
        $this->assertSame( 400, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertSame( 'Failed to update match schedule', $data['msg'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_set_match_date_invalid_date_format_returns_validation_error(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'racketmanager_nonce' => 'valid',
            'match_id'            => 123,
            'modal'               => 'test-modal',
            'schedule-date'       => 'garbage-date',
        ];

        $response = $this->adapter->set_fixture_date( $post );
        $this->assertSame( 400, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertContains( 'schedule-date', $data['err_flds'] );
        $this->assertContains( 'Invalid schedule date format', $data['err_msgs'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_set_match_date_when_date_not_changed_returns_validation_error(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'racketmanager_nonce' => 'valid',
            'match_id'            => 123,
            'modal'               => 'test-modal',
            'schedule-date'       => '2023-10-10',
        ];

        $match = new Fixture();
        $match->set_id( 123 );
        $match->set_date( '2023-10-10 00:00:00' );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $match );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $response = $this->adapter->set_fixture_date( $post );
        $this->assertSame( 400, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertContains( 'schedule-date', $data['err_flds'] );
        $this->assertContains( 'Date not changed', $data['err_msgs'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_set_match_date_with_time_when_date_and_time_not_changed_returns_validation_error(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'racketmanager_nonce' => 'valid',
            'match_id'            => 123,
            'modal'               => 'test-modal',
            'schedule-date'       => '2026-10-10T19:30',
        ];

        $match = new Fixture();
        $match->set_id( 123 );
        $match->set_date( '2026-10-10 19:30:00' );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $match );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $response = $this->adapter->set_fixture_date( $post );
        $this->assertSame( 400, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertContains( 'schedule-date', $data['err_flds'] );
        $this->assertContains( 'Date not changed', $data['err_msgs'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_switch_home_away_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'racketmanager_nonce' => 'valid',
            'match_id'            => 123,
            'modal'               => 'test-modal',
        ];

        $league = $this->getMockBuilder( League::class )->disableOriginalConstructor()->getMock();
        $league->method( 'get_event_id' )->willReturn( 456 );

        $event = $this->getMockBuilder( Event::class )->disableOriginalConstructor()->getMock();

        $match = $this->getMockBuilder( Fixture::class )->disableOriginalConstructor()->getMock();
        $match->method( 'get_id' )->willReturn( 123 );
        $match->method( 'get_home_team' )->willReturn( '1' );
        $match->method( 'get_away_team' )->willReturn( '2' );
        $match->method( 'get_season' )->willReturn( '2023' );
        $match->method( 'get_match_day' )->willReturn( 1 );
        $match->method( 'get_league_id' )->willReturn( 789 );

        $dto = new Fixture_Details_DTO(
            $match,
            $league,
            $this->createStub( Event::class ),
            $this->createStub( Competition::class ),
            link: 'https://example.com'
        );

        $this->fixture_detail_service->expects( $this->once() )->method( 'get_fixture_with_details' )->with( 123 )->willReturn( $dto );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $match );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $league_repo = $this->createMock( League_Repository_Interface::class );
        $league_repo->expects( $this->once() )->method( 'find_by_id' )->with( 789 )->willReturn( $league );
        $this->adapter = $this->make_adapter(
            [
                'league_repository' => $league_repo,
            ]
        );

        $event_repo = $this->createMock( Event_Repository_Interface::class );
        $event_repo->expects( $this->once() )->method( 'find_by_id' )->with( 456 )->willReturn( $event );
        $this->adapter = $this->make_adapter(
            [
                'event_repository' => $event_repo,
            ]
        );

        $event->expects( $this->once() )->method( 'get_season_by_name' )->with( '2023' )->willReturn(
            [
                'match_dates' => [ '2023-10-10' ],
            ]
        );

        $maintenance_service = $this->createMock( Fixture_Maintenance_Service::class );
        $maintenance_service->expects( $this->once() )->method( 'update_fixture_date' )->with( 123, '2023-10-10' );
        $maintenance_service->expects( $this->once() )->method( 'update_fixture_teams' )->with( 123, '2', '1' );
        $this->adapter = $this->make_adapter(
            [
                'fixture_maintenance_service' => $maintenance_service,
            ]
        );

        $response = $this->adapter->switch_home_away( $post );
        $this->assertSame( 200, $response->get_status_code(), 'Response should be 200, content: ' . wp_json_encode( $response->get_content() ) );
        $data = $response->get_content();
        $this->assertSame( 'Home and away teams switched', $data['msg'] );
        $this->assertSame( 123, $data['match_id'] );
        $this->assertSame( '', $data['link'] );
        $this->assertSame( 'test-modal', $data['modal'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_switch_home_away_preserves_scheduled_start_time(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'racketmanager_nonce' => 'valid',
            'match_id'            => 123,
            'modal'               => 'test-modal',
        ];

        $league = $this->getMockBuilder( League::class )->disableOriginalConstructor()->getMock();
        $league->method( 'get_event_id' )->willReturn( 456 );

        $event = $this->getMockBuilder( Event::class )->disableOriginalConstructor()->getMock();

        $match = $this->getMockBuilder( Fixture::class )->disableOriginalConstructor()->getMock();
        $match->method( 'get_id' )->willReturn( 123 );
        $match->method( 'get_home_team' )->willReturn( '1' );
        $match->method( 'get_away_team' )->willReturn( '2' );
        $match->method( 'get_season' )->willReturn( '2023' );
        $match->method( 'get_match_day' )->willReturn( 1 );
        $match->method( 'get_league_id' )->willReturn( 789 );
        $match->method( 'get_start_time' )->willReturn( '19:30' );

        $dto = new Fixture_Details_DTO(
            $match,
            $league,
            $this->createStub( Event::class ),
            $this->createStub( Competition::class ),
            link: 'https://example.com'
        );

        $this->fixture_detail_service->expects( $this->once() )->method( 'get_fixture_with_details' )->with( 123 )->willReturn( $dto );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $match );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $league_repo = $this->createMock( League_Repository_Interface::class );
        $league_repo->expects( $this->once() )->method( 'find_by_id' )->with( 789 )->willReturn( $league );
        $this->adapter = $this->make_adapter(
            [
                'league_repository' => $league_repo,
            ]
        );

        $event_repo = $this->createMock( Event_Repository_Interface::class );
        $event_repo->expects( $this->once() )->method( 'find_by_id' )->with( 456 )->willReturn( $event );
        $this->adapter = $this->make_adapter(
            [
                'event_repository' => $event_repo,
            ]
        );

        $event->expects( $this->once() )->method( 'get_season_by_name' )->with( '2023' )->willReturn(
            [
                'match_dates' => [ '2023-10-10' ],
            ]
        );

        $maintenance_service = $this->createMock( Fixture_Maintenance_Service::class );
        $maintenance_service->expects( $this->once() )->method( 'update_fixture_date' )->with( 123, '2023-10-10 19:30:00' );
        $maintenance_service->expects( $this->once() )->method( 'update_fixture_teams' )->with( 123, '2', '1' );
        $this->adapter = $this->make_adapter(
            [
                'fixture_maintenance_service' => $maintenance_service,
            ]
        );

        $response = $this->adapter->switch_home_away( $post );
        $this->assertSame( 200, $response->get_status_code() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_reset_match_result_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'racketmanager_nonce' => 'valid',
            'match_id'            => 123,
            'modal'               => 'test-modal',
        ];

        $fixture = new Fixture();
        $fixture->set_id( 123 );
        $fixture->set_league_id( 1 );

        $fixture_repo    = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $fixture );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $result_response = new Fixture_Reset_Response( 123, Fixture_Reset_Status::SUCCESS_DIVISION_RESET );
        $result_manager  = $this->getMockBuilder( Fixture_Result_Manager::class )->disableOriginalConstructor()->getMock();
        $result_manager->expects( $this->once() )->method( 'reset_result' )->with( $fixture )->willReturn( $result_response );
        $this->adapter = $this->make_adapter(
            [
                'fixture_result_manager' => $result_manager,
            ]
        );

        $response = $this->adapter->reset_fixture_result( $post );
        $this->assertSame( 200, $response->get_status_code(), 'Response should be 200, content: ' . wp_json_encode( $response->get_content() ) );
        $data = $response->get_content();
        $this->assertSame( 123, $data['match_id'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_update_team_match_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;
        $post = [
            'racketmanager_nonce' => 'valid',
            'current_match_id'    => 123,
            'updateRubber'        => 'results',
        ];

        $fixture = new Fixture();
        $fixture->set_id( 123 );
        $fixture->set_league_id( 1 );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 123 )->willReturn( $fixture );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $result_manager  = $this->getMockBuilder( Fixture_Result_Manager::class )->disableOriginalConstructor()->getMock();
        $result_response = new Team_Result_Response( [ 'msg' => 'Fixture details updated' ] );
        $result_manager->method( 'handle_team_result_update' )->willReturn( $result_response );
        $this->adapter = $this->make_adapter(
            [
                'fixture_result_manager' => $result_manager,
            ]
        );

        $response = $this->adapter->update_team_match( $post );
        $this->assertSame( 200, $response->get_status_code(), 'Response should be 200, content: ' . wp_json_encode( $response->get_content() ) );
        $data = (array) $response->get_content();
        $this->assertSame( 'Fixture details updated', $data['msg'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_logged_out(): void {
        $response = $this->adapter->logged_out();
        $this->assertSame( 401, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertIsArray( $data );
        $this->assertStringContainsString( 'Must be logged in', $data[0] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_logged_out_modal(): void {
        $response = $this->adapter->logged_out_modal();
        $this->assertSame( 401, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertIsArray( $data );
        $this->assertStringContainsString( 'Must be logged in', $data[0] );
        $this->assertStringContainsString( 'alert', $data[1] );
    }

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $this->security_service = $this->createMock( Security_Service_Interface::class );
        $this->response_factory = $this->createStub( Json_Response_Factory_Interface::class );

        $this->response_factory->method( 'create_success_response' )->willReturnCallback(
            function ( $data, $status = null ) {
                return new Json_Result( $data, $status );
            }
        );
        $this->response_factory->method( 'create_error_response' )->willReturnCallback(
            function ( $data, $status = null ) {
                return new Json_Result( $data, $status );
            }
        );
        $this->response_factory->method( 'create_raw_response' )->willReturnCallback(
            function ( $content, $status = null ) {
                return new Json_Result( $content, $status );
            }
        );

        $this->fixture_detail_service        = $this->createMock( Fixture_Detail_Service::class );
        $this->view_renderer                 = $this->createMock( View_Renderer_Interface::class );
        $link_service                        = $this->createStub( Fixture_Link_Service::class );
        $option_gateway                      = $this->createStub( \Racketmanager\Application\Ports\Option_Gateway_Interface::class );
        $this->presenter                     = new Fixture_Presenter( $link_service, $option_gateway, $this->view_renderer, team_match_row_presenter: $this->create_team_match_row_presenter() );
        $this->fixture_details_handler       = $this->createStub( Get_Fixture_Details_Handler::class );
        $this->fixture_repository            = $this->createStub( Fixture_Repository_Interface::class );
        $this->rubber_repository             = $this->createStub( Rubber_Repository_Interface::class );
        $this->league_repository             = $this->createStub( League_Repository_Interface::class );
        $this->event_repository              = $this->createStub( Event_Repository_Interface::class );
        $this->fixture_maintenance_service   = $this->createStub( Fixture_Maintenance_Service_Interface::class );
        $this->fixture_result_manager        = $this->createStub( Fixture_Result_Manager_Interface::class );
        $this->adapter                       = $this->make_adapter();
    }

    /**
     * @param array<string, mixed> $overrides Constructor overrides.
     */
    private function make_adapter( array $overrides = [] ): Fixture_Ajax_Adapter {
        $club_repository = $overrides['club_repository'] ?? $this->createStub( Club_Repository_Interface::class );
        $current_user    = $overrides['current_user'] ?? $this->createStub( \Racketmanager\Application\Ports\Current_User_Interface::class );
        unset( $overrides['club_repository'], $overrides['current_user'] );
        foreach ( $overrides as $key => $value ) {
            $this->{$key} = $value;
        }
        return new Fixture_Ajax_Adapter(
            security_service: $this->security_service,
            response_factory: $this->response_factory,
            fixture_detail_service: $this->fixture_detail_service,
            view_renderer: $this->view_renderer,
            presenter: $this->presenter,
            fixture_details_handler: $this->fixture_details_handler,
            fixture_repository: $this->fixture_repository,
            rubber_repository: $this->rubber_repository,
            league_repository: $this->league_repository,
            event_repository: $this->event_repository,
            fixture_maintenance_service: $this->fixture_maintenance_service,
            fixture_result_manager: $this->fixture_result_manager,
            club_membership: new Fixture_Club_Membership_Query( $club_repository ),
            current_user: $current_user,
        );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }
    #[AllowMockObjectsWithoutExpectations]
    public function test_update_team_match_routes_to_confirmation(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'racketmanager_nonce' => 'valid',
            'updateRubber'        => 'confirm',
            'current_match_id'    => 123,
            'resultConfirm'       => '', // Missing
        ];

        $fixture = $this->createMock( Fixture::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( $fixture );
        $this->adapter = $this->make_adapter(
            [
                'fixture_repository' => $fixture_repo,
            ]
        );

        $result_manager = $this->createMock( Fixture_Result_Manager::class );
        $this->adapter = $this->make_adapter(
            [
                'fixture_result_manager' => $result_manager,
            ]
        );

        // We expect handle_team_result_confirmation to be called
        $result_manager->expects( $this->once() )
            ->method( 'handle_team_result_confirmation' )
            ->willReturn( new Team_Result_Response( [ 'error' => true, 'err_msgs' => [ 'Either confirm or challenge result' ], 'status' => 400 ] ) );

        $response = $this->adapter->update_team_match( $post );
        $this->assertSame( 400, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertContains( 'Either confirm or challenge result', $data->err_msgs );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_update_fixture_result_handles_database_operation_exception(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'racketmanager_nonce' => 'valid',
            'current_match_id'    => 123,
        ];

        $fixture = $this->createMock( Fixture::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( $fixture );

        $result_manager = $this->createMock( Fixture_Result_Manager_Interface::class );
        $result_manager->method( 'handle_fixture_result_update' )
            ->willThrowException( new \Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception( 'Save failed' ) );

        $this->adapter = $this->make_adapter(
            [
                'fixture_repository'     => $fixture_repo,
                'fixture_result_manager' => $result_manager,
            ]
        );

        $response = $this->adapter->update_fixture_result( $post );
        $this->assertSame( 500, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertSame( 'Save failed', $data['msg'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_reset_fixture_result_handles_database_operation_exception(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'racketmanager_nonce' => 'valid',
            'match_id'            => 123,
        ];

        $fixture = $this->createMock( Fixture::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( $fixture );

        $result_manager = $this->createMock( Fixture_Result_Manager_Interface::class );
        $result_manager->method( 'reset_result' )
            ->willThrowException( new \Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception( 'Reset failed' ) );

        $this->adapter = $this->make_adapter(
            [
                'fixture_repository'     => $fixture_repo,
                'fixture_result_manager' => $result_manager,
            ]
        );

        $response = $this->adapter->reset_fixture_result( $post );
        $this->assertSame( 500, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertSame( 'Reset failed', $data['msg'] );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_update_team_match_confirm_handles_database_operation_exception(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $post = [
            'racketmanager_nonce' => 'valid',
            'updateRubber'        => 'confirm',
            'current_match_id'    => 123,
            'resultConfirm'       => 'A',
        ];

        $fixture = $this->createMock( Fixture::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( $fixture );

        $result_manager = $this->createMock( Fixture_Result_Manager_Interface::class );
        $result_manager->method( 'handle_team_result_confirmation' )
            ->willReturn(
                new Team_Result_Response(
                    [
                        'error'    => true,
                        'status'   => 500,
                        'msg'      => 'Database write failed',
                        'err_msgs' => [ 'Database write failed' ],
                    ]
                )
            );

        $this->adapter = $this->make_adapter(
            [
                'fixture_repository'     => $fixture_repo,
                'fixture_result_manager' => $result_manager,
            ]
        );

        $response = $this->adapter->update_team_match( $post );
        $this->assertSame( 500, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertSame( 'Database write failed', $data->msg );
        $this->assertTrue( $data->error );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_get_fixture_result_manager_returns_injected_manager(): void {
        $expected_manager = $this->createStub( Fixture_Result_Manager_Interface::class );
        $adapter          = $this->make_adapter(
            [
                'fixture_result_manager' => $expected_manager,
            ]
        );

        $this->assertSame( $expected_manager, $adapter->get_fixture_result_manager() );
    }

    #[AllowMockObjectsWithoutExpectations]
    public function test_constructor_requires_typed_collaborators(): void {
        $this->expectException( \ArgumentCountError::class );
        new Fixture_Ajax_Adapter();
    }
}
