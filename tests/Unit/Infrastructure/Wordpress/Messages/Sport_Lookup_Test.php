<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Sport_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Sport_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_added_filters']['racketmanager_sports'] );
        parent::tearDown();
    }

    public function test_all_returns_empty_array_by_default(): void {
        $sports = ( new Sport_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->all();
        $this->assertSame( [], $sports );
    }

    public function test_filter_populates_and_sorts_sports(): void {
        $GLOBALS['wp_stubs_added_filters']['racketmanager_sports'][] = [
            'callback'      => static function ( array $sports ): array {
                $sports['tennis'] = 'Tennis';
                $sports['badminton'] = 'Badminton';
                $sports['squash'] = 'Squash';
                return $sports;
            },
            'accepted_args' => 1,
        ];

        $sports = ( new Sport_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->all();
        $this->assertSame(
            [
                'badminton' => 'Badminton',
                'squash'    => 'Squash',
                'tennis'    => 'Tennis',
            ],
            $sports
        );
        $this->assertSame( 'Tennis', ( new Sport_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( 'tennis' ) );
        $this->assertFalse( ( new Sport_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( 'unknown' ) );
        $this->assertFalse( ( new Sport_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( null ) );
    }
}
