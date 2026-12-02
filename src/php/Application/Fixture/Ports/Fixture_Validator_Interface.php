<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Ports;

/**
 * Port interface for fixture input validation.
 */
interface Fixture_Validator_Interface {

    /**
     * Match an existing match by ID.
     *
     * @param int|null $match_id Match ID.
     * @param string   $error_field Error field.
     *
     * @return self
     */
    public function match( ?int $match_id, string $error_field = 'match' ): self;

    /**
     * Set the result confirmation and related comments.
     *
     * @param string|null $result_confirm Result confirmation.
     * @param string|null $comments Comments.
     *
     * @return self
     */
    public function result_confirm(
        ?string $result_confirm,
        ?string $comments
    ): self;

    /**
     * Check security token / nonce.
     *
     * @param string $field Field.
     * @param string $action Action.
     * @param array  $request Request.
     *
     * @return self
     */
    public function check_security_token(
        string $field,
        string $action,
        array $request = []
    ): self;

    /**
     * Check whether validation has errors.
     *
     * @return bool
     */
    public function has_errors(): bool;

    /**
     * Get error details object.
     *
     * @return object
     */
    public function get_details(): object;
}
