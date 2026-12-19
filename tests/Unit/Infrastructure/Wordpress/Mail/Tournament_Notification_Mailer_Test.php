<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Mail;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Application\Tournament\Notifications\Tournament_Mail_Request;
use Racketmanager\Application\Tournament\Notifications\Tournament_Mail_Subject;
use Racketmanager\Infrastructure\Wordpress\Mail\Tournament_Notification_Mailer;

/**
 * Tests tournament notification mail mapping at the adapter.
 */
final class Tournament_Notification_Mailer_Test extends TestCase {
    public function test_every_subject_case_maps_to_text(): void {
        foreach ( Tournament_Mail_Subject::cases() as $case ) {
            $captured = $this->send_request(
                new Tournament_Mail_Request(
                    subject: $case,
                    recipient: 'player@example.com',
                    template: 'tpl',
                    site_name: 'Site',
                    tournament_name: 'open',
                    from_email: 'sec@example.com',
                )
            );
            $this->assertNotSame( '', $captured['subject'] );
        }
    }

    public function test_subjects_keep_exact_format(): void {
        $this->assertSame(
            'Site - Tournament Partner Update - Open',
            $this->subject_for( Tournament_Mail_Subject::PARTNER_REMOVED )
        );
        $this->assertSame(
            'Site - Open Partner Entry Confirmation',
            $this->subject_for( Tournament_Mail_Subject::PARTNER_ENTRY )
        );
        $this->assertSame(
            'Site - Open Entry Confirmation Pending',
            $this->subject_for( Tournament_Mail_Subject::ENTRY_PENDING )
        );
        $this->assertSame(
            'Site - Open Payment Reminder',
            $this->subject_for( Tournament_Mail_Subject::PAYMENT_REMINDER )
        );
        $this->assertSame(
            'Site - Payment Receipt - Open',
            $this->subject_for( Tournament_Mail_Subject::PAYMENT_RECEIPT )
        );
    }

    public function test_fallbacks_and_secretary_headers(): void {
        $captured = $this->send_request(
            new Tournament_Mail_Request(
                subject: Tournament_Mail_Subject::PARTNER_REMOVED,
                recipient: 'partner@example.com',
                template: 'tournament-partner-removed',
                site_name: 'Site',
                tournament_name: null,
                from_email: 'sec@example.com',
                template_args: array(
                    'player_name' => null,
                ),
            )
        );

        $this->assertSame( 'Site - Tournament Partner Update - Tournament', $captured['subject'] );
        $this->assertSame( 'Tournament', $captured['template_args']['tournament_name'] );
        $this->assertSame( 'A partner', $captured['template_args']['player_name'] );
        $this->assertSame(
            array(
                'From: Tournament Secretary <sec@example.com>',
                'Cc: Tournament Secretary <sec@example.com>',
            ),
            $captured['headers']
        );
    }

    /**
     * @return string
     */
    private function subject_for( Tournament_Mail_Subject $subject ): string {
        return $this->send_request(
            new Tournament_Mail_Request(
                subject: $subject,
                recipient: 'player@example.com',
                template: 'tpl',
                site_name: 'Site',
                tournament_name: 'open',
                from_email: 'sec@example.com',
            )
        )['subject'];
    }

    /**
     * @return array{subject: string, headers: array<int, string>, template_args: array<string, mixed>}
     */
    private function send_request( Tournament_Mail_Request $request ): array {
        $captured = array();
        $mailer   = $this->createMock( Mailer_Interface::class );
        $mailer->expects( $this->once() )
            ->method( 'send' )
            ->willReturnCallback(
                static function ( $to, $subject, $body, array $headers ) use ( &$captured ): bool {
                    $captured['subject'] = $subject;
                    $captured['headers'] = $headers;
                    return true;
                }
            );

        $renderer = $this->createMock( Template_Renderer_Interface::class );
        $renderer->expects( $this->once() )
            ->method( 'render' )
            ->willReturnCallback(
                static function ( string $template, array $args ) use ( &$captured ): string {
                    $captured['template_args'] = $args;
                    return 'body';
                }
            );

        $adapter = new Tournament_Notification_Mailer( $mailer, $renderer );
        $this->assertTrue( $adapter->send( $request ) );

        return $captured;
    }
}
