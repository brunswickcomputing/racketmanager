<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;
use Racketmanager\Repositories\Invoice_Repository;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use wpdb;

class Invoice_Repository_Criteria_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_find_by_scopes_open_invoices_to_one_player_and_season(): void {
        $db = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->method( 'prepare' )->willReturnCallback( static fn( string $sql, ...$args ): string => vsprintf( $sql, $args ) );
        $sql = '';
        $db->expects( self::once() )->method( 'get_results' )->willReturnCallback(
            static function ( string $query ) use ( &$sql ): array {
                $sql = $query;
                return [];
            }
        );
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Unit test database adapter.
        $GLOBALS['wpdb'] = $db;

        $repository = new Invoice_Repository( $db );
        self::assertSame( [], $repository->find_by( [ 'billable' => 60, 'type' => 'player', 'status' => 'open', 'competition' => 1, 'season' => 2026 ] ) );

        self::assertStringContainsString( '`billable_id` = 60', $sql );
        self::assertStringContainsString( "`billable_type` = 'player'", $sql );
        self::assertStringContainsString( "i.`status` != ('paid')", $sql );
        self::assertStringContainsString( '`competition_id` = 1', $sql );
        self::assertStringContainsString( '`season` = 2026', $sql );
    }
}