<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Validators;

use LogicException;
use Racketmanager\Application\Player\Player_Error;
use Racketmanager\Application\Player\Ports\Player_Roster_Policy_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use stdClass;

/**
 * Validates player input and collects validation errors for later inspection.
 *
 * Provides chainable validation methods for player identity and contact fields,
 * including first name, surname, gender, telephone number, email address, LTA
 * Tennis Number, and player existence. Validation failures are stored as field
 * names, messages, and optional status codes.
 *
 * Repository-backed validations require a player repository to be provided at
 * construction time. These validations may throw when the repository is absent.
 */
final class Player_Input_Validator {

    public private(set) bool $error         = false;
    public private(set) array $err_flds     = [];
    public private(set) array $err_msgs     = [];
    public private(set) array $err_codes    = [];
    public private(set) array $err_context  = [];
    public private(set) array $err_statuses = [];
    public private(set) ?int $status        = null;
    public private(set) ?string $msg        = null;

    /**
     * Initialises the instance with an optional player repository.
     *
     * @param Player_Repository_Interface|null    $player_repository Player repository dependency, or null if not provided.
     * @param Player_Roster_Policy_Interface|null $roster_policy     Player roster policy dependency, or null if not provided.
     */
    public function __construct(
        private readonly ?Player_Repository_Interface $player_repository = null,
        private readonly ?Player_Roster_Policy_Interface $roster_policy = null,
    ) {
    }

    /**
     * Validates the provided first name and records an error when it is empty.
     *
     * @param string|null $first_name First name value to validate.
     *
     * @return self Current instance for method chaining.
     */
    public function first_name( ?string $first_name ): self {
        if ( empty( $first_name ) ) {
            $this->add_error( 'firstname', Player_Error::FIRST_NAME_REQUIRED );
        }
        return $this;
    }

    /**
     * Validates that a surname value has been provided.
     *
     * @param string|null $surname Surname value to validate, or null if not provided.
     *
     * @return self Current instance for method chaining.
     */
    public function surname( ?string $surname ): self {
        if ( empty( $surname ) ) {
            $this->add_error( 'surname', Player_Error::SURNAME_REQUIRED );
        }
        return $this;
    }

    /**
     * Validates the provided gender value and records an error when it is missing.
     *
     * @param string|null $gender Gender value to validate, or null if not provided.
     *
     * @return self Current instance for method chaining.
     */
    public function gender( ?string $gender ): self {
        if ( empty( $gender ) ) {
            $this->add_error( 'gender', Player_Error::GENDER_REQUIRED );
        }
        return $this;
    }

    /**
     * Validates that a telephone number has been provided and records an error when missing.
     *
     * @param string|null $telephone Telephone number to validate, or null if not provided.
     * @param string|null $field_ref Optional field reference used to build or replace the error field key.
     * @param bool        $field_ref_override Whether to replace the default error field key with the field reference.
     *
     * @return self Current instance for method chaining.
     */
    public function telephone( ?string $telephone, ?string $field_ref = null, bool $field_ref_override = false ): self {
        $err_field = 'contactno';
        if ( $field_ref_override ) {
            $err_field = (string) $field_ref;
        } elseif ( $field_ref ) {
            $err_field .= '-' . $field_ref;
        }
        if ( empty( $telephone ) ) {
            $this->add_error( $err_field, Player_Error::TELEPHONE_REQUIRED );
        }
        return $this;
    }

    /**
     * Validates an email address and records an error when it is missing, invalid for the current player, or already assigned to another player.
     *
     * @param string|null $email Email address to validate.
     * @param int|null    $player_id Current player ID to exclude from duplicate email validation, or null if no player should be excluded.
     * @param bool        $email_required Whether the email address is required.
     * @param string|null $field_ref Optional field reference used to build the error field key.
     * @param bool        $field_ref_override Whether the field reference should replace the default error field key.
     *
     * @return self Current instance for method chaining.
     * @throws LogicException If the email address is invalid.
     */
    public function email( ?string $email, ?int $player_id = null, bool $email_required = true, ?string $field_ref = null, bool $field_ref_override = false ): self {
        $err_field = 'contactemail';
        if ( $field_ref_override ) {
            $err_field = (string) $field_ref;
        } elseif ( $field_ref ) {
            $err_field .= '-' . $field_ref;
        }

        if ( empty( $email ) ) {
            if ( $email_required ) {
                $this->add_error( $err_field, Player_Error::EMAIL_REQUIRED );
            }
            return $this;
        }
        if ( null === $this->player_repository ) {
            throw new LogicException( 'Player repository is required to validate email.' );
        }
        $player = $this->player_repository->find( $email, 'email' );
        if ( $player ) {
            $id = (int) ( $player->ID ?? $player->id ?? ( method_exists( $player, 'get_id' ) ? $player->get_id() : 0 ) );
            if ( $player_id !== $id ) {
                $name = $player->display_name ?? ( method_exists( $player, 'get_fullname' ) ? $player->get_fullname() : '' );
                $this->add_error( $err_field, Player_Error::EMAIL_ALREADY_USED, null, [ 'name' => (string) $name ] );
            }
        }

        return $this;
    }

    /**
     * Validates the supplied LTA Tennis Number, ensuring it is present when required
     * and is not already assigned to another player.
     *
     * @param int|null $btm LTA Tennis Number to validate.
     * @param int|null $player_id Current player ID to exclude from duplicate checks.
     *
     * @return self Validator instance for method chaining.
     * @throws LogicException If a player repository is required but has not been set.
     */
    public function btm( ?int $btm, ?int $player_id = null ): self {
        $btm_required = $this->roster_policy?->is_lta_number_required() ?? false;

        if ( empty( $btm ) ) {
            if ( $btm_required ) {
                $this->add_error( 'btm', Player_Error::LTA_NUMBER_REQUIRED, 404 );
            }

            return $this;
        }

        if ( null === $this->player_repository ) {
            throw new LogicException( 'Player repository is required to validate btm.' );
        }

        $existing_player = $this->player_repository->find( $btm, 'btm' );
        if ( ! $existing_player ) {
            return $this;
        }

        $existing_player_id = (int) ( $existing_player->ID ?? $existing_player->id ?? ( method_exists( $existing_player, 'get_id' ) ? $existing_player->get_id() : 0 ) );
        if ( $player_id !== $existing_player_id ) {
            $existing_player_name = $existing_player->display_name ?? ( method_exists( $existing_player, 'get_fullname' ) ? $existing_player->get_fullname() : '' );

            $this->add_error( 'btm', Player_Error::LTA_NUMBER_ALREADY_USED, 404, [ 'name' => (string) $existing_player_name ] );
        }

        return $this;
    }

    /**
     * Validates that a player ID is provided and corresponds to an existing player.
     *
     * @param int|null $player_id Player ID to validate.
     *
     * @return self Validator instance.
     * @throws LogicException If the player repository is not provided.
     */
    public function player( ?int $player_id ): self {
        if ( empty( $player_id ) ) {
            $this->add_error( 'contactno', Player_Error::PLAYER_ID_REQUIRED, 404 );
            return $this;
        }
        if ( null === $this->player_repository ) {
            throw new LogicException( 'Player repository is required to validate player.' );
        }
        $player = $this->player_repository->find( $player_id );
        if ( ! $player ) {
            $this->add_error( 'contactno', Player_Error::PLAYER_NOT_FOUND, 404 );
        }

        return $this;
    }

    /**
     * Sets the message value.
     *
     * @param string|null $msg Message to store, or null to clear it.
     *
     * @return self Current instance for method chaining.
     */
    public function set_message( ?string $msg ): self {
        $this->msg = $msg;
        return $this;
    }

    /**
     * Adds a validation error for the specified field and optionally records an associated status code.
     *
     * @param string              $field Field name associated with the error.
     * @param Player_Error|string $message Error code, or legacy prose from an imported exception.
     * @param int|null            $status Optional status code for the error.
     * @param array               $context Scalar context for the code.
     *
     * @return self Validator instance for method chaining.
     */
    public function add_error( string $field, Player_Error|string $message, ?int $status = null, array $context = [] ): self {
        $this->error      = true;
        $this->err_flds[] = $field;
        $this->err_msgs[] = $message instanceof Player_Error ? $message->value : $message;
        $this->err_codes[ array_key_last( $this->err_flds ) ]   = $message instanceof Player_Error ? $message->value : null;
        $this->err_context[ array_key_last( $this->err_flds ) ] = $context;
        if ( null !== $status ) {
            $index                        = array_key_last( $this->err_flds );
            $this->err_statuses[ $index ] = $status;
            $this->status                 = $status;
        }

        return $this;
    }

    /**
     * Marks the response as an error and sets the error status and optional message.
     *
     * @param string|null $message Optional error message to set.
     * @param int         $status Error status code.
     *
     * @return self Current instance.
     */
    public function mark_error( ?string $message = null, int $status = 400 ): self {
        $this->error  = true;
        $this->status = $status;
        if ( null !== $message ) {
            $this->msg = $message;
        }
        return $this;
    }

    /**
     * Imports validation errors for the supplied fields with matching messages and status code.
     *
     * @param array $fields Field names or identifiers to register errors against.
     * @param array $messages Error messages indexed to correspond with the supplied fields.
     * @param int   $status HTTP-style status code to associate with the imported errors.
     *
     * @return self Validator instance for method chaining.
     */
    public function import_errors( array $fields, array $messages, int $status = 400 ): self {
        foreach ( $fields as $index => $field ) {
            $this->add_error( (string) $field, (string) ( $messages[ $index ] ?? '' ), $status );
        }
        if ( empty( $fields ) ) {
            $this->mark_error( null, $status );
        }
        return $this;
    }

    /**
     * Records an error for the specified field and updates the response status.
     *
     * @param string $field Field associated with the error.
     * @param string $message Error message for the field.
     * @param int    $status HTTP status code to assign to the error.
     *
     * @return void
     */
    public function set_errors( string $field, string $message, int $status = 400 ): void {
        $this->error      = true;
        $this->err_flds[] = $field;
        $this->err_msgs[] = $message;
        $this->err_codes[ array_key_last( $this->err_flds ) ]    = null;
        $this->err_context[ array_key_last( $this->err_flds ) ]  = [];
        $this->err_statuses[ array_key_last( $this->err_flds ) ] = $status;
        $this->status = $status;
    }

    /**
     * Determines whether any errors have been recorded.
     *
     * @return bool True if errors are present, false otherwise.
     */
    public function has_errors(): bool {
        return $this->error;
    }

    /**
     * Retrieves the fields associated with validation or processing errors.
     *
     * @return array Error field identifiers or details.
     */
    public function get_error_fields(): array {
        return $this->err_flds;
    }

    /**
     * Retrieves the collected error messages.
     *
     * @return array Error messages stored for the current instance.
     */
    public function get_error_messages(): array {
        return $this->err_msgs;
    }

    /**
     * Retrieves the configured error statuses.
     *
     * @return array Error statuses.
     */
    public function get_error_statuses(): array {
        return $this->err_statuses;
    }

    /**
     * Retrieves the current status code.
     *
     * @return int Status code, or 400 when no status is set.
     */
    public function get_status(): int {
        return $this->status ?? 400;
    }

    /**
     * Retrieves the first error message, if available.
     *
     * @return string|null First error message, or null if no error message exists.
     */
    public function get_first_error_message(): ?string {
        return $this->err_msgs[0] ?? null;
    }

    /**
     * Retrieves the message.
     *
     * @return string|null Message, or null if no message is set.
     */
    public function get_message(): ?string {
        return $this->msg;
    }

    /**
     * Retrieves the current details for the operation result.
     *
     * @return stdClass Operation details.
     */
    public function get_details(): stdClass {
        $details              = new stdClass();
        $details->error       = $this->error;
        $details->err_flds    = $this->err_flds;
        $details->err_msgs    = $this->err_msgs;
        $details->err_codes   = $this->err_codes;
        $details->err_context = $this->err_context;
        $details->msg         = $this->msg;
        if ( $this->error && empty( $this->status ) ) {
            $this->status = 400;
        }
        $details->status = $this->status;

        return $details;
    }
}
