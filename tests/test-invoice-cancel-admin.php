<?php
/**
 * Test Suite for invoice cancellation queries (get_invoices filters) and admin routing.
 *
 * The production methods are extracted from source and evaluated in lightweight
 * harness classes to avoid loading the full plugin bootstrap.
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

    function assert_true( bool $condition, string $message ): void {
        if ( ! $condition ) {
            echo "[-] FAILED: $message\n";
            exit( 1 );
        }
        echo "[+] PASSED: $message\n";
    }

    function get_invoice( $id ) {
        return $GLOBALS['bulk_invoices'][ $id ] ?? (object) array( 'id' => $id );
    }

    require_once RACKETMANAGER_PATH . 'include/class-util.php';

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

    global $wpdb;
    $wpdb = new class {
        public string $racketmanager_invoices = 'wp_racketmanager_invoices';
        public array $queries = array();
        public function prepare( string $query, ...$args ): string {
            foreach ( $args as $arg ) {
                $replacement = is_numeric( $arg ) ? $arg : "'" . addslashes( (string) $arg ) . "'";
                $query       = preg_replace( '/%[sdf]/', (string) $replacement, $query, 1 );
            }
            return $query;
        }
        public function get_results( string $query ): array {
            $this->queries[] = $query;
            return array();
        }
    };

    eval( 'namespace Racketmanager; class Query_Harness { ' . extract_method( 'include/class-racketmanager.php', 'get_invoices' ) . ' }' );
    eval( 'namespace Racketmanager; class Admin_Harness { ' . extract_method( 'include/admin/class-admin-finances.php', 'apply_invoice_status' ) . ' }' );

    $q = new Query_Harness();

    // open filter excludes paid and cancelled.
    $wpdb->queries = array();
    $q->get_invoices( array( 'status' => 'open' ) );
    $sql = $wpdb->queries[0];
    assert_true( str_contains( $sql, "`status` NOT IN ('paid','cancelled')" ), 'open filter excludes paid and cancelled' );
    assert_true( ! str_contains( $sql, 'date_due' ), 'open filter has no due date condition' );

    // overdue filter excludes paid and cancelled.
    $wpdb->queries = array();
    $q->get_invoices( array( 'status' => 'overdue' ) );
    $sql = $wpdb->queries[0];
    assert_true( str_contains( $sql, "`status` NOT IN ('paid','cancelled') AND `date_due` < CURDATE()" ), 'overdue filter excludes paid and cancelled' );

    // cancelled filter selects only cancelled.
    $wpdb->queries = array();
    $q->get_invoices( array( 'status' => 'cancelled', 'type' => 'club' ) );
    $sql = $wpdb->queries[0];
    assert_true( str_contains( $sql, "`status` = 'cancelled'" ), 'cancelled filter selects cancelled invoices' );
    assert_true( ! str_contains( $sql, 'NOT IN' ), 'cancelled filter does not use open exclusion' );
    assert_true( str_contains( $sql, '`club_id` IS NOT NULL' ), 'cancelled filter combines with type' );

    // paid filter unchanged.
    $wpdb->queries = array();
    $q->get_invoices( array( 'status' => 'paid' ) );
    assert_true( str_contains( $wpdb->queries[0], "`status` = 'paid'" ), 'paid filter unchanged' );

    // Admin routing.
    $make = function ( bool $result ) {
        return new class( $result ) {
            public array $calls = array();
            public function __construct( private bool $result ) {}
            public function cancel( ?string $reason = null ): bool {
                $this->calls[] = array( 'cancel', $reason );
                return $this->result;
            }
            public function set_status( string $status, bool $force = false ): bool {
                $this->calls[] = array( 'set_status', $status );
                return $this->result;
            }
        };
    };
    $admin = new Admin_Harness();

    $inv = $make( true );
    assert_true( $admin->apply_invoice_status( $inv, 'cancelled', 'Withdrawn' ), 'cancelled routes to cancel() and succeeds' );
    assert_true( array( array( 'cancel', 'Withdrawn' ) ) === $inv->calls, 'cancel() called once with reason, set_status not called' );

    $inv = $make( true );
    $admin->apply_invoice_status( $inv, 'cancelled', '   ' );
    assert_true( array( array( 'cancel', null ) ) === $inv->calls, 'blank reason passed as null' );

    $inv = $make( false );
    assert_true( false === $admin->apply_invoice_status( $inv, 'cancelled', 'x' ), 'failed cancel() returns false to admin' );

    $inv = $make( true );
    assert_true( $admin->apply_invoice_status( $inv, 'paid' ), 'other statuses route to set_status' );
    assert_true( array( array( 'set_status', 'paid' ) ) === $inv->calls, 'set_status called with status, cancel not called' );

    $inv = $make( false );
    assert_true( false === $admin->apply_invoice_status( $inv, 'sent' ), 'failed set_status returns false to admin' );

    // Bulk handler: "-1" (no action) sentinel must not change any invoice.
    if ( ! function_exists( 'check_admin_referer' ) ) {
        function check_admin_referer( $a ) { $GLOBALS['bulk_nonce_checked'] = true; return true; }
    }
    if ( ! function_exists( 'current_user_can' ) ) {
        function current_user_can( $c ) { return true; }
    }
    if ( ! function_exists( 'sanitize_text_field' ) ) {
        function sanitize_text_field( $s ) { return trim( (string) $s ); }
    }
    if ( ! function_exists( 'sanitize_textarea_field' ) ) {
        function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
    }
    if ( ! function_exists( 'wp_unslash' ) ) {
        function wp_unslash( $s ) { return $s; }
    }
    if ( ! function_exists( 'Racketmanager\__' ) && ! function_exists( '__' ) ) {
        function __( $t, $d = 'default' ) { return $t; }
    }
    $bulk_src = extract_method( 'include/admin/class-admin-finances.php', 'get_invoice_actions' );
    $bulk_src = preg_replace( '/return\s+\$racketmanager->get_invoices\(.*?\);/s', 'return array();', $bulk_src );
    eval( 'namespace Racketmanager; class Bulk_Harness { public array $msgs = array(); public array $applied = array();
        public function set_message( $m, $e = false ) { $this->msgs[] = array( $m, $e ); } public function show_message() {}
        public function apply_invoice_status( $i, $s, $r = null ) { $this->applied[] = array( $i->id, $s, $r ); return true; } '
        . $bulk_src . ' }' );
    $bulk_inv                 = new \stdClass();
    $bulk_inv->id             = 7;
    $bulk_inv->invoice_number = 1007;
    $bulk_inv->status         = 'sent';
    $GLOBALS['bulk_invoices'] = array( 7 => $bulk_inv );
    foreach ( array( '-1', '' ) as $sentinel ) {
        $GLOBALS['bulk_nonce_checked'] = false;
        $_POST   = array( 'doActionInvoices' => 1, 'action' => $sentinel, 'invoice' => array( '7' ) );
        $harness = new Bulk_Harness();
        $harness->get_invoice_actions( '', null, null );
        assert_true( empty( $harness->applied ) && empty( $harness->msgs ) && ! $GLOBALS['bulk_nonce_checked'], "bulk no-action sentinel '$sentinel' changes nothing" );
    }
    $_POST   = array( 'doActionInvoices' => 1, 'action' => 'cancelled', 'bulk_cancelled_reason' => 'dup', 'invoice' => array( '7' ) );
    $harness = new Bulk_Harness();
    $harness->get_invoice_actions( '', null, null );
    assert_true( array( array( 7, 'cancelled', 'dup' ) ) === $harness->applied, 'bulk cancelled action routes with reason' );
    $_POST = array();

    echo "All invoice cancellation admin/query tests passed.\n";
}
