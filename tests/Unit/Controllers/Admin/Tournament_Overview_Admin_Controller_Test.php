<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Racketmanager\Admin\Controllers\Tournament_Overview_Admin_Controller;
use Racketmanager\Admin\Presenters\Admin_Entry_Link_Presenter;
use Racketmanager\Admin\View_Models\Tournament_Overview_Page_View_Model;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\DTO\Tournament\Tournament_Overview_DTO;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Services\Admin\Overview\Tournament_Overview_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Tournament_Service;
use stdClass;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Tournament_Overview_Admin_Controller_Test extends TestCase {

    public function test_overview_page_returns_view_model(): void {
        global $racketmanager;
        if ( ! isset( $racketmanager ) || ! property_exists( $racketmanager, 'site_url' ) ) {
            $racketmanager = new class() {
                public $site_url = 'http://example.com';
                public $date_format = 'Y-m-d';
                public function get_options() {
                    return []; }
            };
        }
        $tournament_id = 123;
        $tournament_obj = new stdClass();
        $tournament_obj->id = $tournament_id;
        $tournament_obj->competition_id = 1;
        $tournament_obj->season = 2024;
        $tournament_obj->name = 'Test Tournament';
        $tournament_obj->competition_code = 'TTC';
        $tournament_obj->grade = 'A';
        $tournament_obj->date = '2024-01-01';
        $tournament_obj->date_closing = '2023-12-01';
        $tournament_obj->date_start = '2024-01-01';
        $tournament_obj->date_open = '2023-11-01';
        $tournament_obj->date_withdrawal = '2023-12-15';
        $tournament_obj->venue = 1;
        $tournament_obj->num_entries = 0;
        $tournament = Tournament::from_object( $tournament_obj );

        $overview = new Tournament_Overview_DTO( [ 'id' => $tournament_id, 'name' => 'Test Tournament' ] );
        $events = [];
        $categorized_entries = [
            'confirmed' => [
                'D' => [
                    (object) [
                        'id'           => 1,
                        'display_name' => 'John Doe',
                    ],
                ],
            ],
            'unpaid'    => [],
            'refund'    => [
                'R' => [
                    (object) [
                        'id'           => 2,
                        'display_name' => 'Refund Player',
                    ],
                ],
            ],
            'pending'   => [],
            'withdrawn' => [],
        ];

        $tournament_service = $this->createMock( Tournament_Service::class );
        $dispatcher = $this->createMock( Tournament_Overview_Action_Dispatcher::class );
        $action_guard = $this->createMock( Action_Guard_Interface::class );

        $tournament_service->expects( self::once() )
            ->method( 'get_tournament' )
            ->with( $tournament_id )
            ->willReturn( $tournament );

        $tournament_service->expects( self::once() )
            ->method( 'get_tournament_overview' )
            ->with( $tournament_id )
            ->willReturn( $overview );

        $tournament_service->expects( self::once() )
            ->method( 'get_leagues_by_event_for_tournament' )
            ->with( $tournament_id )
            ->willReturn( $events );

        $tournament_service->expects( self::once() )
            ->method( 'get_categorized_players_for_tournament' )
            ->with( $tournament_id )
            ->willReturn( $categorized_entries );

        $dispatcher->method( 'handle' )->willReturn( new Action_Result_DTO() );

        $controller = new Tournament_Overview_Admin_Controller(
            $tournament_service,
            $tournament_service,
            $tournament_service,
            $tournament_service,
            $dispatcher,
            new Admin_Entry_Link_Presenter()
        );

        $result = $controller->overview_page( [ 'tournament' => (string) $tournament_id ], [] );

        self::assertArrayHasKey( 'view_model', $result );
        self::assertInstanceOf( Tournament_Overview_Page_View_Model::class, $result['view_model'] );
        self::assertSame( $tournament, $result['view_model']->tournament );
        self::assertSame( $overview, $result['view_model']->overview );
        self::assertSame( $categorized_entries['refund'], $result['view_model']->refund_entries );
        self::assertArrayHasKey( 'John Doe', $result['view_model']->player_entry_urls );
        self::assertArrayHasKey( 'Refund Player', $result['view_model']->player_entry_urls );
        self::assertSame( '/tournament/entry-form/test-tournament/player/john-doe/', $result['view_model']->player_entry_urls['John Doe'] );
    }

    public function test_overview_page_handles_post_via_dispatcher(): void {
        $tournament_id = 123;
        $tournament_service = $this->createMock( Tournament_Service::class );
        $dispatcher = $this->createMock( Tournament_Overview_Action_Dispatcher::class );
        $action_guard = $this->createMock( Action_Guard_Interface::class );

        $tournament = ( new \ReflectionClass( Tournament::class ) )->newInstanceWithoutConstructor();
        $tournament->set_id( 123 );
        $tournament->set_name( 'Test' );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $tournament_service->method( 'get_tournament_overview' )->willReturn( new Tournament_Overview_DTO( [ 'id' => 123, 'name' => 'Test' ] ) );
        $tournament_service->method( 'get_leagues_by_event_for_tournament' )->willReturn( [] );
        $tournament_service->method( 'get_categorized_players_for_tournament' )->willReturn(
            [
                'confirmed' => [],
                'unpaid' => [],
                'refund' => [],
                'pending' => [],
                'withdrawn' => [],
            ]
        );

        $dispatcher->expects( self::once() )
            ->method( 'handle' )
            ->willReturn( new Action_Result_DTO( 'Email sent', Admin_Message_Type::SUCCESS ) );

        $controller = new Tournament_Overview_Admin_Controller(
            $tournament_service,
            $tournament_service,
            $tournament_service,
            $tournament_service,
            $dispatcher,
            new Admin_Entry_Link_Presenter()
        );

        $result = $controller->overview_page( [ 'tournament' => '123' ], [ 'contactTeam' => '1' ] );

        self::assertEquals( 'Email sent', $result['message'] );
        self::assertFalse( $result['message_type'] ); // Success maps to false in legacy
    }
}
