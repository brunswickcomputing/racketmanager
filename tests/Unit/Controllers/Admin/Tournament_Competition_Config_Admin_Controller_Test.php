<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Racketmanager\Admin\Controllers\Tournament_Competition_Config_Admin_Controller;
use Racketmanager\Admin\View_Models\Tournament_Competition_Config_Page_View_Model;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Ports\Filter_Gateway_Interface;
use Racketmanager\Infrastructure\Wordpress\Messages\Point_Format_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Sport_Lookup;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use stdClass;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Tournament_Competition_Config_Admin_Controller_Test extends TestCase {

    private $tournament_service;
    private $competition_service;
    private $club_service;
    private $guard;
    private $controller;

    protected function setUp(): void {
        $this->tournament_service = $this->createMock( Tournament_Service::class );
        $this->competition_service = $this->createMock( Competition_Service::class );
        $this->club_service = $this->createMock( Club_Service::class );
        $this->guard = $this->createMock( Action_Guard_Interface::class );
        $filters = $this->createMock( Filter_Gateway_Interface::class );
        $filters->method( 'apply' )->willReturnCallback(
            static fn( string $hook, mixed $value ): mixed => match ( $hook ) {
                'racketmanager_sports' => array( 'tennis' => 'Tennis', 'badminton' => 'Badminton' ),
                'racketmanager_point_formats' => $value + array( 'review-format' => 'Review Format' ),
                default => $value,
            }
        );

        $this->controller = new Tournament_Competition_Config_Admin_Controller(
            $this->tournament_service,
            $this->competition_service,
            $this->club_service,
            $this->guard,
            new Wp_Http_Request(),
            new Sport_Lookup( $filters ),
            new Point_Format_Lookup( $filters )
        );
    }

    public function test_handle_returns_error_if_no_capability(): void {
        $this->guard->expects( self::once() )->method( 'assert_capability' )->with( 'edit_leagues' )->willThrowException( new \Exception( 'No capability' ) );

        $result = $this->controller->handle();

        self::assertEquals( 'No capability', $result['message'] );
        self::assertTrue( $result['message_type'] );
    }

    public function test_handle_returns_error_if_no_competition_id(): void {
        $_GET = [];

        $result = $this->controller->handle();

        self::assertEquals( 'Competition not specified', $result['message'] );
        self::assertTrue( $result['message_type'] );
    }

    public function test_handle_returns_error_if_competition_not_found(): void {
        $_GET['competition_id'] = '123';

        $this->competition_service->expects( self::once() )->method( 'get_by_id' )
            ->with( 123 )
            ->willThrowException( new Competition_Not_Found_Exception( 'Not found' ) );

        $result = $this->controller->handle();

        self::assertEquals( 'Not found', $result['message'] );
        self::assertTrue( $result['message_type'] );
    }

    public function test_handle_returns_view_model_for_display(): void {
        $_GET['competition_id'] = '123';
        $_POST = [];

        $competition = Competition_Test_Factory::create(
            id: 123,
            name: 'Summer Tournament',
            type: Competition_Type::LEAGUE,
        );
        $competition->set_age_group( 'age' );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_rules_options' )->willReturn( [] );
        $this->club_service->method( 'get_clubs' )->willReturn( [] );

        $result = $this->controller->handle();

        self::assertArrayHasKey( 'view_model', $result );
        self::assertInstanceOf( Tournament_Competition_Config_Page_View_Model::class, $result['view_model'] );
        self::assertSame( array( 'badminton' => 'Badminton', 'tennis' => 'Tennis' ), $result['view_model']->sports );
        self::assertSame( 'Review Format', $result['view_model']->point_formats['review-format'] );
    }

    public function test_handle_update_success(): void {
        $_GET['competition_id'] = '123';
        $_POST['updateCompetitionConfig'] = '1';
        $_POST['competition_id'] = '123';
        $_POST['competition_title'] = 'New Title';

        $competition = Competition_Test_Factory::create(
            id: 123,
        );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $this->competition_service->expects( self::once() )
            ->method( 'amend_details' )
            ->with(
                123,
                self::callback(
                    function ( $config ) {
                        return $config->name === 'New Title'; // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                    }
                )
            )
            ->willReturn( 1 );

        $result = $this->controller->handle();

        self::assertEquals( 'Competition updated', $result['message'] );
        self::assertEquals( 'success', $result['message_type'] );
        self::assertArrayHasKey( 'redirect', $result );
    }

    public function test_handle_update_validation_failure_returns_exception_message(): void {
        $_GET['competition_id']           = '123';
        $_POST['updateCompetitionConfig'] = '1';
        $_POST['competition_id']          = '123';

        $this->competition_service->method( 'get_by_id' )->willReturn( Competition_Test_Factory::create( id: 123 ) );
        $this->competition_service->method( 'get_rules_options' )->willReturn( [] );
        $this->club_service->method( 'get_clubs' )->willReturn( [] );
        $this->competition_service->method( 'amend_details' )
            ->willThrowException( new \Racketmanager\Domain\Shared\Validation_Failed_Exception( [ 'name' => 'Name required' ] ) );

        $result = $this->controller->handle();

        self::assertSame( 'Name required', $result['message'] );
        self::assertTrue( $result['message_type'] );
        self::assertArrayNotHasKey( 'redirect', $result );
        self::assertArrayHasKey( 'view_model', $result );
        self::assertInstanceOf( Tournament_Competition_Config_Page_View_Model::class, $result['view_model'] );
    }

    public function test_handle_update_coded_validation_failure_returns_english_text(): void {
        $_GET['competition_id']           = '123';
        $_POST['updateCompetitionConfig'] = '1';
        $_POST['competition_id']          = '123';

        $this->competition_service->method( 'get_by_id' )->willReturn( Competition_Test_Factory::create( id: 123 ) );
        $this->competition_service->method( 'get_rules_options' )->willReturn( [] );
        $this->club_service->method( 'get_clubs' )->willReturn( [] );
        $this->competition_service->method( 'amend_details' )
            ->willThrowException(
                new \Racketmanager\Domain\Shared\Validation_Failed_Exception(
                    [ 'name' => 'name_must_be_specified' ],
                    null,
                    400,
                    null,
                    [ 'name' => 'name_must_be_specified' ],
                    [],
                    [ 'name' => [] ]
                )
            );

        $result = $this->controller->handle();

        self::assertSame( 'Name must be specified', $result['message'] );
    }
}
