<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Club\Validators;

use LogicException;
use Racketmanager\Application\Club\Club_Error;
use Racketmanager\Application\Club\Ports\Club_Validator_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;
use stdClass;

/**
 * Typed application input validator for club management operations.
 *
 * Implements input validation at the application boundary without extending
 * the monolithic Validator god class or coupling to WP_Error.
 */
final class Club_Input_Validator implements Club_Validator_Interface {

    /**
     * Whether validation failed.
     *
     * @var bool
     */
    private bool $error = false;

    /**
     * List of invalid field names.
     *
     * @var array<int, string>
     */
    private array $err_flds = [];

    /**
     * List of validation error messages.
     *
     * @var array<int, string>
     */
    private array $err_msgs = [];

    /**
     * Scalar context per error.
     *
     * @var array<int, array<string, scalar|null>>
     */
    private array $err_context = [];

    /**
     * Top-level summary message.
     *
     * @var ?string
     */
    private ?string $msg = null;

    /**
     * HTTP response status.
     *
     * @var ?int
     */
    private ?int $status = null;

    /**
     * Constructor.
     *
     * @param Club_Role_Repository_Interface|null $club_role_repository Club role repository port.
     * @param Player_Repository_Interface|null    $player_repository    Player repository port.
     * @param User_Repository_Interface|null      $user_repository      User repository port.
     * @param Club_Repository_Interface|null      $club_repository      Club repository port.
     */
    public function __construct(
        private readonly ?Club_Role_Repository_Interface $club_role_repository = null,
        private readonly ?Player_Repository_Interface $player_repository = null,
        private readonly ?User_Repository_Interface $user_repository = null,
        private readonly ?Club_Repository_Interface $club_repository = null,
    ) {
    }

    /**
     * Validate club name.
     *
     * @param string|null $name Club name.
     * @return self
     */
    public function name( ?string $name ): self {
        if ( empty( $name ) || '' === trim( $name ) ) {
            $this->add_error( 'club', Club_Error::NAME_REQUIRED );
        }

        return $this;
    }

    /**
     * Validate shortcode.
     *
     * @param string|null $shortcode Short code.
     * @return self
     */
    public function short_code( ?string $shortcode ): self {
        if ( empty( $shortcode ) || '' === trim( $shortcode ) ) {
            $this->add_error( 'shortcode', Club_Error::SHORTCODE_REQUIRED );
        }

        return $this;
    }

    /**
     * Validate club type.
     *
     * @param string|null $type Club type.
     * @return self
     */
    public function type( ?string $type ): self {
        if ( empty( $type ) || '' === trim( $type ) ) {
            $this->add_error( 'type', Club_Error::TYPE_REQUIRED );
        }

        return $this;
    }

    /**
     * Validate club address.
     *
     * @param string|null $address Address.
     * @return self
     */
    public function address( ?string $address ): self {
        if ( empty( $address ) || '' === trim( $address ) ) {
            $this->add_error( 'address', Club_Error::ADDRESS_REQUIRED );
        }

        return $this;
    }

    /**
     * Validate match secretary.
     *
     * @param int|null $match_secretary Match secretary player ID.
     * @param string   $error_field Error field name.
     *
     * @return self
     * @throws LogicException When player repository is not configured.
     */
    public function match_secretary( ?int $match_secretary, string $error_field = 'match_secretary' ): self {
        if ( empty( $match_secretary ) ) {
            $this->add_error( $error_field, Club_Error::MATCH_SECRETARY_REQUIRED );
            return $this;
        }

        if ( null === $this->player_repository ) {
            throw new LogicException( 'Player repository has not been configured on this Club_Input_Validator instance.' );
        }

        $player = $this->player_repository->find( $match_secretary );
        if ( ! $player ) {
            $this->add_error( $error_field, Club_Error::MATCH_SECRETARY_NOT_FOUND );
        }

        return $this;
    }

    /**
     * Validate telephone number.
     *
     * @param string|null $telephone          Telephone number.
     * @param string      $error_field        Error field name.
     * @param bool        $field_ref_override Whether to override the error field name.
     * @return self
     */
    public function telephone( ?string $telephone, string $error_field = 'contactno', bool $field_ref_override = false ): self {
        $field = 'contactno';
        if ( $field_ref_override ) {
            $field = $error_field;
        } elseif ( 'contactno' !== $error_field ) {
            $field .= '-' . $error_field;
        }

        if ( empty( $telephone ) ) {
            $this->add_error( $field, Club_Error::TELEPHONE_REQUIRED );
        }

        return $this;
    }

    /**
     * Validate email address.
     *
     * @param string|null $email              Email address.
     * @param int|null    $user_id            User/player ID.
     * @param bool        $email_required     Whether email is required.
     * @param string|null $field_ref          Field reference.
     * @param bool        $field_ref_override Whether to override field reference.
     *
     * @return self
     * @throws LogicException When player repository is not configured.
     */
    public function email( ?string $email, ?int $user_id = null, bool $email_required = true, ?string $field_ref = null, bool $field_ref_override = false ): self {
        $err_field = 'contactemail';
        if ( $field_ref_override ) {
            $err_field = $field_ref ?? 'contactemail';
        } elseif ( ! empty( $field_ref ) ) {
            $err_field .= '-' . $field_ref;
        }

        if ( empty( $email ) ) {
            if ( $email_required ) {
                $this->add_error( $err_field, Club_Error::EMAIL_REQUIRED );
            }
        } else {
            if ( null === $this->player_repository ) {
                throw new LogicException( 'Player repository has not been configured on this Club_Input_Validator instance.' );
            }
            $player    = $this->player_repository->find( $email, 'email' );
            $player_id = $player->ID ?? $player->id ?? 0;
            if ( $player && $user_id !== $player_id ) {
                $display_name = $player->display_name ?? '';
                $this->add_error( $err_field, Club_Error::EMAIL_ALREADY_USED, 400, [ 'display_name' => $display_name ] );
            }
        }

        return $this;
    }

    /**
     * Validate club role ID exists.
     *
     * @param int|null $club_role_id Club role ID.
     *
     * @return self
     * @throws LogicException When club role repository is not configured.
     */
    public function club_role( ?int $club_role_id ): self {
        if ( empty( $club_role_id ) ) {
            $this->add_error( 'userName', Club_Error::CLUB_ROLE_NOT_FOUND );
            return $this;
        }

        if ( null === $this->club_role_repository ) {
            throw new LogicException( 'Club role repository has not been configured on this Club_Input_Validator instance.' );
        }

        $club_role = $this->club_role_repository->find( $club_role_id );
        if ( ! $club_role ) {
            $this->add_error( 'userName', Club_Error::CLUB_ROLE_NOT_FOUND );
        }

        return $this;
    }

    /**
     * Validate user ID exists.
     *
     * @param int|null $user_id     User ID.
     * @param string   $error_field Error field name.
     *
     * @return self
     * @throws LogicException When user repository is not configured.
     */
    public function user( ?int $user_id, string $error_field = 'userName' ): self {
        if ( empty( $user_id ) ) {
            $this->add_error( $error_field, Club_Error::USER_REQUIRED );
            return $this;
        }

        if ( null === $this->user_repository ) {
            throw new LogicException( 'User repository has not been configured on this Club_Input_Validator instance.' );
        }

        $user = $this->user_repository->find_by_id( $user_id );
        if ( ! $user ) {
            $this->add_error( $error_field, Club_Error::USER_NOT_FOUND );
        }

        return $this;
    }

    /**
     * Validate club exists.
     *
     * @param string|null $club_id     Club ID or slug.
     * @param string      $error_field Error field name.
     *
     * @return self
     * @throws LogicException When club repository is not configured.
     */
    public function club( ?string $club_id, string $error_field = 'club' ): self {
        if ( empty( $club_id ) ) {
            $this->add_error( $error_field, Club_Error::CLUB_NOT_FOUND );
            return $this;
        }

        if ( null === $this->club_repository ) {
            throw new LogicException( 'Club repository has not been configured on this Club_Input_Validator instance.' );
        }

        $club = $this->club_repository->find_by_id( $club_id );
        if ( ! $club ) {
            $this->add_error( $error_field, Club_Error::CLUB_NOT_FOUND );
        }

        return $this;
    }

    /**
     * Whether validation has recorded errors.
     *
     * @return bool
     */
    public function has_errors(): bool {
        return $this->error;
    }

    /**
     * Get list of validation error messages.
     *
     * @return array<int, string>
     */
    public function get_error_messages(): array {
        return $this->err_msgs;
    }

    /**
     * Get first error message or null.
     *
     * @return string|null
     */
    public function get_first_error_message(): ?string {
        return $this->err_msgs[0] ?? null;
    }

    /**
     * Get scalar context of the first error.
     *
     * @return array<string, scalar|null>
     */
    public function get_first_error_context(): array {
        return $this->err_context[0] ?? array();
    }

    /**
     * Get list of error field names.
     *
     * @return array<int, string>
     */
    public function get_error_fields(): array {
        return $this->err_flds;
    }

    /**
     * Get HTTP status code.
     *
     * @return int
     */
    public function get_status(): int {
        return $this->status ?? 400;
    }

    /**
     * Return boundary-compatible details object (matches legacy $validator->get_details()).
     *
     * @return object
     */
    public function get_details(): object {
        $details              = new stdClass();
        $details->error       = $this->error;
        $details->err_flds    = $this->err_flds;
        $details->err_msgs    = $this->err_msgs;
        $details->err_context = $this->err_context;
        $details->msg         = $this->msg;
        $details->status      = $this->status;

        return $details;
    }

    /**
     * Record an error.
     *
     * @param string     $field   Field name.
     * @param Club_Error $error   Error code.
     * @param int        $status  HTTP status code.
     * @param array      $context Scalar context.
     */
    private function add_error( string $field, Club_Error $error, int $status = 400, array $context = [] ): void {
        $this->error         = true;
        $this->err_flds[]    = $field;
        $this->err_msgs[]    = $error->value;
        $this->err_context[] = $context;
        $this->status        = $status;
    }
}
