<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Gateways\Mail;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Ports\Logger_Interface;
use Racketmanager\Infrastructure\Gateways\Mail\Wp_Mailer;

class Wp_Mailer_Test extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wp_mail_calls'] = [];
    }

    protected function tearDown(): void {
        $GLOBALS['wp_mail_calls'] = [];
        unset( $GLOBALS['wp_mail_return'], $GLOBALS['wp_mail_failure'] );
        parent::tearDown();
    }

    public function test_implements_mailer_interface(): void {
        $mailer = new Wp_Mailer( $this->createStub( Logger_Interface::class ) );
        $this->assertInstanceOf( Mailer_Interface::class, $mailer );
    }

    public function test_send_forwards_all_arguments_to_wp_mail(): void {
        $mailer = new Wp_Mailer( $this->createStub( Logger_Interface::class ) );
        $to = 'user@example.com';
        $subject = 'Match Rescheduled';
        $message = 'Your match has been moved to Sunday.';
        $headers = [ 'Content-Type: text/html', 'From: admin@example.com' ];
        $attachments = [ '/tmp/schedule.pdf' ];

        $result = $mailer->send( $to, $subject, $message, $headers, $attachments );

        $this->assertTrue( $result );
        $this->assertCount( 1, $GLOBALS['wp_mail_calls'] );
        $call = $GLOBALS['wp_mail_calls'][0];
        $this->assertSame( $to, $call['to'] );
        $this->assertSame( $subject, $call['subject'] );
        $this->assertSame( $message, $call['message'] );
        $this->assertSame( $headers, $call['headers'] );
        $this->assertSame( $attachments, $call['attachments'] );
    }

    public function test_send_returns_false_for_empty_recipients(): void {
        $logger = $this->createMock( Logger_Interface::class );
        $logger->expects( $this->exactly( 3 ) )->method( 'error' )
            ->with( $this->stringContains( 'missing recipient' ), $this->callback( static fn( array $c ): bool => true === $c['recipient_empty'] ) );
        $mailer = new Wp_Mailer( $logger );

        $this->assertFalse( $mailer->send( '', 'Subject', 'Message' ) );
        $this->assertFalse( $mailer->send( null, 'Subject', 'Message' ) );
        $this->assertFalse( $mailer->send( [], 'Subject', 'Message' ) );
        $this->assertEmpty( $GLOBALS['wp_mail_calls'] );
    }

    public function test_send_returns_false_for_null_subject_or_message(): void {
        $logger = $this->createMock( Logger_Interface::class );
        $logger->expects( $this->exactly( 2 ) )->method( 'error' );
        $mailer = new Wp_Mailer( $logger );

        $this->assertFalse( $mailer->send( 'user@example.com', null, 'Message' ) );
        $this->assertFalse( $mailer->send( 'user@example.com', 'Subject', null ) );
        $this->assertEmpty( $GLOBALS['wp_mail_calls'] );
    }

    public function test_false_result_logs_redacted_error_and_unhooks(): void {
        $GLOBALS['wp_mail_return']  = false;
        $GLOBALS['wp_mail_failure'] = new \WP_Error( 'wp_mail_failed', 'Invalid address: (to): bob@example.com' );
        $logger                     = $this->createMock( Logger_Interface::class );
        $logger->expects( $this->once() )->method( 'error' )->with(
            'wp_mail returned false',
            $this->callback(
                static fn( array $c ): bool => 'Subject' === $c['subject']
                    && 1 === $c['recipient_count']
                    && true === $c['recipient_has_address']
                    && isset( $c['error'] )
                    && str_starts_with( $c['error'], 'Invalid address: (to): ' )
                    && str_ends_with( $c['error'], '[redacted]' )
                    && ! str_contains( wp_json_encode( $c ), 'bob@example.com' )
            )
        );
        $before = $GLOBALS['wp_stubs_added_actions']['wp_mail_failed'] ?? array();
        $this->assertFalse( ( new Wp_Mailer( $logger ) )->send( 'Bob <bob@example.com>', 'Subject', 'Body' ) );
        $this->assertSame( $before, $GLOBALS['wp_stubs_added_actions']['wp_mail_failed'] ?? array() );
    }

    public function test_success_logs_nothing(): void {
        $logger = $this->createMock( Logger_Interface::class );
        $logger->expects( $this->never() )->method( 'error' );
        $this->assertTrue( ( new Wp_Mailer( $logger ) )->send( 'a@b.c', 'Subject', 'Body' ) );
    }

    public function test_empty_subject_is_logged_but_still_sent(): void {
        $logger = $this->createMock( Logger_Interface::class );
        $logger->expects( $this->once() )->method( 'error' )->with( 'Mail subject is empty' );
        $this->assertTrue( ( new Wp_Mailer( $logger ) )->send( 'a@b.c', '  ', 'Body' ) );
    }

    public function test_name_without_address_reports_no_address(): void {
        $logger = $this->createMock( Logger_Interface::class );
        $logger->expects( $this->once() )->method( 'error' )->with(
            'wp_mail returned false',
            $this->callback( static fn( array $c ): bool => false === $c['recipient_has_address'] )
        );
        $GLOBALS['wp_mail_return'] = false;
        ( new Wp_Mailer( $logger ) )->send( ' <> ', 'Subject', 'Body' );
    }
}
