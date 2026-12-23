<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Options;

use Racketmanager\Application\Ports\Option_Gateway_Interface;

/**
 * Reads typed sections of the racketmanager option.
 */
final readonly class Racketmanager_Option_Reader {
    /**
     * Constructor.
     *
     * @param Option_Gateway_Interface $gateway Value.
     */
    public function __construct( private Option_Gateway_Interface $gateway ) {
    }

    /**
     * Read a section.
     *
     * @param string $name Section name.
     * @return array<string,mixed>
     */
    public function section( string $name ): array {
        $raw = $this->gateway->get_option( 'racketmanager', array() );
        if ( ! is_array( $raw ) ) {
            return array();
        }
        $section = $raw[ $name ] ?? array();
        return is_array( $section ) ? $section : array();
    }

    /**
     * Root string.
     *
     * @param string $name Value.
     * @return string
     */
    public function root_string( string $name ): string {
        $raw   = $this->gateway->get_option( 'racketmanager', array() );
        $value = is_array( $raw ) ? ( $raw[ $name ] ?? '' ) : '';
        return is_scalar( $value ) ? (string) $value : '';
    }

    /**
     * Read a typed value.
     *
     * @param array<string,mixed> $data Section data.
     * @param string              $key  Key.
     * @return string
     */
    public static function str( array $data, string $key ): string {
        $value = $data[ $key ] ?? '';
        return is_scalar( $value ) ? (string) $value : '';
    }

    /**
     * Read a typed value.
     *
     * @param array<string,mixed> $data Section data.
     * @param string              $key  Key.
     * @return bool
     */
    public static function flag( array $data, string $key ): bool {
        return ! empty( $data[ $key ] );
    }
}
