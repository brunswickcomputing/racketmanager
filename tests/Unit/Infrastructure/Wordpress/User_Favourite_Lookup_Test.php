<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\User_Favourite_Lookup;

final class User_Favourite_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_get_users'] );
        parent::tearDown();
    }

    public function test_find_user_ids_passes_correct_meta_query_and_returns_ids(): void {
        $captured_args = null;
        $GLOBALS['wp_stubs_get_users'] = function ( array $args ) use ( &$captured_args ): array {
            $captured_args = $args;
            return [ 101, 102, 103 ];
        };

        $result = User_Favourite_Lookup::find_user_ids( 'competition', '42' );

        $this->assertSame( [ 101, 102, 103 ], $result );
        $this->assertSame(
            $captured_args,
            [
                'meta_key'   => 'favourite-competition', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value' => '42', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                'fields'     => 'ids',
            ],
        );
    }

    public function test_find_user_ids_for_team_query(): void {
        $captured_args = null;
        $GLOBALS['wp_stubs_get_users'] = function ( array $args ) use ( &$captured_args ): array {
            $captured_args = $args;
            return [ 77 ];
        };

        $result = User_Favourite_Lookup::find_user_ids( 'team', '501' );

        $this->assertSame( [ 77 ], $result );
        $this->assertSame(
            $captured_args,
            [
                'meta_key'   => 'favourite-team', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value' => '501', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                'fields'     => 'ids',
            ],
        );
    }
}
