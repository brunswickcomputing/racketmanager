<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Infrastructure\Wordpress\Response\Response;
use JetBrains\PhpStorm\NoReturn;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;

/**
 * Implement AJAX front end fixture responses.
 *
 * @author Paul Moffat
 */
readonly class Fixture_Ajax_Controller {
    /**
     * Create a fixture AJAX controller with the given adapter and HTTP request.
     *
     * @param Fixture_Ajax_Adapter   $adapter Handles fixture AJAX operations.
     * @param Http_Request_Interface $request Provides the current HTTP request data.
     *
     * @return void
     */
    public function __construct(
        private Fixture_Ajax_Adapter $adapter,
        private Http_Request_Interface $request
    ) {}

    /**
     * Retrieve the current request input.
     *
     * @return array<string, mixed> The current request input data.
     */
    public function get_request(): array {
        return $this->request->input();
    }

    /**
     * Build error response for logged-out users.
     */
    #[NoReturn]
    public function logged_out(): void {
        $response = $this->adapter->logged_out();
        Response::from_result( $response )->send();
        wp_die();
    }

    /**
     * Build error response for logged-out users (modal style).
     */
    #[NoReturn]
    public function logged_out_modal(): void {
        $response = $this->adapter->logged_out_modal();
        Response::from_result( $response )->send();
        wp_die();
    }

    /**
     * Build screen to allow printing of match cards
     */
    #[NoReturn]
    public function print_match_card(): void {
        $response = $this->adapter->print_match_card( $this->get_request() );
        Response::from_result( $response )->send();
        wp_die();
    }

    /**
     * Build screen to allow fixture status to be captured
     */
    #[NoReturn]
    public function fixture_status_options(): void {
        $response = $this->adapter->fixture_status_options( $this->get_request() );
        Response::from_result( $response )->send();
        wp_die();
    }

    /**
     * Set fixture status
     */
    #[NoReturn]
    public function set_fixture_status(): void {
        $response = $this->adapter->set_fixture_status( $this->get_request() );
        Response::from_result( $response )->send();
        wp_die();
    }

    /**
     * Build screen to show the selected fixture option
     */
    #[NoReturn]
    public function show_fixture_option(): void {
        $response = $this->adapter->show_fixture_option( $this->get_request() );
        Response::from_result( $response )->send();
        wp_die();
    }

    /**
     * Set the fixture date function
     *
     * @return void
     */
    #[NoReturn]
    public function set_fixture_date(): void {
        $response = $this->adapter->set_fixture_date( $this->get_request() );
        Response::from_result( $response )->send();
        wp_die();
    }

    /**
     * Switch home and away teams function
     *
     * @return void
     */
    #[NoReturn]
    public function switch_home_away(): void {
        $response = $this->adapter->switch_home_away( $this->get_request() );
        Response::from_result( $response )->send();
        wp_die();
    }

    /**
     * Reset result and draw for fixture
     */
    #[NoReturn]
    public function reset_fixture_result(): void {
        $response = $this->adapter->reset_fixture_result( $this->get_request() );
        Response::from_result( $response )->send();
        wp_die();
    }

    /**
     * Show rubber status options
     */
    #[NoReturn]
    public function rubber_status_options(): void {
        $response = $this->adapter->match_rubber_status_options( $this->get_request() );
        Response::from_result( $response )->send();
        wp_die();
    }

    /**
     * Set rubber status
     */
    #[NoReturn]
    public function set_rubber_status(): void {
        $response = $this->adapter->set_rubber_status( $this->get_request() );
        Response::from_result( $response )->send();
        wp_die();
    }

    /**
     * Update fixture header
     */
    #[NoReturn]
    public function update_fixture_header(): void {
        $response = $this->adapter->update_fixture_header( $this->get_request() );
        Response::from_result( $response )->send();
        wp_die();
    }

    /**
     * Update match details
     */
    #[NoReturn]
    public function update_fixture_result(): void {
        $response = $this->adapter->update_fixture_result( $this->get_request() );
        Response::from_result( $response )->send();
        wp_die();
    }

    /**
     * Update match details for team matches only
     */
    #[NoReturn]
    public function update_team_match(): void {
        $response = $this->adapter->update_team_match( $this->get_request() );
        Response::from_result( $response )->send();
        wp_die();
    }
}
