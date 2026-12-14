<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Shared;

use InvalidArgumentException;

/**
 * Thrown when input fails validation. Carries field-keyed messages (replaces a multi-code WP_Error).
 *
 * The HTTP status (exception code, default 400) preserves the `array( 'status' => n )` error data that
 * Competition_Entry_Service and Player_Details_Validator attach and that Tournament_Ajax_Adapter returns to the client.
 * Existing Racketmanager\Exceptions\*_Validation_Exception classes are single-purpose (fixture/schedule) and
 * carry one field plus domain-specific data, so they cannot hold a multi-field map and are not reused.
 */
class Validation_Failed_Exception extends InvalidArgumentException {

    /**
     * Field-keyed error messages.
     *
     * @var array<string,string>
     */
    public readonly array $errors;

    /**
     * Every message in the order raised (a field may have several); defaults to the field map values.
     *
     * @var list<string>
     */
    public readonly array $messages;

    /**
     * Constructor.
     *
     * @param array<string,string> $errors  Messages keyed by field name.
     * @param string|null          $message Summary message; defaults to the first error message.
     * @param int                  $status  HTTP status for adapters (stored as exception code).
     * @param list<string>|null    $messages Every message in order, when a field has more than one.
     */
    public function __construct( array $errors, ?string $message = null, int $status = 400, ?array $messages = null ) {
        $this->errors   = $errors;
        $this->messages = $messages ?? array_values( $errors );
        parent::__construct( $message ?? (string) ( reset( $errors ) ?: 'Validation failed' ), $status );
    }
}
