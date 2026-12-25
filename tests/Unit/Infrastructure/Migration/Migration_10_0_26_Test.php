<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Infrastructure\Migration;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Migration\Checked_Database;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_26;
use wpdb;

final class Migration_10_0_26_Test extends TestCase {
    public function test_makes_league_team_columns_nullable(): void {
        $queries        = array();
        $db             = $this->createStub( wpdb::class );
        $db->prefix     = 'wp_';
        $db->last_error = '';
        $db->method( 'query' )->willReturnCallback(
            static function ( string $sql ) use ( &$queries ) {
                $queries[] = $sql;
                return true;
            }
        );
        $m = new Migration_10_0_26( new Checked_Database( $db ) );
        $m->up();
        $this->assertSame( '10.0.26', $m->version() );
        $this->assertCount( 1, $queries );
        $this->assertStringContainsString( 'wp_racketmanager_league_teams', $queries[0] );
        $this->assertStringContainsString( '`group` `group` VARCHAR(30) NULL', $queries[0] );
        $this->assertStringContainsString( '`rank` `rank` INT NULL', $queries[0] );
        $this->assertStringContainsString( '`status` `status` VARCHAR(50) NULL', $queries[0] );
    }

    public function test_activator_league_teams_ddl_allows_null_group_rank_status(): void {
        $src = (string) file_get_contents( dirname( __DIR__, 4 ) . '/src/php/Activator.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
        $this->assertSame( 1, preg_match( '/CREATE TABLE \$wpdb->racketmanager_league_teams \(.*?ENGINE/s', $src, $m ) );
        $this->assertDoesNotMatchRegularExpression( '/`group` [^,]*NOT NULL/', $m[0] );
        $this->assertDoesNotMatchRegularExpression( '/`rank` [^,]*NOT NULL/', $m[0] );
        $this->assertDoesNotMatchRegularExpression( '/`status` [^,]*NOT NULL/', $m[0] );
    }
}
