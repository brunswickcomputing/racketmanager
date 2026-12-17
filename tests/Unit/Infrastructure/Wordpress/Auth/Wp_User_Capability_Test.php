<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Auth;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Auth\Wp_User_Capability;

final class Wp_User_Capability_Test extends TestCase {
    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_user_can_callback'] );
    }

    public function test_forwards_arguments_and_returns_result(): void {
        $calls = array();
        $GLOBALS['wp_stubs_user_can_callback'] = static function ( $user, $cap ) use ( &$calls ) {
            $calls[] = array( $user, $cap );
            return 5 === $user;
        };
        $c = new Wp_User_Capability();
        $this->assertTrue( $c->user_can( 5, 'manage_options' ) );
        $this->assertFalse( $c->user_can( 6, 'edit_posts' ) );
        $this->assertSame( array( array( 5, 'manage_options' ), array( 6, 'edit_posts' ) ), $calls );
    }
}
