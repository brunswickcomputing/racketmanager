<?php
declare( strict_types=1 );
/**
 * Upgrade Admin Controller
 *
 * Handles upgrade page display and execution.
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\View_Models\Upgrade_Page_View_Model;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Application\Admin\Exceptions\Database_Upgrade_Failed_Exception;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Admin\Ports\Database_Upgrade_Runner_Interface;

/**
 * Class Upgrade_Admin_Controller
 *
 * Coordinates database upgrade requests with security assertions and PRG flow.
 */
final readonly class Upgrade_Admin_Controller {

    /**
     * @param Option_Service                    $option_service Option service.
     * @param Action_Guard_Interface            $action_guard  Action guard service.
     * @param Database_Upgrade_Runner_Interface $upgrade_runner Upgrade runner.
     */
    public function __construct(
        private Option_Service $option_service,
        private Action_Guard_Interface $action_guard,
        private Database_Upgrade_Runner_Interface $upgrade_runner,
    ) {
    }

    /**
     * Handle display or execution of the database upgrade.
     *
     * @param array<string, mixed> $query Current query arguments.
     * @param array<string, mixed> $post  Current POST payload.
     *
     * @return array{view_model?: Upgrade_Page_View_Model, redirect?: string, message?: string, message_type?: bool|string}
     */
    public function upgrade_page( array $query, array $post ): array {
        if ( isset( $post['doUpgrade'] ) ) {
            try {
                $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_upgrade', 'manage_racketmanager' );
            } catch ( Invalid_Status_Exception $e ) {
                return array(
                    'redirect'     => Admin_Redirect_Url_Builder::upgrade_screen( $query ),
                    'message'      => $e->getMessage(),
                    'message_type' => true,
                );
            }

            return $this->run_upgrade( $query );
        }

        $this->action_guard->assert_capability( 'manage_racketmanager' );

        $options   = $this->option_service->get_options();
        $installed = $options['dbversion'] ?? null;

        return array(
            'view_model' => new Upgrade_Page_View_Model(
                installed: is_scalar( $installed ) ? strval( $installed ) : null,
                latest_version: defined( 'RACKETMANAGER_DBVERSION' ) ? RACKETMANAGER_DBVERSION : '',
            ),
        );
    }

    /**
     * Run the upgrade, keeping its progress output and reporting failures.
     *
     * @param array<string, mixed> $query Current query arguments.
     *
     * @return array{redirect: string, message: string, message_type: bool, flash_data: array<string, mixed>}
     */
    private function run_upgrade( array $query ): array {
        $failure = null;
        try {
            $result  = $this->upgrade_runner->run();
            $lines   = $result->log;
            $applied = $result->applied_versions;
        } catch ( Database_Upgrade_Failed_Exception $e ) {
            $lines   = $e->log();
            $applied = $e->applied_versions();
            $failure = sprintf(
                /* translators: 1: version, 2: error message */
                __( 'Version %1$s: %2$s', 'racketmanager' ),
                $e->failed_version(),
                $e->getMessage()
            );
        }

        $details = implode( '', array_map( static fn( string $line ): string => '<p>' . self::escape_shortcode_text( $line ) . '</p>', $lines ) );

        if ( null !== $failure ) {
            $message = '<p>' . esc_html__( 'Upgrade failed', 'racketmanager' ) . '</p>' . $details . '<p>' . self::escape_shortcode_text( $failure ) . '</p>';
        } else {
            $message = esc_html__( 'Upgrade successful', 'racketmanager' ) . $details;
        }

        return array(
            'redirect'     => Admin_Redirect_Url_Builder::upgrade_screen( $query ),
            'message'      => $message,
            'message_type' => null !== $failure,
            'flash_data'   => array(
                'upgrade_log'      => $lines,
                'applied_versions' => $applied,
            ),
        );
    }

    /**
     * Safely escape text for inclusion in a shortcode attribute without breaking shortcode parsing or HTML.
     *
     * @param string $text Plain or decoded text.
     *
     * @return string
     */
    private static function escape_shortcode_text( string $text ): string {
        return str_replace(
            array( '\\', '[', ']' ),
            array( '&#92;', '&#91;', '&#93;' ),
            esc_html( $text )
        );
    }
}
