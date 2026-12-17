<?php
declare( strict_types=1 );
/**
 * User account gateway port.
 *
 * @package    RacketManager
 * @subpackage Application/Login/Ports
 */

namespace Racketmanager\Application\Login\Ports;

use Racketmanager\Application\Login\DTOs\New_User_Data;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Shared\Not_Permitted_Exception;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

/**
 * Access to user accounts.
 */
interface User_Account_Gateway_Interface {
    /**
     * Whether the string is a valid email address.
     *
     * @param string $email Email.
     *
     * @return bool
     */
    public function is_valid_email( string $email ): bool;

    /**
     * Whether an account exists with the value as username or email.
     *
     * @param string $email Email / username.
     *
     * @return bool
     */
    public function account_exists( string $email ): bool;

    /**
     * Generate a password.
     *
     * @return string
     */
    public function generate_password(): string;

    /**
     * Create a user.
     *
     * @param New_User_Data $data User data.
     *
     * @return int New user id.
     * @throws Validation_Failed_Exception When rejected.
     * @throws Database_Operation_Exception When storage fails.
     */
    public function create_user( New_User_Data $data ): int;

    /**
     * Send new user notifications to user and admin.
     *
     * @param int $user_id User id.
     *
     * @return void
     */
    public function notify_new_user( int $user_id ): void;

    /**
     * Total number of users.
     *
     * @return int
     */
    public function total_user_count(): int;

    /**
     * Create a password reset key.
     *
     * @param int $user_id User id.
     *
     * @return string
     * @throws Invalid_Argument_Exception When the user does not exist.
     * @throws Not_Permitted_Exception When password reset is not allowed for the user.
     * @throws Database_Operation_Exception When the key cannot be stored.
     */
    public function create_password_reset_key( int $user_id ): string;
}
