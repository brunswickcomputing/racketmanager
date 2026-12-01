<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\Finance;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Finance\Finance_Request_Parser;

require_once dirname( __DIR__, 5 ) . '/wp-stubs.php';

final class Finance_Request_Parser_Test extends TestCase {
    public function test_action_invoice_unslashes_and_trims_action(): void {
        $cmd = Finance_Request_Parser::action_invoice( 7, "pa\\id " );

        $this->assertSame( 7, $cmd->invoice_id );
        $this->assertSame( 'paid', $cmd->action );
    }

    public function test_set_purchase_order_unslashes_and_strips_tags(): void {
        $cmd = Finance_Request_Parser::set_purchase_order( [
            'invoiceId'     => '105',
            'purchaseOrder' => '<i>PO\\-1</i>',
            'modal'         => 'po-dialog',
        ] );

        $this->assertSame( 105, $cmd->invoice_id );
        $this->assertSame( 'PO-1', $cmd->purchase_order );
        $this->assertSame( 'po-dialog', $cmd->modal );
    }

    public function test_set_purchase_order_missing_keys_are_null(): void {
        $cmd = Finance_Request_Parser::set_purchase_order( [] );

        $this->assertNull( $cmd->invoice_id );
        $this->assertNull( $cmd->purchase_order );
        $this->assertNull( $cmd->modal );
    }

    public function test_generate_charge_invoices_charge_id_key_precedence(): void {
        $this->assertSame( 1, Finance_Request_Parser::generate_charge_invoices( [
            'chargesId'  => '1',
            'charges_id' => '2',
            'charge_id'  => '3',
        ] )->charge_id );

        $this->assertSame( 4, Finance_Request_Parser::generate_charge_invoices( [
            'chargesId' => '',
            'charge_id' => '4',
        ] )->charge_id );
    }

    public function test_generate_charge_invoices_send_email_key_precedence(): void {
        $this->assertFalse( Finance_Request_Parser::generate_charge_invoices( [
            'send_email' => '0',
            'send'       => '1',
        ] )->send_email );

        $this->assertFalse( Finance_Request_Parser::generate_charge_invoices( [
            'send' => 'false',
        ] )->send_email );
    }

    public function test_generate_charge_invoices_missing_keys_use_defaults(): void {
        $cmd = Finance_Request_Parser::generate_charge_invoices( [] );

        $this->assertSame( 0, $cmd->charge_id );
        $this->assertTrue( $cmd->send_email );
    }
}
