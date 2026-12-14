<?php
declare(strict_types=1);

// ... existing code ...

namespace Racketmanager\Tests\Unit\Services\Admin\Championship;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Tournament\Commands\Generate_Tournament_Bracket_Handler;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Application\Tournament\DTO\Draw_Action_Request_DTO;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Services\Admin\Championship\Draw_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Draw_Action_Handler_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;

final class Draw_Action_Dispatcher_Test extends TestCase {

    public function test_rejects_non_draw_request_dto(): void {
        $handler = $this->createStub( Draw_Action_Handler_Interface::class );
        $guard = $this->createMock( Action_Guard_Interface::class );
        $guard->expects( self::never() )->method( 'assert_allowed' );
        $dispatcher = new Draw_Action_Dispatcher( $handler, $guard, new Generate_Tournament_Bracket_Handler( $handler ) );

        $this->expectException( \TypeError::class );
        $dispatcher->handle( new \stdClass() ); // @phpstan-ignore argument.type
    }

    public function test_bracket_action_uses_injected_handler_only_after_guard(): void {
        $legacy_service = $this->createMock( Draw_Action_Handler_Interface::class );
        $legacy_service->expects( self::never() )->method( 'set_championship_fixtures' );
        $bracket_service = $this->createMock( Draw_Action_Handler_Interface::class );
        $bracket_service->expects( self::once() )->method( 'set_championship_fixtures' )
            ->with(
                self::callback(
                    static fn( Draw_Action_Request_DTO $dto ): bool =>
                    5 === $dto->tournament_id && 12 === $dto->league_id && '2026' === $dto->season
                    && 'Final' === $dto->post['rounds'][0]['key']
                )
            )
            ->willReturn( new Action_Result_DTO( 'Fixtures replaced', Admin_Message_Type::SUCCESS ) );
        $guard = $this->createMock( Action_Guard_Interface::class );
        $guard->expects( self::once() )->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_add_championship-fixtures', 'edit_matches' );
        $dispatcher = new Draw_Action_Dispatcher( $legacy_service, $guard, new Generate_Tournament_Bracket_Handler( $bracket_service ) );
        $dto = new Draw_Action_Request_DTO(
            5,
            12,
            '2026',
            [
                'action' => 'replace',
                'rounds' => [ [ 'round' => 1, 'key' => 'Final', 'match_date' => '2026-07-20', 'num_matches' => 1 ] ],
            ]
        );
        $response = $dispatcher->handle( $dto );
        self::assertSame( 'Fixtures replaced', $response->message );
        self::assertSame( 'fixtures', $response->tab_override );
    }

    public function test_bracket_action_denied_by_guard_does_not_generate(): void {
        $bracket_service = $this->createMock( Draw_Action_Handler_Interface::class );
        $bracket_service->expects( self::never() )->method( 'set_championship_fixtures' );
        $guard = $this->createMock( Action_Guard_Interface::class );
        $guard->expects( self::once() )->method( 'assert_allowed' )->willThrowException( new Invalid_Status_Exception( 'Forbidden' ) );
        $dispatcher = new Draw_Action_Dispatcher( $this->createStub( Draw_Action_Handler_Interface::class ), $guard, new Generate_Tournament_Bracket_Handler( $bracket_service ) );
        $response = $dispatcher->handle( new Draw_Action_Request_DTO( 5, 12, '2026', [ 'action' => 'add', 'rounds' => [ [ 'round' => 1 ] ] ] ) );
        self::assertSame( Admin_Message_Type::ERROR, $response->message_type );
        self::assertSame( 'Forbidden', $response->message );
    }

    public function test_invokes_rank_teams_handler_with_mode_from_context(): void {
        $calls = array();

        $handler = new class( $calls ) implements Draw_Action_Handler_Interface {
            /** @var array<int,array{method:string,args:array}> */
            public array $calls;
            public function __construct( array &$calls ) {
                $this->calls = &$calls; }

            public function handle_league_teams_action( Draw_Action_Request_DTO $dto ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array() );
                return new Action_Result_DTO(); }
            public function add_teams_to_league( Draw_Action_Request_DTO $dto ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array() );
                return new Action_Result_DTO(); }
            public function manage_fixtures_in_league( Draw_Action_Request_DTO $dto ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array() );
                return new Action_Result_DTO(); }

            public function rank_teams( Draw_Action_Request_DTO $dto, string $mode ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array( 'mode' => $mode ) );
                return new Action_Result_DTO( 'ok', Admin_Message_Type::SUCCESS );
            }

            public function start_finals( Draw_Action_Request_DTO $dto ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array() );
                return new Action_Result_DTO(); }
            public function update_final_results( Draw_Action_Request_DTO $dto ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array() );
                return new Action_Result_DTO(); }
            public function set_championship_fixtures( Draw_Action_Request_DTO $dto ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array() );
                return new Action_Result_DTO(); }
        };

        $guard = new class() implements Action_Guard_Interface {
            public function assert_allowed( string $nonce_field, string $nonce_action, string $capability ): void {
                // no-op for unit test
            }

            public function assert_capability( string $capability ): void {
                // no-op for unit tests
            }
        };

        $dispatcher = new Draw_Action_Dispatcher( $handler, $guard, new Generate_Tournament_Bracket_Handler( $handler ) );

        $dto = new Draw_Action_Request_DTO(
            tournament_id: 1,
            league_id: 2,
            season: null,
            post: array(
                'randomRanking' => '1',
            )
        );

        $response = $dispatcher->handle( $dto );

        self::assertSame( 'ok', $response->message );
        self::assertSame( Admin_Message_Type::SUCCESS, $response->message_type );
        self::assertSame( 'preliminary', $response->tab_override );

        self::assertCount( 1, $calls );
        self::assertSame( 'rank_teams', $calls[0]['method'] );
        self::assertSame( 'random', $calls[0]['args']['mode'] ?? null );
    }

    public function test_unknown_action_does_not_invoke_handler_or_guard(): void {
        $calls = array();
        $guard_calls = 0;

        $handler = new class( $calls ) implements Draw_Action_Handler_Interface {
            /** @var array<int,array{method:string,args:array}> */
            public array $calls;
            public function __construct( array &$calls ) {
                $this->calls = &$calls; }

            public function handle_league_teams_action( Draw_Action_Request_DTO $dto ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array() );
                return new Action_Result_DTO(); }
            public function add_teams_to_league( Draw_Action_Request_DTO $dto ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array() );
                return new Action_Result_DTO(); }
            public function manage_fixtures_in_league( Draw_Action_Request_DTO $dto ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array() );
                return new Action_Result_DTO(); }
            public function rank_teams( Draw_Action_Request_DTO $dto, string $mode ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array( 'mode' => $mode ) );
                return new Action_Result_DTO(); }
            public function start_finals( Draw_Action_Request_DTO $dto ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array() );
                return new Action_Result_DTO(); }
            public function update_final_results( Draw_Action_Request_DTO $dto ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array() );
                return new Action_Result_DTO(); }
            public function set_championship_fixtures( Draw_Action_Request_DTO $dto ): Action_Result_DTO {
                $this->calls[] = array( 'method' => __FUNCTION__, 'args' => array() );
                return new Action_Result_DTO(); }
        };

        $guard = new class( $guard_calls ) implements Action_Guard_Interface {
            public int $guard_calls;
            public function __construct( int &$guard_calls ) {
                $this->guard_calls = &$guard_calls; }
            public function assert_allowed( string $nonce_field, string $nonce_action, string $capability ): void {
                ++$this->guard_calls;
            }
            public function assert_capability( string $capability ): void {
                ++$this->guard_calls;
            }
        };

        $dispatcher = new Draw_Action_Dispatcher( $handler, $guard, new Generate_Tournament_Bracket_Handler( $handler ) );

        // Make has_any_action() true, but ensure no policy fixtures.
        $dto = new Draw_Action_Request_DTO(
            tournament_id: 1,
            league_id: 2,
            season: null,
            post: array(
                'action' => 'someUnknownAction',
            )
        );

        $response = $dispatcher->handle( $dto );

        self::assertNull( $response->message );
        self::assertNull( $response->message_type );
        self::assertNull( $response->tab_override );
        self::assertCount( 0, $calls );
        self::assertSame( 0, $guard_calls );
    }

    public function test_guard_failure_returns_error_response(): void {
        $handler = $this->createStub( Draw_Action_Handler_Interface::class );
        $guard   = $this->createMock( Action_Guard_Interface::class );
        $guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->willThrowException( new Invalid_Status_Exception( 'Permission denied' ) );

        $dispatcher = new Draw_Action_Dispatcher( $handler, $guard, new Generate_Tournament_Bracket_Handler( $handler ) );

        $dto = new Draw_Action_Request_DTO(
            tournament_id: 1,
            league_id: 2,
            season: '2024',
            post: array(
                'saveRanking' => 'Save',
            )
        );

        $response = $dispatcher->handle( $dto );

        self::assertSame( Admin_Message_Type::ERROR, $response->message_type );
        self::assertSame( 'Permission denied', $response->message );
        self::assertTrue( $response->is_handled() );
    }
}
