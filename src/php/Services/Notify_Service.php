<?php
declare( strict_types=1 );
/**
 * Notify_Service class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Services
 */

namespace Racketmanager\Services;

use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;

/**
 * Sends rendered entry emails.
 */
class Notify_Service {

    private View_Renderer_Interface $view_renderer;
    private Mailer_Interface $mailer;

    /**
     * Constructor.
     *
     * @param View_Renderer_Interface $view_renderer View renderer.
     * @param Mailer_Interface        $mailer Mailer.
     */
    public function __construct( View_Renderer_Interface $view_renderer, Mailer_Interface $mailer ) {
        $this->view_renderer = $view_renderer;
        $this->mailer        = $mailer;
    }

    /**
     * Email entry form
     *
     * @param string $template email template to use.
     * @param array  $template_args template arguments.
     * @param string $email_to email address to send.
     * @param string $email_subject email subject.
     * @param array  $headers email headers.
     */
    public function email_entry_form( string $template, array $template_args, string $email_to, string $email_subject, array $headers ): void {
        $email_message = $this->view_renderer->render_to_string( 'email/' . $template, $template_args );
        $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
    }
}
