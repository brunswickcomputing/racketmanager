<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\Account;

use Racketmanager\Application\Account\Commands\Add_Favourite_Command;
use Racketmanager\Application\Account\Commands\Delete_Messages_Command;
use Racketmanager\Application\Account\Commands\Login_Command;
use Racketmanager\Application\Account\Commands\Reset_Password_Command;
use Racketmanager\Application\Account\Commands\Update_Account_Command;

/**
 * Parses HTTP request data into typed Account Application commands.
 */
final class Account_Request_Parser {
    /**
     * Parses post data into an Add_Favourite_Command.
     *
     * @param array $post Submitted POST data.
     * @param int   $user_id Current user identifier.
     *
     * @return Add_Favourite_Command
     */
    public static function add_favourite( array $post, int $user_id ): Add_Favourite_Command {
        $type = isset( $post['type'] ) ? sanitize_text_field( wp_unslash( $post['type'] ) ) : '';
        $id   = isset( $post['id'] ) ? (int) $post['id'] : 0;

        return new Add_Favourite_Command(
            type: $type,
            id: $id,
            user_id: $user_id
        );
    }

    /**
     * Parses post data into a Delete_Messages_Command.
     *
     * @param array $post Submitted POST data.
     * @param int   $user_id Current user identifier.
     *
     * @return Delete_Messages_Command
     */
    public static function delete_messages( array $post, int $user_id ): Delete_Messages_Command {
        $message_type = isset( $post['message_type'] ) ? sanitize_text_field( wp_unslash( (string) $post['message_type'] ) ) : null;

        return new Delete_Messages_Command(
            message_type: $message_type,
            user_id: $user_id
        );
    }

    /**
     * Parses post data into a Login_Command.
     *
     * @param array $post Submitted POST data.
     *
     * @return Login_Command
     */
    public static function login( array $post ): Login_Command {
        $user_login    = isset( $post['log'] ) ? sanitize_text_field( wp_unslash( $post['log'] ) ) : null;
        $user_password = isset( $post['pwd'] ) ? sanitize_text_field( wp_unslash( $post['pwd'] ) ) : null;
        $redirect_to   = isset( $post['redirect_to'] ) ? esc_url_raw( wp_unslash( $post['redirect_to'] ) ) : null;

        return new Login_Command(
            user_login: $user_login,
            user_password: $user_password,
            redirect_to: $redirect_to
        );
    }

    /**
     * Parses post data into a Reset_Password_Command.
     *
     * @param array $post Submitted POST data.
     *
     * @return Reset_Password_Command
     */
    public static function reset_password( array $post ): Reset_Password_Command {
        $user_login = isset( $post['user_login'] ) ? sanitize_text_field( wp_unslash( $post['user_login'] ) ) : null;

        return new Reset_Password_Command(
            user_login: $user_login
        );
    }

    /**
     * Parses post data into an Update_Account_Command.
     *
     * @param array $post Submitted POST data.
     *
     * @return Update_Account_Command
     */
    public static function update_account( array $post ): Update_Account_Command {
        return new Update_Account_Command(
            username: isset( $post['username'] ) ? sanitize_email( wp_unslash( $post['username'] ) ) : null,
            firstname: isset( $post['firstname'] ) ? sanitize_text_field( wp_unslash( $post['firstname'] ) ) : null,
            lastname: isset( $post['lastname'] ) ? sanitize_text_field( wp_unslash( $post['lastname'] ) ) : null,
            contactno: isset( $post['contactno'] ) ? sanitize_text_field( wp_unslash( $post['contactno'] ) ) : null,
            gender: isset( $post['gender'] ) ? sanitize_text_field( wp_unslash( $post['gender'] ) ) : null,
            btm: empty( $post['btm'] ) ? null : (int) $post['btm'],
            year_of_birth: empty( $post['year_of_birth'] ) ? null : (int) $post['year_of_birth'],
            password: isset( $post['password'] ) ? sanitize_text_field( wp_unslash( $post['password'] ) ) : null,
            re_password: isset( $post['rePassword'] ) ? sanitize_text_field( wp_unslash( $post['rePassword'] ) ) : null,
            opt_ins: isset( $post['opt_in'] ) && is_array( $post['opt_in'] ) ? wp_unslash( $post['opt_in'] ) : array()
        );
    }
}
