<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Shared;

use BackedEnum;
use InvalidArgumentException;

/**
 * Thrown when input fails validation. Carries field-keyed messages (replaces a multi-code WP_Error).
 *
 * The HTTP status (exception code, default 400) preserves the `array( 'status' => n )` error data that
 * Competition_Entry_Service and Player_Details_Validator attach and that Tournament_Ajax_Adapter returns to the client.
 * Existing *_Validation_Exception classes are single-purpose (fixture/schedule) and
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
     * Error code per field when raised from an enum (empty for legacy text errors).
     *
     * @var array<string,string>
     */
    public readonly array $codes;

    /**
     * Scalar context (for example counts or ids) the presenter needs to build the message.
     *
     * @var array<string,scalar|null>
     */
    public readonly array $context;

    /**
     * Scalar context per field for multi-field coded validation errors.
     *
     * @var array<string, array<string, scalar|null>>
     */
    public readonly array $contexts;

    /**
     * Builds an exception carrying a message-free enum code and scalar context; the outer layer maps the code to text.
     *
     * @param string                    $field   Field the error belongs to.
     * @param BackedEnum                $code    String-backed error code.
     * @param array<string,scalar|null> $context Scalar context for the presenter.
     * @param int                       $status  HTTP status for adapters.
     *
     * @return self
     */
    public static function coded( string $field, BackedEnum $code, array $context = array(), int $status = 400 ): self {
        $value = (string) $code->value;
        return new self( array( $field => $value ), $value, $status, null, array( $field => $value ), $context );
    }

    /**
     * Constructor.
     *
     * @param array<string,string>                    $errors   Messages keyed by field name.
     * @param string|null                             $message  Summary message; defaults to the first error message.
     * @param int                                     $status   HTTP status for adapters (stored as exception code).
     * @param list<string>|null                       $messages Every message in order, when a field has more than one.
     * @param array<string,string>                    $codes    Enum code values keyed by field.
     * @param array<string,scalar|null>               $context  Scalar context for the presenter.
     * @param array<string,array<string,scalar|null>> $contexts Scalar context keyed by field.
     */
    public function __construct( array $errors, ?string $message = null, int $status = 400, ?array $messages = null, array $codes = array(), array $context = array(), array $contexts = array() ) {
        $this->errors   = $errors;
        $this->messages = $messages ?? array_values( $errors );
        $this->codes    = $codes;
        $this->context  = $context;
        $this->contexts = $contexts;
        parent::__construct( $message ?? (string) ( reset( $errors ) ?: 'Validation failed' ), $status );
    }
}
