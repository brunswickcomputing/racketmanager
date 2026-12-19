<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Point_Format_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Point_Format_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_added_filters']['racketmanager_point_formats'] );
        parent::tearDown();
    }

    public function test_all_returns_default_formats(): void {
        $formats = ( new Point_Format_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->all();

        $this->assertSame(
            [
                '%s:%s'       => '%s:%s',
                '%s'          => '%s',
                '%d:%d'       => '%d:%d',
                '%d - %d'     => '%d - %d',
                '%d'          => '%d',
                '%.1f:%.1f'   => '%f:%f',
                '%.1f - %.1f' => '%f - %f',
                '%.1f'        => '%f',
            ],
            $formats
        );
    }

    public function test_filter_can_modify_formats(): void {
        $GLOBALS['wp_stubs_added_filters']['racketmanager_point_formats'][] = [
            'callback'      => static function ( array $formats ): array {
                $formats['custom'] = 'custom_format';
                return $formats;
            },
            'accepted_args' => 1,
        ];

        $formats = ( new Point_Format_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->all();
        $this->assertArrayHasKey( 'custom', $formats );
        $this->assertSame( 'custom_format', $formats['custom'] );
    }
}
