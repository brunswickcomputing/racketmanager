<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Util;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\Player\Player_Hydration_DTO;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Util\Util;
use stdClass;

final class Util_Step3_Characterization_Test extends TestCase {

    protected function tearDown(): void {
        unset(
            $GLOBALS['wp_stubs_translate_callback'],
            $GLOBALS['wp_stubs_next_scheduled_callback'],
            $GLOBALS['wp_stubs_clear_scheduled_hook_callback']
        );
        parent::tearDown();
    }

    public function test_get_players_list_delegates_to_player_index_util(): void {
        $player1 = new Player( new Player_Hydration_DTO( id: 1, firstname: 'Roger', surname: 'Federer' ) );
        $player2 = new Player( new Player_Hydration_DTO( id: 2, firstname: 'Rafael', surname: 'Nadal' ) );

        $grouped = Util::get_players_list( [ $player2, $player1 ] );

        $this->assertArrayHasKey( 'F', $grouped );
        $this->assertArrayHasKey( 'N', $grouped );
        $this->assertSame( 'Federer, Roger', $grouped['F'][0]->index );
        $this->assertSame( 'Nadal, Rafael', $grouped['N'][0]->index );
    }

    public function test_get_players_list_handles_stdclass(): void {
        $row            = new stdClass();
        $row->firstname = 'Carlos';
        $row->surname   = 'Alcaraz';

        $grouped = Util::get_players_list( [ $row ] );

        $this->assertArrayHasKey( 'A', $grouped );
        $this->assertSame( 'Alcaraz, Carlos', $grouped['A'][0]->index );
    }

    public function test_clear_scheduled_event_delegates_to_wp_scheduler(): void {
        $cleared   = false;
        $hook_name = 'test_maintenance_hook';
        $hook_args = [ 10 ];

        $GLOBALS['wp_stubs_next_scheduled_callback'] = static function ( string $hook, array $args ) use ( $hook_name, $hook_args ): int|false {
            return $hook === $hook_name && $args === $hook_args ? 123456789 : false;
        };

        $GLOBALS['wp_stubs_clear_scheduled_hook_callback'] = function ( string $hook, array $args ) use ( &$cleared, $hook_name, $hook_args ): int {
            if ( $hook === $hook_name && $args === $hook_args ) {
                $cleared = true;
                return 1;
            }
            return 0;
        };

        Util::clear_scheduled_event( $hook_name, $hook_args );
        $this->assertTrue( $cleared );
    }

    public function test_get_error_message_and_field_delegate_to_auth_error_lookup(): void {
        $this->assertSame( 'You need to enter a password to login.', Util::get_error_message( 'empty_password' ) );
        $this->assertSame( 'user_pass', Util::get_error_field( 'empty_password' ) );

        $this->assertSame( 'user_login', Util::get_error_field( 'email' ) );
        $this->assertSame( 'top', Util::get_error_field( 'unknown_field' ) );
        $this->assertSame( 'unknown_message', Util::get_error_message( 'unknown_message' ) );
    }

    public function test_get_email_opt_ins_and_opt_in_delegate_to_email_opt_in_lookup(): void {
        $opt_ins = Util::get_email_opt_ins();
        $this->assertSame( [ '1' => 'Tournament notification' ], $opt_ins );

        $this->assertSame( 'Tournament notification', Util::get_email_opt_in( '1' ) );
        $this->assertSame( 'Unknown', Util::get_email_opt_in( 'missing' ) );
    }

    public function test_translated_callbacks_work_through_util_facade(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'loc: ' . $text : $text;

        $this->assertSame( 'loc: Incorrect password.', Util::get_error_message( 'incorrect_password' ) );
        $this->assertSame( 'loc: Tournament notification', Util::get_email_opt_in( '1' ) );
        $this->assertSame( 'loc: Unknown', Util::get_email_opt_in( 'missing' ) );
    }
}
