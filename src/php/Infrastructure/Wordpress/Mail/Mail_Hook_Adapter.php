<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Mail;

use Racketmanager\Application\Mail\Ports\Mail_Filter_Service_Interface;
use Racketmanager\Application\Ports\Page_Title_Service_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;

/**
 * Mail, email-change and document-title filters.
 */
final readonly class Mail_Hook_Adapter {
    /**
     * Constructor.
     *
     * @param Mail_Filter_Service_Interface $mail_filter_service Mail filter service.
     * @param Page_Title_Service_Interface  $page_title_service Page title service.
     * @param Option_Service                $option_service Option service.
     * @param View_Renderer_Interface       $view_renderer View renderer.
     */
    public function __construct(
        private Mail_Filter_Service_Interface $mail_filter_service,
        private Page_Title_Service_Interface $page_title_service,
        private Option_Service $option_service,
        private View_Renderer_Interface $view_renderer
    ) {}

    /**
     * Add HTML content type to the mail header.
     *
     * @param array $args mail arguments.
     */
    public function racketmanager_mail( array $args ): array {
        return $this->mail_filter_service->filter_mail( $args );
    }

    /**
     * Change email address message.
     *
     * @param array $email_change email change message.
     * @param array $user original user details.
     * @param array $user_data new user details.
     */
    public function racketmanager_change_email_address( array $email_change, array $user, array $user_data ): array {
        $vars                    = [];
        $vars['site_name']       = $this->option_service->get_site_name();
        $vars['site_url']        = $this->option_service->get_site_url();
        $vars['user_login']      = $user_data['user_login'];
        $vars['display_name']    = $user['display_name'];
        $vars['email_link']      = $this->option_service->get_admin_email();
        $email_change['message'] = $this->view_renderer->render_to_string( 'email/email-email-change', $vars );
        return $email_change;
    }

    /**
     * Set the page title.
     *
     * @param string $title title.
     */
    public function set_page_title( string $title ): string {
        return $this->page_title_service->build_title( $title, $this->option_service->get_site_name() );
    }
}
