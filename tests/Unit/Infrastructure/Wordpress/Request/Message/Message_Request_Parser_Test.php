<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\Message;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Message\Message_Request_Parser;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once dirname( __DIR__, 5 ) . '/wp-stubs.php';

final class Message_Request_Parser_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_GET     = [];
        $_POST    = [];
        $_REQUEST = [];
        unset( $GLOBALS['wp_query'] );
        $GLOBALS['query_vars'] = [];
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    #[DataProvider( 'message_identifier_cases' )]
    public function test_message_identifier_precedence(
        array $atts,
        array $query_vars,
        array $get,
        ?int $expected_id
    ): void {
        $query = Message_Request_Parser::message( $atts, $query_vars, $get );

        $this->assertSame( $expected_id, $query->message_id );
    }

    public static function message_identifier_cases(): array {
        return [
            'shortcode id wins over every request source' => [
                [ 'id' => '42' ],
                [ 'message_id' => '41', 'id' => '40' ],
                [ 'id' => '39', 'message_id' => '38', 'message' => '37' ],
                42,
            ],
            'query message_id wins over query id and GET' => [
                [],
                [ 'message_id' => '41', 'id' => '40' ],
                [ 'id' => '39', 'message_id' => '38', 'message' => '37' ],
                41,
            ],
            'query id wins over GET id' => [
                [],
                [ 'id' => '40' ],
                [ 'id' => '39', 'message_id' => '38' ],
                40,
            ],
            'GET id wins over GET message_id' => [
                [],
                [],
                [ 'id' => '39', 'message_id' => '38', 'message' => '37' ],
                39,
            ],
            'GET message_id wins over GET message' => [
                [],
                [],
                [ 'message_id' => '38', 'message' => '37' ],
                38,
            ],
            'GET message is the final fallback' => [
                [],
                [],
                [ 'message' => '37' ],
                37,
            ],
            'zero query message id falls through to query id' => [
                [],
                [ 'message_id' => '0', 'id' => '40' ],
                [ 'id' => '39' ],
                40,
            ],
            'missing id resolves to null' => [ [], [], [], null ],
        ];
    }

    public function test_message_shortcode_defaults_string_attributes_and_template_sanitization(): void {
        $default_query = Message_Request_Parser::message( 'id="7" template="ignored"' );
        $this->assertNull( $default_query->message_id );
        $this->assertSame( '', $default_query->template );

        $query = Message_Request_Parser::message( [ 'template' => "member\\'s <b>inbox</b>" ] );
        $this->assertSame( "member's inbox", $query->template );

        $messages = Message_Request_Parser::messages( [ 'template' => '  <i>all messages</i>  ' ], [], [], true, 123 );
        $this->assertSame( 'all messages', $messages->template );
        $this->assertTrue( $messages->is_logged_in );
        $this->assertSame( 123, $messages->user_id );

        $default_messages = Message_Request_Parser::messages( 'template="ignored"' );
        $this->assertSame( '', $default_messages->template );
        $this->assertFalse( $default_messages->is_logged_in );
        $this->assertNull( $default_messages->user_id );
    }

    public function test_message_user_context_passthrough(): void {
        $query = Message_Request_Parser::message( [], [], [], true, 123 );

        $this->assertTrue( $query->is_logged_in );
        $this->assertSame( 123, $query->user_id );
    }
}
