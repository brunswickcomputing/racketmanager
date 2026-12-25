<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Integration\Services;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League_Team;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\DTO\Tournament\Tournament_Entry_Hydration_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Invoice_Details_DTO;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Tournament\Tournament_Entry;
use Racketmanager\Domain\Tournament\Tournament_Factory;
use Racketmanager\Infrastructure\Events\Simple_Domain_Event_Dispatcher;
use Racketmanager\Repositories\Tournament_Entry_Repository;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;
use wpdb;

#[AllowMockObjectsWithoutExpectations]
final class Tournament_Entry_Lifecycle_Integration_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private $wpdb_mock;
    private array $executed_queries = array();
    private array $executed_updates = array();
    private Tournament_Entry_Repository $entry_repository;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $this->executed_queries = array();
        $this->executed_updates = array();

        $this->wpdb_mock = $this->createMock( wpdb::class );
        $this->wpdb_mock->prefix = 'wp_';
        $this->wpdb_mock->insert_id = 1;

        $this->wpdb_mock->method( 'prepare' )
            ->willReturnCallback(
                static function ( string $query, ...$args ): string {
                    if ( empty( $args ) ) {
                        return $query;
                    }
                    if ( is_array( $args[0] ) && 1 === count( $args ) ) {
                        $args = $args[0];
                    }
                    $prepared = array();
                    foreach ( $args as $arg ) {
                        $prepared[] = is_string( $arg ) ? "'" . addslashes( $arg ) . "'" : $arg;
                    }
                    $query = str_replace( "'%s'", '%s', $query );
                    $query = str_replace( '%d', '%s', $query );
                    $query = str_replace( '%f', '%s', $query );
                    try {
                        return vsprintf( $query, $prepared );
                    } catch ( \Throwable ) {
                        return $query;
                    }
                }
            );

        $this->wpdb_mock->method( 'update' )
            ->willReturnCallback(
                function ( string $table, array $data, array $where ) {
                    $this->executed_updates[] = array(
                        'table' => $table,
                        'data'  => $data,
                        'where' => $where,
                    );
                    return 1;
                }
            );

        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['wpdb'] = $this->wpdb_mock;
        $this->entry_repository = new Tournament_Entry_Repository( $this->wpdb_mock );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    /**
     * Test integration flow of status and refund querying through Tournament_Service using real Tournament_Entry_Repository SQL filters.
     */
    public function test_tournament_service_categorizes_active_unpaid_and_refund_entries(): void {
        $entries = array(
            (object) array(
                'player_id'      => 101,
                'firstname'      => 'Alice',
                'surname'        => 'ActiveConfirmed',
                'status'         => 2,
                'invoice_status' => 'paid',
                'invoice_amount' => 0.0,
            ),
            (object) array(
                'player_id'      => 102,
                'firstname'      => 'Bob',
                'surname'        => 'ActiveUnpaid',
                'status'         => 2,
                'invoice_status' => 'unpaid',
                'invoice_amount' => 25.0,
            ),
            (object) array(
                'player_id'      => 103,
                'firstname'      => 'Charlie',
                'surname'        => 'CreditRefundDue',
                'status'         => 2,
                'invoice_status' => 'unpaid',
                'invoice_amount' => -15.0,
            ),
            (object) array(
                'player_id'      => 104,
                'firstname'      => 'Diana',
                'surname'        => 'WithdrawnRefundDue',
                'status'         => 3,
                'invoice_status' => 'unpaid',
                'invoice_amount' => -25.0,
            ),
            (object) array(
                'player_id'      => 105,
                'firstname'      => 'Evan',
                'surname'        => 'PendingEntry',
                'status'         => 0,
                'invoice_status' => null,
                'invoice_amount' => 0.0,
            ),
        );

        $this->wpdb_mock->method( 'get_results' )
            ->willReturnCallback(
                function ( string $query ) use ( $entries ): array {
                    $this->executed_queries[] = $query;
                    return $entries;
                }
            );

        $tournament = Tournament_Factory::from_object(
            (object) array(
                'id'           => 10,
                'name'         => 'Integration Open',
                'date_closing' => '2026-06-01',
            )
        );

        $tournament_repo = $this->createStub( Tournament_Repository_Interface::class );
        $tournament_repo->method( 'find_by_id' )
            ->willReturn( $tournament );

        $service = new Tournament_Service(
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $tournament_repo,
            $this->createStub( \Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface::class ),
            $this->createStub( \Racketmanager\Domain\Competition\Ports\Event_Repository_Interface::class ),
            $this->createStub( \Racketmanager\Services\Fixture_Service::class ),
            $this->createStub( \Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface::class ),
            $this->entry_repository,
            $this->createStub( \Racketmanager\Services\Competition_Service::class ),
            $this->createStub( \Racketmanager\Services\Player_Service::class ),
            $this->createStub( \Racketmanager\Services\Player_Stats_Service::class ),
            $this->createStub( \Racketmanager\Services\Club_Service::class ),
            $this->createStub( \Racketmanager\Services\Finance_Service::class ),
            $this->createStub( \Racketmanager\Services\League_Service::class ),
            $this->createStub( \Racketmanager\Application\Mail\Mailer_Interface::class ),
            $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );

        $categorized = $service->get_categorized_players_for_tournament( 10 );

        self::assertArrayHasKey( 'confirmed', $categorized );
        self::assertArrayHasKey( 'unpaid', $categorized );
        self::assertArrayHasKey( 'refund', $categorized );
        self::assertArrayHasKey( 'pending', $categorized );
        self::assertArrayHasKey( 'withdrawn', $categorized );

        self::assertSame( 'ActiveConfirmed, Alice', $categorized['confirmed']['A'][0]->index );
        self::assertSame( 'ActiveUnpaid, Bob', $categorized['unpaid']['A'][0]->index );
        self::assertCount( 1, $categorized['refund']['C'] );
        self::assertCount( 1, $categorized['refund']['W'] );
        self::assertSame( 'CreditRefundDue, Charlie', $categorized['refund']['C'][0]->index );
        self::assertSame( 'WithdrawnRefundDue, Diana', $categorized['refund']['W'][0]->index );
        self::assertSame( 'PendingEntry, Evan', $categorized['pending']['P'][0]->index );

        // Verify the real Tournament_Entry_Repository query executed against wpdb
        self::assertNotEmpty( $this->executed_queries );
        $last_query = end( $this->executed_queries );
        self::assertStringContainsString( 'FROM `wp_racketmanager_tournament_entries` te', $last_query );
        self::assertStringContainsString( 'WHERE te.tournament_id = 10', $last_query );
    }

    /**
     * Test public withdrawal flow with real Tournament_Entry_Repository recording database updates,
     * partner withdrawal, financial refund reconciliation, and domain event emission.
     */
    public function test_confirm_tournament_withdrawal_drives_partner_reconciliation_and_persists_entries(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatched = array();

        $dispatcher->subscribe(
            Tournament_Partner_Removed_Event::class,
            function ( Tournament_Partner_Removed_Event $event ) use ( &$dispatched ): void {
                $dispatched[] = $event;
            }
        );

        $withdrawing_player_id = 40;
        $partner_player_id     = 50;
        $tournament_id         = 10;

        // Player's existing entry (confirmed, fee 30.0)
        $withdrawing_entry = new Tournament_Entry(
            new Tournament_Entry_Hydration_DTO(
                id: 101,
                tournament_id: $tournament_id,
                player_id: $withdrawing_player_id,
                status: 2,
                fee: 30.0,
            )
        );

        // Partner's existing entry (confirmed, fee 30.0)
        $partner_entry = new Tournament_Entry(
            new Tournament_Entry_Hydration_DTO(
                id: 202,
                tournament_id: $tournament_id,
                player_id: $partner_player_id,
                status: 2,
                fee: 30.0,
            )
        );

        // Enable in-memory cache and populate entries
        $GLOBALS['wp_stubs_cache_enabled'] = true;
        $GLOBALS['wp_stubs_cache']['tournament_entries'][ $tournament_id . '_' . $withdrawing_player_id ] = clone $withdrawing_entry;
        $GLOBALS['wp_stubs_cache']['tournament_entries'][ $tournament_id . '_' . $partner_player_id ] = clone $partner_entry;

        $tournament = Tournament_Factory::from_object(
            (object) array(
                'id'             => $tournament_id,
                'competition_id' => 1,
                'season'         => '2026',
                'name'           => 'Summer Open',
                'date_closing'   => '2026-06-01',
                'date_start'     => '2026-06-10',
            )
        );

        $tournament_service = $this->createStub( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )
            ->willReturn( $tournament );
        $tournament_service->method( 'get_fees' )
            ->willReturn( (object) array( 'event' => 15.0, 'competition' => 0.0 ) );

        $event = $this->createStub( Event::class );
        $event->method( 'get_id' )->willReturn( 1 );
        $event->method( 'get_name' )->willReturn( 'Men Doubles' );
        $event->method( 'get_type' )->willReturn( 'MD' );

        $tournament_service->method( 'get_events_for_tournament' )
            ->willReturn( array( $event ) );

        $player = Player::from_object(
            (object) array(
                'id'           => $withdrawing_player_id,
                'display_name' => 'Withdrawing Player',
                'email'        => 'withdrawing@example.com',
                'user_email'   => 'withdrawing@example.com',
            )
        );

        $partner_player = Player::from_object(
            (object) array(
                'id'           => $partner_player_id,
                'display_name' => 'Partner Player',
                'email'        => 'partner@example.com',
                'user_email'   => 'partner@example.com',
            )
        );

        $player_service = $this->createStub( Player_Service::class );
        $player_service->method( 'get_player' )
            ->willReturnCallback(
                static function ( int $id ) use ( $withdrawing_player_id, $player, $partner_player ): Player {
                    return $id === $withdrawing_player_id ? $player : $partner_player;
                }
            );

        $league_team = $this->createStub( League_Team::class );
        $league_team->method( 'get_team_id' )->willReturn( 77 );
        $league_team->method( 'get_league_id' )->willReturn( 5 );

        $league_team_repo = $this->createMock( League_Team_Repository_Interface::class );
        $league_team_repo->method( 'find_player_teams_by_player_for_events' )
            ->willReturnCallback(
                static function ( int $pid ) use ( $withdrawing_player_id, $league_team ): array {
                    if ( $pid === $withdrawing_player_id ) {
                        return array( $league_team );
                    }
                    return array(); // Partner has no other active teams remaining in this event
                }
            );
        $league_team_repo->method( 'save' )->willReturn( 1 );

        $team = $this->createStub( Team::class );
        $team->method( 'get_player_ids' )->willReturn( array( $withdrawing_player_id, $partner_player_id ) );

        $team_repo = $this->createStub( Team_Repository_Interface::class );
        $team_repo->method( 'find_by_id' )
            ->willReturn( $team );

        $finance_service = $this->createMock( Finance_Service::class );
        $finance_service->method( 'get_tournament_paid_total_for_player' )
            ->willReturn( 15.0 );
        $finance_service->method( 'get_invoices_by_criteria' )
            ->willReturn( array( (object) array( 'id' => 888 ) ) );

        $replacement_partner_invoice = $this->createStub( Invoice::class );
        $replacement_partner_invoice->method( 'get_id' )->willReturn( 999 );

        $finance_service->expects( self::exactly( 2 ) )
            ->method( 'add_player_invoice_for_tournament' )
            ->willReturn( $replacement_partner_invoice );

        $cancelled_players = array();
        $finance_service->method( 'cancel_player_invoices_after_cancelling_intents' )
            ->willReturnCallback(
                static function ( int $pid ) use ( &$cancelled_players ): void {
                    $cancelled_players[] = $pid;
                }
            );
        $finance_service->method( 'cancel_player_invoices_by_tournament' )
            ->willReturnCallback(
                static function ( int $pid ) use ( &$cancelled_players ): void {
                    $cancelled_players[] = $pid;
                }
            );

        $mailer = $this->createMock( \Racketmanager\Application\Mail\Mailer_Interface::class );
        $mailer->expects( self::once() )
            ->method( 'send' )
            ->with( self::stringContains( 'withdrawing@example.com' ) );

        $view_renderer = $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class );
        $view_renderer->method( 'render_to_string' )->willReturn( 'withdrawal content' );

        $service = new Competition_Entry_Service(
            view_renderer: $view_renderer,
            club_repository: $this->createMock( \Racketmanager\Domain\Club\Ports\Club_Repository_Interface::class ),
            league_repository: $this->createMock( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class ),
            league_team_repository: $league_team_repo,
            team_repository: $team_repo,
            tournament_repository: $this->createStub( Tournament_Repository_Interface::class ),
            tournament_entry_repository: $this->entry_repository,
            club_service: $this->createMock( Club_Service::class ),
            club_command_service: $this->createMock( Club_Service::class ),
            competition_service: $this->createMock( Competition_Service::class ),
            finance_service: $finance_service,
            player_service: $player_service,
            tournament_service: $tournament_service,
            event_query_service: $this->createMock( \Racketmanager\Services\Competition\Event_Query_Service::class ),
            mailer: $mailer,
            option_service: $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ),
            transactions: new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager(),
            player_repository: $this->createMock( Player_Repository_Interface::class ),
            event_repository: $this->createMock( Event_Repository_Interface::class ),
            event_dispatcher: $dispatcher,
            fixture_repository: $this->createMock( \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class ),
            team_fixture_lock: $this->createMock( \Racketmanager\Domain\Fixture\Ports\Team_Fixture_Lock_Interface::class ),
            logger: $this->createStub( \Racketmanager\Application\Ports\Logger_Interface::class )
        );

        // Drive the public withdrawal flow
        $refund_amount = $service->confirm_tournament_withdrawal( $tournament_id, $withdrawing_player_id );

        // 1. Verify player's own refund amount returned
        self::assertSame( -15.0, $refund_amount );

        // 2. Verify real Tournament_Entry_Repository executed DB updates on wpdb
        $update_ops = array_filter(
            $this->executed_updates,
            static fn( array $op ): bool => 'wp_racketmanager_tournament_entries' === $op['table']
        );
        self::assertCount( 2, $update_ops, 'Both withdrawing player and removed partner entries must be updated via real repository' );

        // Assert withdrawing player's entry was persisted as withdrawn (status = 3)
        $withdrawing_updates = array_values( array_filter( $update_ops, static fn( $op ) => ( $op['where']['id'] ?? null ) === 101 ) );
        self::assertCount( 1, $withdrawing_updates );
        self::assertSame( 3, $withdrawing_updates[0]['data']['status'] );

        // Assert removed partner's entry was persisted as withdrawn (status = 3) with fee
        $partner_updates = array_values( array_filter( $update_ops, static fn( $op ) => ( $op['where']['id'] ?? null ) === 202 ) );
        self::assertCount( 1, $partner_updates );
        self::assertSame( 3, $partner_updates[0]['data']['status'] );

        // 3. Verify partner removal domain event was dispatched with exact refund details
        self::assertCount( 1, $dispatched );
        $event = $dispatched[0];
        self::assertInstanceOf( Tournament_Partner_Removed_Event::class, $event );
        self::assertSame( $partner_player_id, $event->partner_id );
        self::assertSame( $withdrawing_player_id, $event->player_id );
        self::assertSame( $tournament_id, $event->tournament_id );
        self::assertSame( 15.0, $event->refund_amount );
        self::assertSame( array( 'Men Doubles' ), $event->event_names );
        self::assertSame( array(), $event->remaining_events );
        self::assertSame( 202, $event->entry_id );

        // 4. Verify finance cancellation occurred for both players
        self::assertContains( $withdrawing_player_id, $cancelled_players );
        self::assertContains( $partner_player_id, $cancelled_players );
    }
}
