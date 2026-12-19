<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Validator;

use Racketmanager\Application\Player\Validators\Player_Input_Validator;
use Racketmanager\Infrastructure\Wordpress\Messages\Player_Error_Message;
use Racketmanager\Infrastructure\Wordpress\Request\Request_Context;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use stdClass;

/**
 * Validator for player details and creation input.
 */
class Player_Details_Validator {
    private Player_Repository_Interface $player_repository;

    /**
     * @param Player_Repository_Interface $player_repository Player repository.
     */
    public function __construct( Player_Repository_Interface $player_repository ) {
        $this->player_repository = $player_repository;
    }

    /**
     * Validate player details and return the validated player object.
     *
     * @param array|null $request Request data.
     * @return stdClass
     * @throws Validation_Failed_Exception When validation fails; errors are keyed by field, the code is the HTTP status.
     */
    public function validate_player( ?array $request = null ): stdClass {
        [ $player, $validator ] = $this->build_player_and_validator( $request );

        if ( ! empty( $validator->error ) ) {
            throw $this->create_exception_from_validator( $validator ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages are validator text, not output.
        }

        return $player;
    }

    /**
     * Validate player details from request/input data and return a legacy tuple.
     *
     * @param array|null $input Optional input array; null defaults to $_POST.
     * @return array
     */
    public function validate_player_details( ?array $input = null ): array {
        [ $player, $validator ] = $this->build_player_and_validator( $input );

        // The legacy tuple contract always exposes contactno as a string.
        $player->contactno = $player->contactno ?? '';

        if ( empty( $validator->error ) ) {
            return [ true, $player ];
        }

        return [ false, $validator->err_flds, $this->localised_messages( $validator ), $player ];
    }

    /**
     * Build and validate the player object from input data.
     *
     * An absent or empty contact number is left as null.
     *
     * @param array|null $input Input data.
     * @return array{0: stdClass, 1: Player_Input_Validator}
     */
    public function build_player_and_validator( ?array $input = null ): array {
        $source        = $input ?? Request_Context::post();
        $player_id     = isset( $source['playerId'] ) ? intval( $source['playerId'] ) : null;
        $firstname     = isset( $source['firstname'] ) ? trim( sanitize_text_field( wp_unslash( $source['firstname'] ) ) ) : null;
        $surname       = isset( $source['surname'] ) ? trim( sanitize_text_field( wp_unslash( $source['surname'] ) ) ) : null;
        $gender        = isset( $source['gender'] ) ? sanitize_text_field( wp_unslash( $source['gender'] ) ) : null;
        $btm           = isset( $source['btm'] ) ? sanitize_text_field( wp_unslash( $source['btm'] ) ) : null;
        $contactno     = empty( $source['contactno'] ) ? null : sanitize_text_field( wp_unslash( $source['contactno'] ) );
        $email         = isset( $source['email'] ) ? sanitize_text_field( wp_unslash( $source['email'] ) ) : null;
        $locked        = isset( $source['locked'] );
        $year_of_birth = empty( $source['year_of_birth'] ) ? null : intval( $source['year_of_birth'] );

        $validator = new Player_Input_Validator( player_repository: $this->player_repository );
        $validator = $validator->first_name( $firstname );
        $validator = $validator->surname( $surname );
        $validator = $validator->gender( $gender );

        if ( empty( $validator->error ) && empty( $player_id ) ) {
            $name            = $firstname . ' ' . $surname;
            $existing_player = $this->player_repository->find( $name, 'name' );
            if ( $existing_player ) {
                $player_id = (int) $existing_player->get_id();
            }
        }

        $validator = $validator->btm( intval( $btm ), $player_id );
        $validator = $validator->email( $email, $player_id, false );
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $player                = new stdClass();
        $player->id            = $player_id;
        $player->firstname     = $firstname;
        $player->surname       = $surname;
        $player->fullname      = $firstname . ' ' . $surname;
        $player->user_login    = strtolower( (string) $firstname ) . '.' . strtolower( (string) $surname );
        $player->email         = $email;
        $player->btm           = $btm;
        $player->contactno     = $contactno;
        $player->gender        = $gender;
        $player->locked        = $locked;
        $player->year_of_birth = $year_of_birth;

        return [ $player, $validator ];
    }

    /**
     * Maps the validator's stored codes to localised text, leaving legacy prose unchanged.
     *
     * @param Player_Input_Validator $validator Validator.
     * @return array<int,string>
     */
    private function localised_messages( Player_Input_Validator $validator ): array {
        $messages = array();
        foreach ( $validator->err_msgs as $index => $message ) {
            $code               = $validator->err_codes[ $index ] ?? null;
            $messages[ $index ] = null === $code
                ? (string) $message
                : Player_Error_Message::message( (string) $code, $validator->err_context[ $index ] ?? array() );
        }

        return $messages;
    }

    /**
     * Build the validation exception from a failed validator.
     *
     * @param Player_Input_Validator $validator Failed validator.
     * @return Validation_Failed_Exception
     */
    private function create_exception_from_validator( Player_Input_Validator $validator ): Validation_Failed_Exception {
        $errors     = array();
        $messages   = $this->localised_messages( $validator );
        $statuses   = $validator->get_error_statuses();
        $status     = $validator->get_status();
        $first_seen = false;
        $all        = array();
        foreach ( $validator->get_error_fields() as $index => $field ) {
            $key   = (string) $field;
            $all[] = (string) ( $messages[ $index ] ?? '' );
            if ( ! isset( $errors[ $key ] ) ) {
                $errors[ $key ] = (string) ( $messages[ $index ] ?? '' );
            }
            if ( ! $first_seen ) {
                $status     = (int) ( $statuses[ $index ] ?? 400 );
                $first_seen = true;
            }
        }

        return new Validation_Failed_Exception( $errors, null, $status, $all );
    }
}
