<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\General;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\General\General_Request_Parser;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once dirname( __DIR__, 5 ) . '/wp-stubs.php';

final class General_Request_Parser_Test extends TestCase {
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

    public function test_invoice_id_precedence_and_query_var_fallback(): void {
        $this->assertSame( 7, General_Request_Parser::invoice( [ 'id' => '7' ], [ 'id' => '8' ], [ 'id' => '9' ] )->id );
        $this->assertSame( 8, General_Request_Parser::invoice( [], [ 'id' => '8' ], [ 'id' => '9' ] )->id );
        $this->assertSame( 9, General_Request_Parser::invoice( [], [], [ 'id' => '9' ] )->id );

        $GLOBALS['query_vars'] = [ 'id' => '10' ];
        $this->assertSame( 10, General_Request_Parser::invoice()->id );
        $this->assertSame( 0, General_Request_Parser::invoice( [ 'id' => 'not-numeric' ] )->id );
    }

    public function test_purchase_order_sanitizes_modal_and_parses_request_id_precedence(): void {
        $modal = " a\\'<b>x</b> ";
        $query = General_Request_Parser::purchase_order( [ 'id' => '5', 'modal' => $modal ] );
        $this->assertSame( 5, $query->id );
        $this->assertSame( "a'x", $query->modal );

        $request_query = General_Request_Parser::purchase_order_from_request(
            [ 'invoiceId' => '7', 'id' => '8', 'modal' => $modal ]
        );
        $this->assertSame( 7, $request_query->id );
        $this->assertSame( "a'x", $request_query->modal );
    }

    public function test_player_decodes_query_var_slug_and_preserves_btm(): void {
        $query = General_Request_Parser::player(
            [],
            [ 'player_id' => 'John-Smith', 'btm' => '1' ],
            [ 'player_id' => 'ignored-name', 'btm' => '2' ]
        );

        $this->assertSame( 'john smith', $query->player_name );
        $this->assertSame( '1', $query->btm );
    }

    public function test_player_query_var_fallback_uses_isolated_query_vars_global(): void {
        $GLOBALS['query_vars'] = [ 'player_id' => 'Jane-Doe', 'btm' => '4' ];
        $query                 = General_Request_Parser::player();

        $this->assertSame( 'jane doe', $query->player_name );
        $this->assertSame( '4', $query->btm );
    }

    public function test_players_search_is_sanitized_and_shortcode_template_defaults_to_null(): void {
        $query = General_Request_Parser::players(
            'template=ignored',
            [ 'q' => 'query value' ],
            [ 'q' => ' <b>search &amp; find</b> ' ]
        );

        $this->assertSame( 'search &amp; find', $query->search_string );
        $this->assertNull( $query->template );
    }

    public function test_player_search_sanitizes_shortcode_values(): void {
        $query = General_Request_Parser::player_search( [ 'search' => " <script>name</script> ", 'template' => ' players ' ] );

        $this->assertSame( 'name', $query->search );
        $this->assertSame( 'players', $query->template );
    }

    public function test_alert_message_is_preserved_while_type_is_sanitized(): void {
        $query = General_Request_Parser::alert( [ 'msg' => '<b>Important</b>', 'type' => ' <em>warning</em> ' ] );

        $this->assertSame( '<b>Important</b>', $query->msg );
        $this->assertSame( 'warning', $query->type );
        $this->assertNull( $query->template );
    }
}
