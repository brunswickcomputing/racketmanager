<?php
/**
 * Test Suite for charge invoice regeneration skipping cancelled invoices (club and player).
 * Production methods are extracted from source and executed against stubbed dependencies.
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

    use stdClass;

    function assert_true( bool $condition, string $message ): void {
        if ( ! $condition ) {
            echo "[-] FAILED: $message\n";
            exit( 1 );
        }
        echo "[+] PASSED: $message\n";
    }

    function extract_method( string $file, string $name ): string {
        $src  = file_get_contents( RACKETMANAGER_PATH . $file );
        $pos  = strpos( $src, 'public function ' . $name . '(' );
        assert_true( false !== $pos, "Method $name found in $file" );
        $open = strpos( $src, '{', strpos( $src, ')', $pos ) );
        for ( $i = $open, $d = 0; ; $i++ ) {
            if ( '{' === $src[ $i ] ) { ++$d; } elseif ( '}' === $src[ $i ] && 0 === --$d ) { break; }
        }
        return substr( $src, $pos, $i - $pos + 1 );
    }

    function __( $t, $d = 'default' ) { return $t; }
    function get_charge( $c ) { return $GLOBALS['test_charge']; }

    // DB: cancelled invoices stored as charge_id/column/id tuples.
    global $wpdb;
    $wpdb = new class {
        public string $racketmanager_invoices = 'wp_racketmanager_invoices';
        public array $cancelled = array();
        public function prepare( string $q, ...$args ): string {
            foreach ( $args as $a ) { $q = preg_replace( '/%[sdf]/', (string) $a, $q, 1 ); }
            return $q;
        }
        public function get_var( string $q ) {
            preg_match( '/`charge_id` = (\d+) AND `(\w+)` = (\d+) AND `status` = \'cancelled\'/', $q, $m );
            return in_array( "$m[1]:$m[2]:$m[3]", $this->cancelled, true ) ? '1' : '0';
        }
    };

    class Invoice {
        public static array $created = array();
        public $club_id;
        public function __construct( $o ) { foreach ( get_object_vars( $o ) as $k => $v ) { $this->$k = $v; } self::$created[] = $this; }
        public function set_amount( $a ) { $this->amount = $a; }
        public function set_details( $d ) {}
        public function send() { return true; }
        public function set_status( $s ) { $this->status = $s; return true; }
    }

    global $racketmanager;
    $racketmanager = new class { public array $msgs = array(); public function set_message( $m, $e = false ) { $this->msgs[] = $m; } };

    eval( 'namespace Racketmanager; use stdClass; class Charge_Harness { public $id = 9; public $date = "2026-01-01"; public $status; public $entries = array();'
        . ' public function get_club_entries() { return $this->entries; } public function set_status( $s ) { $this->status = $s; } '
        . extract_method( 'include/class-charge.php', 'has_cancelled_invoice' )
        . extract_method( 'include/class-charge.php', 'send_invoices' ) . ' }' );

    echo "=== Running Invoice Regeneration Tests ===\n\n";

    // 1. Club regeneration.
    $charge          = new Charge_Harness();
    $charge->entries = array( (object) array( 'id' => 4, 'fee' => 50 ), (object) array( 'id' => 5, 'fee' => 60 ) );
    $wpdb->cancelled = array( '9:club_id:4' );
    $charge->send_invoices();
    assert_true( 1 === count( Invoice::$created ) && 5 === Invoice::$created[0]->club_id, 'send_invoices creates invoice only for club without cancelled invoice' );
    assert_true( 'sent' === Invoice::$created[0]->status && 'final' === $charge->status, 'Remaining club invoice sent, charge finalised' );

    Invoice::$created = array();
    $wpdb->cancelled  = array( '9:club_id:4', '9:club_id:5' );
    $charge->status   = null;
    $charge->send_invoices();
    assert_true( empty( Invoice::$created ) && null === $charge->status, 'All clubs cancelled: no invoices recreated' );

    Invoice::$created = array();
    $wpdb->cancelled  = array( '8:club_id:4' );
    $charge->send_invoices();
    assert_true( 2 === count( Invoice::$created ), 'Cancelled invoice for another charge does not block' );

    // 2. Player regeneration guard (Tournament).
    $GLOBALS['test_charge'] = new Charge_Harness();
    eval( 'namespace Racketmanager; class Tournament_Harness { public $charge; ' . extract_method( 'include/class-tournament.php', 'has_cancelled_player_invoice' ) . ' }' );
    $t               = new Tournament_Harness();
    $t->charge       = (object) array( 'id' => 9 );
    $wpdb->cancelled = array( '9:player_id:7' );
    assert_true( $t->has_cancelled_player_invoice( 7 ), 'Player with cancelled invoice for charge detected' );
    assert_true( ! $t->has_cancelled_player_invoice( 8 ), 'Other player not blocked' );
    $wpdb->cancelled = array( '9:club_id:7' );
    assert_true( ! $t->has_cancelled_player_invoice( 7 ), 'Club cancellation with same id does not block player' );
    $t->charge = null;
    assert_true( ! $t->has_cancelled_player_invoice( 7 ), 'No charge: not blocked' );

    // 3. Guard wired only on entry path; withdrawal refund call unchanged.
    $src = file_get_contents( RACKETMANAGER_PATH . 'include/class-tournament.php' );
    preg_match_all( '/create_player_invoice\(\s*\$[^;]*;/', $src, $calls, PREG_OFFSET_CAPTURE );
    $guarded = 0;
    foreach ( $calls[0] as $c ) {
        $before = substr( $src, max( 0, $c[1] - 120 ), 120 );
        if ( str_contains( $before, 'has_cancelled_player_invoice' ) ) { ++$guarded; }
    }
    assert_true( 4 === count( $calls[0] ) && 1 === $guarded, 'Only the entry create_player_invoice call is guarded; withdrawal/partner-withdrawal calls untouched' );

    echo "\nAll invoice regeneration tests passed.\n";
}
