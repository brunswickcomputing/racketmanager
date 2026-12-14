<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Application\Ports\Logger_Interface;
use Racketmanager\Application\Ports\Transaction_Manager_Interface;
use Racketmanager\Application\Ports\Translator_Interface;
use Racketmanager\Infrastructure\Wordpress\Wp_Current_User;
use Racketmanager\Infrastructure\Wordpress\Wp_Logger;
use Racketmanager\Infrastructure\Wordpress\Wp_Translator;
use Racketmanager\Infrastructure\Wordpress\Wpdb_Transaction_Manager;
use Racketmanager\Services\Container\Providers\Core_Service_Provider;
use Racketmanager\Services\Container\Simple_Container;

final class Wp_Runtime_Adapters_Test extends TestCase {
    protected function tearDown(): void {
        unset(
            $GLOBALS['wp_stubs_get_current_user_id'],
            $GLOBALS['wp_stubs_current_user_id'],
            $GLOBALS['wp_stubs_current_user_can_callback'],
            $GLOBALS['wp_stubs_translate_callback'],
            $GLOBALS['wp_stubs_the_ID']
        );
        parent::tearDown();
    }

    public function test_translator_uses_plugin_text_domain(): void {
        $seen                                    = array();
        $GLOBALS['wp_stubs_translate_callback'] = static function ( $text, $domain ) use ( &$seen ) {
            $seen = array( $text, $domain );
            return 'Translated';
        };
        $t = new Wp_Translator();
        $this->assertInstanceOf( Translator_Interface::class, $t );
        $this->assertSame( 'Translated', $t->translate( 'Hello' ) );
        $this->assertSame( array( 'Hello', 'racketmanager' ), $seen );
    }

    public function test_current_user_reports_id_and_capability(): void {
        $GLOBALS['wp_stubs_get_current_user_id']      = 7;
        $GLOBALS['wp_stubs_current_user_id']          = 7;
        $GLOBALS['wp_stubs_current_user_can_callback'] = static fn( $cap ) => 'manage_options' === $cap;
        $u = new Wp_Current_User();
        $this->assertInstanceOf( Current_User_Interface::class, $u );
        $this->assertSame( 7, $u->id() );
        $this->assertTrue( $u->can( 'manage_options' ) );
        $this->assertFalse( $u->can( 'edit_posts' ) );
    }

    public function test_logger_writes_message_and_context(): void {
        $file = tempnam( sys_get_temp_dir(), 'rmlog' );
        $old  = ini_set( 'error_log', $file ); // phpcs:ignore WordPress.PHP.IniSet.Risky
        $l    = new Wp_Logger();
        $this->assertInstanceOf( Logger_Interface::class, $l );
        $l->error( 'failure', array( 'id' => 3 ) );
        $l->error( 'bad', array( 'x' => "\xB1\x31" ) );
        ini_set( 'error_log', (string) $old ); // phpcs:ignore WordPress.PHP.IniSet.Risky
        $out = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
        $this->assertStringContainsString( 'failure {"id":3}', $out );
        $this->assertStringContainsString( 'bad [unencodable context]', $out );
    }

    public function test_container_binds_runtime_ports_with_shared_transaction_manager(): void {
        $c = new Simple_Container();
        ( new Core_Service_Provider() )->register( $c );
        $this->assertInstanceOf( Wp_Translator::class, $c->get( Translator_Interface::class ) );
        $this->assertInstanceOf( Wp_Current_User::class, $c->get( Current_User_Interface::class ) );
        $this->assertInstanceOf( Wp_Logger::class, $c->get( Logger_Interface::class ) );
        $m = $c->get( Transaction_Manager_Interface::class );
        $this->assertInstanceOf( Wpdb_Transaction_Manager::class, $m );
        $this->assertSame( $m, $c->get( Transaction_Manager_Interface::class ) );
    }

    public function test_current_post_adapter_and_binding(): void {
        $GLOBALS['wp_stubs_the_ID'] = 12;
        $post = new \Racketmanager\Infrastructure\Wordpress\Wp_Current_Post();
        $this->assertInstanceOf( \Racketmanager\Application\Ports\Current_Post_Interface::class, $post );
        $this->assertSame( 12, $post->id() );
        $this->assertSame( 'https://example.test/page/5', $post->permalink( 5 ) );

        $GLOBALS['wp_stubs_the_ID'] = false;
        $this->assertSame( 0, $post->id() );

        $c = new Simple_Container();
        ( new Core_Service_Provider() )->register( $c );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Wp_Current_Post::class, $c->get( \Racketmanager\Application\Ports\Current_Post_Interface::class ) );
    }
}
