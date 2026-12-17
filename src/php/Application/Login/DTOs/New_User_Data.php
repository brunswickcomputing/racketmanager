<?php
declare( strict_types=1 );
/**
 * New user data transfer object.
 *
 * @package    RacketManager
 * @subpackage Application/Login/DTOs
 */

namespace Racketmanager\Application\Login\DTOs;

/**
 * Data required to create a new user account.
 */
final readonly class New_User_Data {
    /**
     * Constructor.
     *
     * @param string $login      Login name.
     * @param string $email      Email address.
     * @param string $password   Plain password.
     * @param string $first_name First name.
     * @param string $last_name  Last name.
     * @param string $nickname   Nickname.
     */
    public function __construct(
        public string $login,
        public string $email,
        public string $password,
        public string $first_name,
        public string $last_name,
        public string $nickname
    ) {
    }
}
