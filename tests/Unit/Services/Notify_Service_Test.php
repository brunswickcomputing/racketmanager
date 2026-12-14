<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Services\Notify_Service;

final class Notify_Service_Test extends TestCase {
    public function test_email_entry_form_renders_email_template_and_sends_rendered_body(): void {
        $args    = [ 'league' => 'Spring League' ];
        $headers = [ 'From: league@example.com' ];

        $renderer = $this->createMock( View_Renderer_Interface::class );
        $renderer->expects( self::once() )
            ->method( 'render_to_string' )
            ->with( 'email/league-entry', $args )
            ->willReturn( '<p>Entry body</p>' );

        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( self::once() )
            ->method( 'send' )
            ->with( 'captain@example.com', 'League entry', '<p>Entry body</p>', $headers );

        ( new Notify_Service( $renderer, $mailer ) )->email_entry_form( 'league-entry', $args, 'captain@example.com', 'League entry', $headers );
    }
}
