<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Commands;

use Exception;
use Racketmanager\Application\Competition\Queries\Club_Entry_Selection_Service;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Exceptions\Player_Not_Found_Exception;
use Throwable;
use WP_Error;

/**
 * Checks whether a user is authorised to submit an entry for a club in the specified competition.
 */
final readonly class Submit_Club_Entry_Authorizer {
    /**
     * Initialises the service with club entry selection and settings dependencies.
     *
     * @param Club_Entry_Selection_Service $club_entry_selection Service used to select club entries.
     * @param Settings_Service_Interface   $settings_service Service used to access settings.
     *
     * @return void
     * @throws Throwable No exceptions are thrown by this constructor.
     */
    public function __construct(
        private Club_Entry_Selection_Service $club_entry_selection,
        private Settings_Service_Interface $settings_service
    ) {}

    /**
     * Checks whether a user is authorised to enter a club for a competition.
     *
     * @param ?int   $club_id The club identifier to check.
     * @param ?int   $user_id The user identifier to check.
     * @param bool   $is_admin Whether the user has administrator privileges.
     * @param string $competition_type The competition type used to determine entry settings.
     *
     * @return ?WP_Error A WP_Error when the user is not authorised, or null when authorised.
     * @throws Throwable When an underlying service throws an unhandled exception during the authorisation check.
     */
    /**
     * Checks whether a user is authorised to enter a club for a competition.
     *
     * @param ?int   $club_id The club identifier to check.
     * @param ?int   $user_id The user identifier to check.
     * @param bool   $is_admin Whether the user has administrator privileges.
     * @param string $competition_type The competition type used to determine entry settings.
     *
     * @return ?WP_Error A WP_Error when the user is not authorised, or null when authorised.
     * @throws Throwable When an underlying service throws an unhandled exception during the authorisation check.
     */
    public function check( ?int $club_id, ?int $user_id, bool $is_admin, string $competition_type ): ?WP_Error {
        if ( ! $club_id || ! $user_id ) {
            return $this->unauthorised_error();
        }

        $entry_level = $this->settings_service->get_field( $competition_type, 'entry_level' );
        $clubs       = $this->fetch_available_clubs(
            $is_admin,
            $user_id,
            $club_id,
            is_string( $entry_level ) ? $entry_level : null
        );

        if ( ! $this->is_club_allowed( $clubs, $is_admin, $club_id ) ) {
            return $this->unauthorised_error();
        }

        return null;
    }

    /**
     * Fetches clubs available for entry selection.
     *
     * @param bool        $is_admin Whether the current user has administrator privileges.
     * @param int         $user_id The ID of the user requesting available clubs.
     * @param int         $club_id The ID of the club used to filter availability.
     * @param string|null $entry_level The entry level used to filter available clubs.
     *
     * @return int|bool|array|object The available clubs list, or an empty array when the player is not found.
     * @throws Player_Not_Found_Exception Not thrown by this method because it is handled internally.
     */
    private function fetch_available_clubs( bool $is_admin, int $user_id, int $club_id, ?string $entry_level ): int|bool|array|object {
        try {
            return $this->club_entry_selection->available_clubs( $is_admin, $user_id, $club_id, $entry_level );
        } catch ( Player_Not_Found_Exception ) {
            return [];
        }
    }

    /**
     * Determines whether the specified club is allowed for the current access context.
     *
     * @param mixed $clubs Club data to check, either an admin club identifier or a list of club objects.
     * @param bool  $is_admin Whether the current user has administrator access.
     * @param int   $club_id Club identifier to match against the allowed clubs.
     *
     * @return bool True if the club is allowed, false otherwise.
     * @throws Exception This method does not throw any exceptions.
     */
    private function is_club_allowed( mixed $clubs, bool $is_admin, int $club_id ): bool {
        if ( $is_admin ) {
            return is_int( $clubs ) && $clubs > 0;
        }

        if ( ! is_array( $clubs ) ) {
            return false;
        }

        return array_any( $clubs, fn( $club ) => is_object( $club ) && ( $club->id ?? null ) === $club_id );
    }

    /**
     * Creates the standard unauthorised error.
     */
    private function unauthorised_error(): WP_Error {
        return new WP_Error( 'club', __( 'User not authorised for club entry for this competition', 'racketmanager' ) );
    }
}
