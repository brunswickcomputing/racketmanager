<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use InvalidArgumentException;

use function in_array;
use function is_string;
use function trim;

/**
 * Declares the security policy required to invoke an AJAX action.
 */
final readonly class Ajax_Action_Policy {

    /**
     * @param non-empty-string       $nonce_action Expected WordPress nonce action.
     * @param non-empty-list<string> $capabilities Allowed capabilities (or Ajax_Capability::PUBLIC); manage_racketmanager always passes.
     * @param non-empty-string       $nonce_field  Request field containing the nonce value.
     * @param Ajax_Failure_Format    $failure      Format of error response on failure.
     *
     * @throws InvalidArgumentException When action, capabilities, or nonce field are invalid.
     */
    public function __construct(
        public string $nonce_action,
        public array $capabilities,
        public string $nonce_field = 'security',
        public Ajax_Failure_Format $failure = Ajax_Failure_Format::JSON,
    ) {
        if ( '' === trim( $this->nonce_action ) ) {
            throw new InvalidArgumentException( 'Nonce action must not be empty.' );
        }

        if ( [] === $this->capabilities ) {
            throw new InvalidArgumentException( 'Capabilities list must not be empty.' );
        }

        foreach ( $this->capabilities as $capability ) {
            if ( ! is_string( $capability ) || '' === trim( $capability ) ) {
                throw new InvalidArgumentException( 'Each capability must be a non-empty string.' );
            }
        }

        if ( in_array( Ajax_Capability::PUBLIC, $this->capabilities, true ) && count( array_diff( $this->capabilities, [ Ajax_Capability::PUBLIC ] ) ) > 0 ) {
            throw new InvalidArgumentException( 'Public capability must not be combined with other capabilities.' );
        }

        if ( '' === trim( $this->nonce_field ) ) {
            throw new InvalidArgumentException( 'Nonce field must not be empty.' );
        }
    }

    /**
     * Whether this policy grants public unauthenticated access.
     */
    public function is_public(): bool {
        return in_array( Ajax_Capability::PUBLIC, $this->capabilities, true );
    }
}
