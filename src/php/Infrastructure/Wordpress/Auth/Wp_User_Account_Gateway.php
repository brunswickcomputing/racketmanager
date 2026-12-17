<?php
declare( strict_types=1 );
/**
 * WordPress user account gateway.
 *
 * @package    RacketManager
 * @subpackage Infrastructure/Wordpress/Auth
 */

namespace Racketmanager\Infrastructure\Wordpress\Auth;

use Racketmanager\Application\Login\DTOs\New_User_Data;
use Racketmanager\Application\Login\Ports\User_Account_Gateway_Interface;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Shared\Not_Permitted_Exception;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

/**
 * User accounts via WordPress.
 */
final class Wp_User_Account_Gateway implements User_Account_Gateway_Interface {
    /**
     * Valid email.
     *
     * @param string $email Email.
     *
     * @return bool
     */
    public function is_valid_email( string $email ): bool {
        return (bool) is_email( $email );
    }

    /**
     * Account exists as username or email.
     *
     * @param string $email Email.
     *
     * @return bool
     */
    public function account_exists( string $email ): bool {
        return (bool) ( username_exists( $email ) || email_exists( $email ) );
    }

    /**
     * Generate password.
     *
     * @return string
     */
    public function generate_password(): string {
        return wp_generate_password( 12, false );
    }

    /**
     * Create user.
     *
     * @param New_User_Data $data Data.
     *
     * @return int
     * @throws Validation_Failed_Exception When rejected.
     * @throws Database_Operation_Exception When storage fails.
     */
    public function create_user( New_User_Data $data ): int {
        $user_id = wp_insert_user(
            array(
                'user_login' => $data->login,
                'user_email' => $data->email,
                'user_pass'  => $data->password,
                'first_name' => $data->first_name,
                'last_name'  => $data->last_name,
                'nickname'   => $data->nickname,
            )
        );
        if ( is_wp_error( $user_id ) ) {
            $code = (string) $user_id->get_error_code();
            if ( 'db_insert_error' === $code ) {
                throw new Database_Operation_Exception( $user_id->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }
            throw new Validation_Failed_Exception( array( $code => $user_id->get_error_message() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return (int) $user_id;
    }

    /**
     * Notify user and admin.
     *
     * @param int $user_id User id.
     *
     * @return void
     */
    public function notify_new_user( int $user_id ): void {
        wp_new_user_notification( $user_id, null, 'both' );
    }

    /**
     * Total users.
     *
     * @return int
     */
    public function total_user_count(): int {
        $counts = count_users();
        return (int) ( $counts['total_users'] ?? 0 );
    }

    /**
     * Password reset key.
     *
     * @param int $user_id User id.
     *
     * @return string
     * @throws Invalid_Argument_Exception When the user does not exist.
     * @throws Not_Permitted_Exception When password reset is not allowed for the user.
     * @throws Database_Operation_Exception When the key cannot be stored.
     */
    public function create_password_reset_key( int $user_id ): string {
        $user = get_userdata( $user_id );
        if ( ! $user ) {
            throw new Invalid_Argument_Exception( 'User not found' );
        }
        $key = get_password_reset_key( $user );
        if ( is_wp_error( $key ) ) {
            $code = (string) $key->get_error_code();
            if ( 'invalidcombo' === $code ) {
                throw new Invalid_Argument_Exception( $key->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }
            if ( 'no_password_reset' === $code ) {
                throw new Not_Permitted_Exception( $key->get_error_message(), $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }
            throw new Database_Operation_Exception( $key->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return (string) $key;
    }
}
