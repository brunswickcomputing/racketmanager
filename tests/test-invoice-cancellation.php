<?php
/**
 * Test Suite for Invoice cancellation (model guards, cancel(), send_cancellation())
 */

namespace {
    if ( ! defined( 'ABSPATH' ) ) {
        define( 'ABSPATH', __DIR__ . '/../' );
    }
    if ( ! defined( 'RACKETMANAGER_PATH' ) ) {
        define( 'RACKETMANAGER_PATH', dirname( __DIR__ ) . '/' );
    }
    if ( ! function_exists( 'get_stylesheet_directory' ) ) {
        function get_stylesheet_directory() { return ''; }
    }
    if ( ! function_exists( 'get_template_directory' ) ) {
        function get_template_directory() { return ''; }
    }
    global $mock_sent_emails, $mock_mail_throws;
    $mock_sent_emails = array();
    $mock_mail_throws = false;
    if ( ! function_exists( '__' ) ) {
        function __( string $text, string $domain = 'default' ): string { return $text; }
    }
    if ( ! function_exists( 'esc_html__' ) ) {
        function esc_html__( string $text, string $domain = 'default' ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
    }
    if ( ! function_exists( 'esc_html' ) ) {
        function esc_html( $text ): string { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
    }
    if ( ! function_exists( 'esc_attr' ) ) {
        function esc_attr( $text ): string { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
    }
    if ( ! function_exists( 'esc_url' ) ) {
        function esc_url( string $url ): string { return $url; }
    }
    if ( ! function_exists( 'esc_html_e' ) ) {
        function esc_html_e( string $text, string $domain = 'default' ): void { echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
    }
    if ( ! function_exists( 'get_option' ) ) {
        function get_option( string $option, $default = false ) { return $default; }
    }
    if ( ! function_exists( 'wp_json_encode' ) ) {
        function wp_json_encode( $data ): string { return json_encode( $data ); }
    }
    if ( ! function_exists( 'wp_cache_set' ) ) {
        function wp_cache_set( $key, $val, $group = '' ): bool { return true; }
    }
    if ( ! function_exists( 'wp_cache_get' ) ) {
        function wp_cache_get( $key, $group = '' ) { return false; }
    }
    if ( ! function_exists( 'wp_mail' ) ) {
        function wp_mail( $to, $subject, $message, $headers = '' ): bool {
            global $mock_sent_emails, $mock_mail_throws;
            if ( $mock_mail_throws ) {
                throw new \RuntimeException( 'mail failure' );
            }
            $mock_sent_emails[] = compact( 'to', 'subject', 'message', 'headers' );
            return true;
        }
    }
    if ( ! function_exists( 'get_player' ) ) {
        function get_player( $id ) { return null; }
    }
    if ( ! function_exists( 'get_charge' ) ) {
        function get_charge( $id ) { return 999 === (int) $id ? null : new \stdClass(); }
    }
    if ( ! function_exists( 'get_club' ) ) {
        function get_club( $id ) { return null; }
    }
    if ( ! function_exists( 'get_tournament' ) ) {
        function get_tournament( $id, $type = 'id' ) { return null; }
    }
}

namespace Racketmanager {

    use stdClass;
    use Racketmanager\shortcodes\Shortcodes;

    function assert_true( bool $condition, string $message ): void {
        if ( ! $condition ) {
            echo "[-] FAILED: $message\n";
            exit( 1 );
        }
        echo "[+] PASSED: $message\n";
    }

    require_once RACKETMANAGER_PATH . 'include/class-util.php';
    require_once RACKETMANAGER_PATH . 'include/shortcodes/class-shortcodes.php';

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
        public function query( string $query ): int {
            $this->queries[] = $query;
            return 1;
        }
    };

    global $racketmanager;
    if ( ! class_exists( 'Racketmanager\RacketManager' ) ) {
        class RacketManager {
            public static function get_instance() {
                global $racketmanager;
                return $racketmanager;
            }
        }
    }
    $racketmanager = new class {
        public string $site_name = 'Leigh and Westcliff Tennis';
        public string $site_url  = 'https://example.com';
        public Shortcodes $shortcodes;
        public function __construct() { $this->shortcodes = new Shortcodes(); }
        public function get_options( string $group ): array {
            return 'billing' === $group ? array( 'billingEmail' => 'treasurer@example.com' ) : array();
        }
        public function get_confirmation_email( string $type ): string { return 'league.secretary@example.com'; }
    };

    require_once RACKETMANAGER_PATH . 'include/class-invoice.php';

    function make_invoice( string $status ): Invoice {
        $charge                    = new stdClass();
        $charge->season            = '2026';
        $charge->competition       = new stdClass();
        $charge->competition->type = 'league';
        $charge->competition->name = 'Winter League';
        $club                        = new stdClass();
        $club->name                  = 'Test Club';
        $club->match_secretary_name  = 'Sam Sec';
        $club->match_secretary_email = 'sam@example.com';
        $invoice                 = new Invoice();
        $invoice->id             = 200;
        $invoice->invoice_number = 1200;
        $invoice->club_id        = 5;
        $invoice->club           = $club;
        $invoice->charge_id      = 1;
        $invoice->charge         = $charge;
        $invoice->amount         = 50.00;
        $invoice->status         = $status;
        return $invoice;
    }

    global $mock_sent_emails, $mock_mail_throws;
    echo "=== Running Invoice Cancellation Tests ===\n\n";

    // 1. cancel() on sent invoice.
    $mock_sent_emails = array();
    $wpdb->queries    = array();
    $inv              = make_invoice( 'sent' );
    $inv->details     = json_decode( '{"existing":"keep"}' );
    $original_details = $inv->details;
    assert_true( $inv->cancel( 'Duplicate invoice' ) === true, 'cancel() on sent invoice returns true' );
    assert_true( 2 === count( $wpdb->queries ), 'Exactly two DB writes (details, status)' );
    $details_sql = $wpdb->queries[0];
    assert_true( str_contains( $details_sql, 'set `details` =' ) && str_contains( $details_sql, '`id` = 200' ), 'Details UPDATE issued for invoice 200' );
    assert_true( str_contains( $details_sql, 'cancelled_reason' ) && str_contains( $details_sql, 'Duplicate invoice' ) && str_contains( $details_sql, 'cancelled_date' ) && str_contains( $details_sql, 'keep' ), 'Persisted details contain reason, date and existing keys' );
    assert_true( str_contains( $wpdb->queries[1], "set `status` = 'cancelled' WHERE `id` = 200" ), 'Status UPDATE to cancelled issued after details' );
    assert_true( 'cancelled' === $inv->status, 'Status becomes cancelled' );
    assert_true( 'Duplicate invoice' === $inv->details->cancelled_reason, 'Reason stored in details' );
    assert_true( ! empty( $inv->details->cancelled_date ), 'Cancelled date stored in details' );
    assert_true( 'keep' === $inv->details->existing, 'Existing details preserved' );
    assert_true( ! isset( $original_details->cancelled_reason ), 'Original details object not mutated' );
    assert_true( 1 === count( $mock_sent_emails ), 'Cancellation email sent' );
    assert_true( str_contains( $mock_sent_emails[0]['to'], 'sam@example.com' ), 'Email sent to match secretary' );
    assert_true( str_contains( implode( ',', $mock_sent_emails[0]['headers'] ), 'treasurer@example.com' ), 'Treasurer cc' );
    assert_true( str_contains( $mock_sent_emails[0]['message'], 'Duplicate invoice' ), 'Email contains reason' );

    // 2. Blank reason stored as null; string details handled.
    foreach ( array( 'new', 'final', 'resent' ) as $status ) {
        $inv          = make_invoice( $status );
        $inv->details = '{"a":1}';
        assert_true( $inv->cancel( '   ' ) === true, "cancel() allowed from $status" );
        assert_true( null === $inv->details->cancelled_reason && 1 === $inv->details->a, "Blank reason null, string details preserved ($status)" );
    }

    // 3. cancel() on paid invoice fails without mutation.
    $mock_sent_emails = array();
    $wpdb->queries    = array();
    $inv              = make_invoice( 'paid' );
    $inv->details     = json_decode( '{"x":1}' );
    assert_true( $inv->cancel( 'nope' ) === false, 'cancel() on paid invoice returns false' );
    assert_true( 'paid' === $inv->status, 'Paid status unchanged' );
    assert_true( ! isset( $inv->details->cancelled_reason ), 'Paid invoice details unchanged' );
    assert_true( empty( $wpdb->queries ), 'No DB writes for failed cancel' );
    assert_true( empty( $mock_sent_emails ), 'No email for failed cancel' );
    assert_true( make_invoice( 'paid' )->set_status( 'cancelled' ) === false, 'set_status(cancelled) on paid returns false' );

    // 4. Cancelled invoice transitions.
    $inv = make_invoice( 'cancelled' );
    assert_true( $inv->set_status( 'sent' ) === false && 'cancelled' === $inv->status, 'cancelled -> sent refused' );
    assert_true( $inv->set_status( 'paid' ) === false && 'cancelled' === $inv->status, 'cancelled -> paid without force refused' );
    assert_true( $inv->set_status( 'sent', true ) === false, 'force only applies to paid' );
    assert_true( $inv->cancel() === false, 'cancel() on already cancelled refused' );
    assert_true( $inv->set_status( 'paid', true ) === true && 'paid' === $inv->status, 'cancelled -> paid with force allowed' );

    // 5. Email failure does not block cancellation.
    $mock_mail_throws = true;
    $inv              = make_invoice( 'sent' );
    assert_true( $inv->cancel( 'x' ) === true && 'cancelled' === $inv->status, 'Cancellation succeeds when email throws' );
    $mock_mail_throws = false;
    $inv              = make_invoice( 'sent' );
    $inv->club->match_secretary_email = '';
    assert_true( $inv->cancel() === true && 'cancelled' === $inv->status, 'Cancellation succeeds with no recipient' );

    // 6. Hydrating from a DB row with NULL date_due does not fatal.
    $row                    = new stdClass();
    $row->id                = 300;
    $row->charge_id         = 1;
    $row->club_id           = 0;
    $row->player_id         = 0;
    $row->status            = 'sent';
    $row->invoice_number    = 1300;
    $row->date              = '2026-12-01';
    $row->date_due          = null;
    $row->amount            = '50.00';
    $row->payment_reference = null;
    $row->purchase_order    = null;
    $row->details           = null;
    $inv                    = new Invoice( $row );
    assert_true( null === $inv->date_due && 300 === $inv->id, 'Invoice hydrates with NULL date_due' );
    assert_true( null === ( new Invoice() )->date_due, 'New invoice date_due defaults to null' );

    // 7. Hydrating invoice whose player/club/charge records are missing does not fatal.
    $row->id        = 1296;
    $row->player_id = 4242;
    $row->charge_id = 999;
    $inv            = new Invoice( clone $row );
    assert_true( 1296 === $inv->id && null === $inv->player && null === $inv->charge, 'Invoice 1296 hydrates with missing player and charge' );
    $mock_sent_emails = array();
    assert_true( $inv->send() === false && empty( $mock_sent_emails ), 'send() skips when player missing' );
    assert_true( $inv->send_cancellation() === false, 'send_cancellation() skips when player missing' );
    assert_true( $inv->send_payment_receipt() === false, 'Receipt skips when player missing' );
    $row->id        = 1297;
    $row->player_id = 0;
    $row->club_id   = 77;
    $inv            = new Invoice( clone $row );
    assert_true( null === $inv->club, 'Invoice hydrates with missing club' );
    assert_true( $inv->send() === false && empty( $mock_sent_emails ), 'send() skips when club missing' );
    $inv = make_invoice( 'sent' );
    $inv->charge = null;
    assert_true( $inv->send() === true && 1 === count( $mock_sent_emails ), 'send() tolerates missing charge' );
    assert_true( null === ( new Invoice() )->player && null === ( new Invoice() )->club, 'New invoice player/club default to null' );

    echo "\nAll invoice cancellation tests passed.\n";
}
