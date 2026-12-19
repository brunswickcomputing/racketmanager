<?php
/**
 * Test Suite for cancelled invoices: payment intent refusal (production method evaluated in a harness).
 */

namespace {
    if ( ! defined( 'ABSPATH' ) ) {
        define( 'ABSPATH', __DIR__ . '/../' );
    }
    if ( ! defined( 'RACKETMANAGER_PATH' ) ) {
        define( 'RACKETMANAGER_PATH', dirname( __DIR__ ) . '/' );
    }
}

namespace Racketmanager {

    class Json_Exit extends \Exception {}

    function assert_true( bool $condition, string $message ): void {
        if ( ! $condition ) {
            echo "[-] FAILED: $message\n";
            exit( 1 );
        }
        echo "[+] PASSED: $message\n";
    }

    function extract_method( string $file, string $name ): string {
        $src = file_get_contents( RACKETMANAGER_PATH . $file );
        $pos = strpos( $src, 'public function ' . $name . '(' );
        assert_true( false !== $pos, "Method $name found in $file" );
        $open  = strpos( $src, '{', strpos( $src, ')', $pos ) );
        $depth = 0;
        $len   = strlen( $src );
        for ( $i = $open; $i < $len; $i++ ) {
            if ( '{' === $src[ $i ] ) {
                ++$depth;
            } elseif ( '}' === $src[ $i ] ) {
                --$depth;
                if ( 0 === $depth ) {
                    return substr( $src, $pos, $i - $pos + 1 );
                }
            }
        }
        return '';
    }

    function __( $t, $d = 'default' ) { return $t; }
    function wp_send_json_error( $data, $status = null ) { throw new Json_Exit( is_string( $data ) ? $data : wp_json_encode_stub( $data ) ); }
    function wp_send_json_success( $data ) { throw new Json_Exit( 'success' ); }
    function wp_json_encode_stub( $d ) { return json_encode( $d ); }
    function get_tournament_entry( $id ) { return (object) array( 'id' => $id, 'player_id' => 1, 'tournament_id' => 1 ); }
    function get_invoice( $id ) { return $GLOBALS['test_invoice']; }
    function get_player( $id ) { $GLOBALS['intent_reached'] = true; return (object) array( 'display_name' => 'P' ); }
    function get_tournament( $id ) { return (object) array( 'name' => 'T' ); }

    // 1. Payment intent refused for cancelled invoice.
    eval( 'namespace Racketmanager; class Ajax_Harness { ' . extract_method( 'include/ajax/class-ajax-tournament.php', 'tournament_payment_create' ) . ' }' );
    $GLOBALS['test_invoice']   = (object) array( 'id' => 5, 'status' => 'cancelled', 'amount' => 10 );
    $GLOBALS['intent_reached'] = false;
    $_POST                     = array( 'tournament_entry' => 3, 'invoiceId' => 5 );
    $msg                       = null;
    try {
        ( new Ajax_Harness() )->tournament_payment_create();
    } catch ( Json_Exit $e ) {
        $msg = $e->getMessage();
    }
    assert_true( 'Payment request has been cancelled' === $msg, 'payment intent refused for cancelled invoice' );
    assert_true( ! $GLOBALS['intent_reached'], 'no Stripe intent creation attempted for cancelled invoice' );
    $_POST = array();

    echo "All invoice cancellation payment tests passed.\n";
}
