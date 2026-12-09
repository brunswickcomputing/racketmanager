<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use InvalidArgumentException;

use function add_action;
use function sprintf;
use function trim;

/**
 * Central registry for WordPress AJAX actions enforcing security policies.
 */
final class Ajax_Registry {

    /**
     * @var array<string, Ajax_Action_Policy>
     */
    private array $policies = [];

    /**
     * @var array<string, Ajax_Action_Policy>
     */
    private array $nopriv_policies = [];

    public function __construct(
        private readonly Ajax_Request_Guard $guard
    ) {}

    /**
     * Register a standard AJAX action with a mandatory security policy.
     *
     * @param string             $action   The action name (without racketmanager_ prefix).
     * @param callable           $callback The controller callback.
     * @param Ajax_Action_Policy $policy   The security policy for this action.
     * @param bool               $public   Whether to also register for non-authenticated users.
     *
     * @throws InvalidArgumentException When action name is empty or public capability is used on authenticated registration.
     */
    public function register(
        string $action,
        callable $callback,
        Ajax_Action_Policy $policy,
        bool $public = false
    ): void {
        if ( '' === trim( $action ) ) {
            throw new InvalidArgumentException( 'Action name must not be empty.' );
        }

        if ( ! $public && $policy->is_public() ) {
            throw new InvalidArgumentException(
                sprintf( "Public capability is not allowed on authenticated-only registration for action '%s'.", $action )
            );
        }

        $wrapped = function ( ...$args ) use ( $callback, $policy ) {
            if ( ! $this->guard->allow( $policy ) ) {
                return null;
            }

            return $callback( ...$args );
        };

        add_action( "wp_ajax_racketmanager_{$action}", $wrapped );
        if ( $public ) {
            add_action( "wp_ajax_nopriv_racketmanager_{$action}", $wrapped );
            $this->nopriv_policies[ $action ] = $policy;
        }

        $this->policies[ $action ] = $policy;
    }

    /**
     * Register an AJAX action with a separate callback for unauthenticated users.
     *
     * @param string                  $action                   The action name.
     * @param callable                $callback                 The callback for authenticated users.
     * @param callable                $unauthenticated_callback The callback for unauthenticated users.
     * @param Ajax_Action_Policy      $policy                   The security policy for authenticated users.
     * @param Ajax_Action_Policy|null $unauth_policy            Optional policy for real unauthenticated handlers (e.g. login).
     *
     * @throws InvalidArgumentException When action name is empty or authenticated policy declares public capability.
     */
    public function register_with_unauthenticated(
        string $action,
        callable $callback,
        callable $unauthenticated_callback,
        Ajax_Action_Policy $policy,
        ?Ajax_Action_Policy $unauth_policy = null
    ): void {
        if ( '' === trim( $action ) ) {
            throw new InvalidArgumentException( 'Action name must not be empty.' );
        }

        if ( $policy->is_public() ) {
            throw new InvalidArgumentException(
                sprintf( "Public capability is not allowed on authenticated registration for action '%s'.", $action )
            );
        }

        $wrapped = function ( ...$args ) use ( $callback, $policy ) {
            if ( ! $this->guard->allow( $policy ) ) {
                return null;
            }

            return $callback( ...$args );
        };

        add_action( "wp_ajax_racketmanager_{$action}", $wrapped );

        if ( null !== $unauth_policy ) {
            $wrapped_unauth = function ( ...$args ) use ( $unauthenticated_callback, $unauth_policy ) {
                if ( ! $this->guard->allow( $unauth_policy ) ) {
                    return null;
                }

                return $unauthenticated_callback( ...$args );
            };
            add_action( "wp_ajax_nopriv_racketmanager_{$action}", $wrapped_unauth );
            $this->nopriv_policies[ $action ] = $unauth_policy;
        } else {
            add_action( "wp_ajax_nopriv_racketmanager_{$action}", $unauthenticated_callback );
        }

        $this->policies[ $action ] = $policy;
    }

    /**
     * Register an AJAX action for non-authenticated users only with a mandatory security policy.
     *
     * @param string             $action   The action name (without racketmanager_ prefix).
     * @param callable           $callback The callback for non-authenticated users.
     * @param Ajax_Action_Policy $policy   The security policy for this action.
     *
     * @throws InvalidArgumentException When action name is empty.
     */
    public function register_unauthenticated(
        string $action,
        callable $callback,
        Ajax_Action_Policy $policy
    ): void {
        if ( '' === trim( $action ) ) {
            throw new InvalidArgumentException( 'Action name must not be empty.' );
        }

        $wrapped = function ( ...$args ) use ( $callback, $policy ) {
            if ( ! $this->guard->allow( $policy ) ) {
                return null;
            }

            return $callback( ...$args );
        };

        add_action( "wp_ajax_nopriv_racketmanager_{$action}", $wrapped );
        $this->policies[ $action ]        = $policy;
        $this->nopriv_policies[ $action ] = $policy;
    }

    /**
     * Return all registered policies keyed by action name.
     *
     * @return array<string, Ajax_Action_Policy>
     */
    public function policies(): array {
        return $this->policies;
    }

    /**
     * Return all registered unauthenticated/nopriv policies keyed by action name.
     *
     * @return array<string, Ajax_Action_Policy>
     */
    public function nopriv_policies(): array {
        return $this->nopriv_policies;
    }
}
