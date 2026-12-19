<?php
/**
 * Test Suite for Stripe update_payment() on cancelled invoices using the real Invoice class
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
        function get_charge( $id ) { return null; }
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
    $racketmanager->invoices = array();
    $racketmanager_store     = $racketmanager;
    $racketmanager = new class( $racketmanager_store ) {
        public array $invoices = array();
        public function __construct( public $inner ) {}
        public function __get( $n ) { return $this->inner->$n; }
        public function get_options( string $g ): array { return $this->inner->get_options( $g ); }
        public function get_confirmation_email( string $t ): string { return $this->inner->get_confirmation_email( $t ); }
        public function get_invoices( $args ) { return $this->invoices; }
    };

    $src  = file_get_contents( RACKETMANAGER_PATH . 'include/class-stripe-settings.php' );
    $pos  = strpos( $src, 'public function update_payment(' );
    $open = strpos( $src, '{', strpos( $src, ')', $pos ) );
    for ( $i = $open, $d = 0; ; $i++ ) {
        if ( '{' === $src[ $i ] ) { ++$d; } elseif ( '}' === $src[ $i ] && 0 === --$d ) { break; }
    }
    eval( 'namespace Racketmanager; class Stripe_Harness { ' . substr( $src, $pos, $i - $pos + 1 ) . ' }' );

    function make_player_invoice( string $status, string $ref ): Invoice {
        $charge                    = new stdClass();
        $charge->season            = '2026';
        $charge->competition       = new stdClass();
        $charge->competition->type = 'tournament';
        $charge->competition->name = 'Summer Open';
        $player                    = new stdClass();
        $player->display_name      = 'Pat Player';
        $player->email             = 'pat@example.com';
        $inv                    = new Invoice();
        $inv->id                = 300;
        $inv->invoice_number    = 1300;
        $inv->player_id         = 7;
        $inv->player            = $player;
        $inv->charge_id         = 2;
        $inv->charge            = $charge;
        $inv->amount            = 25.00;
        $inv->status            = $status;
        $inv->payment_reference = $ref;
        $inv->details           = json_decode( '{"fee":25,"cancelled_reason":"dup"}' );
        return $inv;
    }

    global $mock_sent_emails;
    echo "=== Running Stripe paid-after-cancellation Tests ===\n\n";

    // 1. Cancelled invoice paid via Stripe.
    $mock_sent_emails        = array();
    $wpdb->queries           = array();
    $inv                     = make_player_invoice( 'cancelled', 'pi_1' );
    $racketmanager->invoices = array( $inv );
    ( new Stripe_Harness() )->update_payment( 'pi_1' );
    assert_true( 'paid' === $inv->status, 'Real Invoice guard allows forced paid from cancelled' );
    assert_true( ! empty( $inv->details->paid_after_cancellation ), 'paid_after_cancellation flagged' );
    assert_true( 'dup' === $inv->details->cancelled_reason && 25 === $inv->details->fee, 'Existing details preserved' );
    $all = implode( "\n", $wpdb->queries );
    assert_true( str_contains( $all, 'set `details` =' ) && str_contains( $all, 'paid_after_cancellation' ) && str_contains( $all, 'cancelled_reason' ), 'Details with flag persisted to DB' );
    assert_true( str_contains( $all, "set `status` = 'paid' WHERE `id` = 300" ), 'Paid status persisted to DB' );
    assert_true( strpos( $all, 'set `details`' ) < strpos( $all, 'set `status`' ), 'Details written before status' );
    assert_true( 'pi_1' === $inv->payment_reference, 'Payment reference retained' );
    assert_true( 1 === count( $mock_sent_emails ) && str_contains( $mock_sent_emails[0]['to'], 'pat@example.com' ), 'Payment receipt sent to player' );

    // 2. Pending/failed leave cancelled invoice untouched.
    foreach ( array( 'pending', 'failed' ) as $st ) {
        $mock_sent_emails        = array();
        $wpdb->queries           = array();
        $inv                     = make_player_invoice( 'cancelled', 'pi_2' );
        $racketmanager->invoices = array( $inv );
        ( new Stripe_Harness() )->update_payment( 'pi_2', $st );
        assert_true( 'cancelled' === $inv->status && empty( $inv->details->paid_after_cancellation ) && empty( $wpdb->queries ) && empty( $mock_sent_emails ), "$st leaves cancelled invoice untouched" );
    }

    // 3. Normal invoice paid without flag.
    $mock_sent_emails        = array();
    $wpdb->queries           = array();
    $inv                     = make_player_invoice( 'sent', 'pi_3' );
    $racketmanager->invoices = array( $inv );
    ( new Stripe_Harness() )->update_payment( 'pi_3' );
    assert_true( 'paid' === $inv->status && empty( $inv->details->paid_after_cancellation ), 'Normal invoice paid, no flag' );
    assert_true( 1 === count( $wpdb->queries ) && 1 === count( $mock_sent_emails ), 'Normal invoice: status write + receipt only' );

    // 4. Direct non-forced paid still refused by real guard.
    assert_true( make_player_invoice( 'cancelled', 'x' )->set_status( 'paid' ) === false, 'Unforced paid on cancelled refused' );

    echo "\nAll Stripe cancellation tests passed.\n";
}
