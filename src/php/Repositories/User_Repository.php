<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories;

use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Domain\Shared\Utc_Year;
use Closure;
use Exception;
use Racketmanager\Infrastructure\Wordpress\Messages\Email_Opt_In_Lookup;
use Racketmanager\Domain\Player\User;
use Racketmanager\Domain\Player\User_Factory;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;
use stdClass;
use wpdb;
use Throwable;
use function add_user_meta;
use function count;
use function delete_user_meta;
use function error_log; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
use function get_user_by;
use function get_user_meta;
use function get_userdata;
use function in_array;
use function is_array;
use function is_numeric;
use function is_object;
use function is_string;
use function is_wp_error;
use function trim;
use function update_user_meta;
use function wp_set_auth_cookie;
use function wp_set_password;
use function wp_update_user;

/**
 * Initialises the user repository with optional lazy resolvers for related favourite repositories.
 */
class User_Repository implements User_Repository_Interface {
    private wpdb $wpdb;

    private Clock_Interface $clock;
    private ?Closure $league_repository_resolver;
    private ?Closure $club_repository_resolver;
    private ?Closure $event_repository_resolver;
    private ?Closure $player_repository_resolver;
    private ?Closure $team_repository_resolver;
    private ?League_Repository_Interface $league_repository = null;
    private ?Club_Repository_Interface $club_repository     = null;
    private ?Event_Repository_Interface $event_repository   = null;
    private ?Player_Repository_Interface $player_repository = null;
    private ?Team_Repository_Interface $team_repository     = null;

    /**
     * Initialises the repository resolver closures for league, club, event, player, and team access.
     *
     * @param wpdb            $wpdb WordPress database connection passed to internally built repositories.
     * @param Clock_Interface $clock Clock used to derive ages.
     * @param ?Closure        $league_repository_resolver Optional closure used to resolve the league repository.
     * @param ?Closure        $club_repository_resolver Optional closure used to resolve the club repository.
     * @param ?Closure        $event_repository_resolver Optional closure used to resolve the event repository.
     * @param ?Closure        $player_repository_resolver Optional closure used to resolve the player repository.
     * @param ?Closure        $team_repository_resolver Optional closure used to resolve the team repository.
     *
     * @return void
     */
    public function __construct(
        wpdb $wpdb,
        Clock_Interface $clock,
        ?Closure $league_repository_resolver = null,
        ?Closure $club_repository_resolver = null,
        ?Closure $event_repository_resolver = null,
        ?Closure $player_repository_resolver = null,
        ?Closure $team_repository_resolver = null
    ) {
        $this->wpdb                       = $wpdb;
        $this->clock                      = $clock;
        $this->league_repository_resolver = $league_repository_resolver;
        $this->club_repository_resolver   = $club_repository_resolver;
        $this->event_repository_resolver  = $event_repository_resolver;
        $this->player_repository_resolver = $player_repository_resolver;
        $this->team_repository_resolver   = $team_repository_resolver;
    }

    /**
     * Resolves and returns the league repository instance, creating it lazily when needed.
     *
     * @return League_Repository_Interface The resolved league repository instance.
     * @throws Throwable If the repository resolver or repository creation fails.
     */
    private function league_repository(): League_Repository_Interface {
        return $this->league_repository ??= $this->league_repository_resolver
            ? ( $this->league_repository_resolver )()
            : new League_Repository( $this->wpdb, fn() => $this->event_repository() );
    }

    /**
     * Gets the club repository instance, resolving or creating it when needed.
     *
     * @return Club_Repository_Interface The cached, resolved, or newly created club repository.
     * @throws Throwable If the repository resolver or repository construction fails.
     */
    private function club_repository(): Club_Repository_Interface {
        return $this->club_repository ??= $this->club_repository_resolver ? ( $this->club_repository_resolver )() : new Club_Repository( $this->wpdb );
    }

    /**
     * Retrieves the event repository, resolving and caching it when necessary.
     *
     * @return Event_Repository_Interface The resolved event repository instance.
     * @throws Throwable If the repository resolver or repository construction fails.
     */
    private function event_repository(): Event_Repository_Interface {
        return $this->event_repository ??= $this->event_repository_resolver ? ( $this->event_repository_resolver )() : new Event_Repository( $this->wpdb );
    }

    /**
     * Gets the player repository instance, resolving or creating it when needed.
     *
     * @return Player_Repository_Interface The cached, resolved, or newly created player repository.
     * @throws Throwable If the repository resolver or repository construction fails.
     */
    private function player_repository(): Player_Repository_Interface {
        return $this->player_repository ??= $this->player_repository_resolver ? ( $this->player_repository_resolver )() : new Player_Repository( $this->wpdb, $this->clock );
    }

    /**
     * Gets the team repository instance, resolving or creating it when needed.
     *
     * @return Team_Repository_Interface The cached, resolved, or newly created team repository.
     * @throws Throwable If the repository resolver or repository construction fails.
     */
    private function team_repository(): Team_Repository_Interface {
        return $this->team_repository ??= $this->team_repository_resolver ? ( $this->team_repository_resolver )() : new Team_Repository( $this->wpdb );
    }

    /**
     * Finds a user by numeric ID or login name.
     *
     * @param int|string $user_id The user ID or login name to look up.
     *
     * @return ?User The hydrated user instance, or null if no matching user is found.
     * @throws Throwable This method does not throw exceptions.
     */
    public function find( int|string $user_id ): ?User {
        $id = $this->resolve_user_id( $user_id );
        if ( $id <= 0 ) {
            return null;
        }

        $user_data = get_userdata( $id );
        if ( ! $user_data ) {
            return null;
        }

        return $this->hydrate_user( $user_data );
    }

    /**
     * Resolves a user ID from an integer, numeric string, or login name.
     *
     * @param int|string $user_id The user ID or login name to resolve.
     *
     * @return int The resolved numeric user ID, or 0 if unresolved.
     */
    private function resolve_user_id( int|string $user_id ): int {
        if ( is_numeric( $user_id ) ) {
            return (int) $user_id;
        }

        if ( is_string( $user_id ) && '' !== $user_id ) {
            $user_obj = get_user_by( 'login', $user_id );
            if ( $user_obj && isset( $user_obj->ID ) ) {
                return (int) $user_obj->ID;
            }
        }

        return 0;
    }

    /**
     * Finds a user by ID, returning null when no ID is provided.
     *
     * @param int|string|null $id The user ID to locate, or null to return no user.
     *
     * @return ?User The matching user, or null if no ID is provided or no user is found.
     * @throws Throwable No exceptions are thrown directly by this method.
     */
    public function find_by_id( int|string|null $id ): ?User {
        if ( null === $id ) {
            return null;
        }
        return $this->find( $id );
    }

    /**
     * Saves changes to an existing user entity and related user metadata.
     *
     * @param object $entity The user entity containing the updated values to persist.
     *
     * @return bool|int The user ID when changes are saved, 0 when no changes are made, or false when the entity is invalid.
     * @throws Throwable This method does not throw exceptions.
     */
    public function save( object $entity ): bool|int {
        if ( ! $entity instanceof User || empty( $entity->id ) ) {
            return false;
        }

        $user_id = $entity->id;

        $stored_email     = $this->stored_email( $user_id );
        $stored_firstname = (string) get_user_meta( $user_id, 'first_name', true );
        $stored_surname   = (string) get_user_meta( $user_id, 'last_name', true );
        $stored_contactno = (string) get_user_meta( $user_id, 'contactno', true );
        $stored_gender    = (string) get_user_meta( $user_id, 'gender', true );
        $stored_btm       = get_user_meta( $user_id, 'btm', true );
        $stored_yob       = get_user_meta( $user_id, 'year_of_birth', true );

        $stored_meta = array(
            'firstname' => $stored_firstname,
            'surname'   => $stored_surname,
            'contactno' => $stored_contactno,
            'gender'    => $stored_gender,
            'btm'       => $stored_btm,
            'yob'       => $stored_yob,
        );

        $core_changed = $this->update_core_user( $user_id, $entity, $stored_email, $stored_firstname, $stored_surname );
        $meta_changed = $this->update_user_metadata( $user_id, $entity, $stored_meta );
        $auth_changed = $this->update_password_and_auth( $user_id, $entity->password ?? null );
        $opts_changed = isset( $entity->opt_ins ) && is_array( $entity->opt_ins ) && $this->sync_opt_ins( $user_id, $entity );

        $changed = $core_changed || $meta_changed || $auth_changed || $opts_changed;

        return $changed ? $user_id : 0;
    }

    /**
     * Updates core WordPress user fields including email and display name with fallback error handling.
     *
     * @param int    $user_id The WordPress user ID.
     * @param User   $entity The user entity containing potential updates.
     * @param string $stored_email The currently stored email.
     * @param string $stored_firstname The currently stored first name.
     * @param string $stored_surname The currently stored surname.
     *
     * @return bool True if core user fields were updated, false otherwise.
     */
    private function update_core_user( int $user_id, User $entity, string $stored_email, string $stored_firstname, string $stored_surname ): bool {
        $new_email     = $entity->email ?: $entity->user_email ?: '';
        $new_firstname = isset( $entity->firstname ) ? (string) $entity->firstname : $stored_firstname;
        $new_surname   = isset( $entity->surname ) ? (string) $entity->surname : $stored_surname;

        $core_update = array( 'ID' => $user_id );

        if ( '' !== $new_email && $stored_email !== $new_email ) {
            $core_update['user_email'] = $new_email;
        }
        if ( $stored_firstname !== $new_firstname || $stored_surname !== $new_surname ) {
            $core_update['display_name'] = trim( $new_firstname . ' ' . $new_surname );
        }

        if ( count( $core_update ) <= 1 ) {
            return false;
        }

        $updated = wp_update_user( $core_update );
        if ( is_wp_error( $updated ) ) {
            error_log( 'Unable to update user ' . $user_id . ' - ' . $updated->get_error_message() );  // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            unset( $core_update['user_email'] );
            if ( count( $core_update ) > 1 ) {
                $updated = wp_update_user( $core_update );
                if ( ! is_wp_error( $updated ) ) {
                    $entity->set_display_name( $core_update['display_name'] ?? $entity->display_name ?? '' );
                    return true;
                }
            }
            return false;
        }

        if ( isset( $core_update['user_email'] ) ) {
            $entity->set_email( $new_email );
        }
        if ( isset( $core_update['display_name'] ) ) {
            $entity->set_display_name( $core_update['display_name'] );
        }

        return true;
    }

    /**
     * Updates user metadata fields when entity values differ from stored metadata.
     *
     * @param int   $user_id The WordPress user ID.
     * @param User  $entity The user entity containing potential metadata updates.
     * @param array $stored_meta The currently stored user metadata values.
     *
     * @return bool True if any metadata field was updated, false otherwise.
     */
    private function update_user_metadata( int $user_id, User $entity, array $stored_meta ): bool {
        $changed = false;

        $stored_firstname = $stored_meta['firstname'] ?? '';
        $stored_surname   = $stored_meta['surname'] ?? '';
        $stored_contactno = $stored_meta['contactno'] ?? '';
        $stored_gender    = $stored_meta['gender'] ?? '';
        $stored_btm       = $stored_meta['btm'] ?? null;
        $stored_yob       = $stored_meta['yob'] ?? null;

        if ( isset( $entity->firstname ) && $stored_firstname !== (string) $entity->firstname ) {
            update_user_meta( $user_id, 'first_name', $entity->firstname );
            $changed = true;
        }
        if ( isset( $entity->surname ) && $stored_surname !== (string) $entity->surname ) {
            update_user_meta( $user_id, 'last_name', $entity->surname );
            $changed = true;
        }
        if ( isset( $entity->contactno ) && $stored_contactno !== (string) $entity->contactno ) {
            update_user_meta( $user_id, 'contactno', $entity->contactno );
            $changed = true;
        }
        if ( isset( $entity->gender ) && $stored_gender !== (string) $entity->gender ) {
            update_user_meta( $user_id, 'gender', $entity->gender );
            $changed = true;
        }
        if ( $this->btm_changed( $stored_btm, $entity->btm ?? null ) ) {
            update_user_meta( $user_id, 'btm', $entity->btm );
            $changed = true;
        }
        if ( isset( $entity->year_of_birth ) && (int) $stored_yob !== (int) $entity->year_of_birth ) {
            update_user_meta( $user_id, 'year_of_birth', $entity->year_of_birth );
            $changed = true;
        }

        return $changed;
    }

    /**
     * Updates password and authentication cookie when a non-empty password is provided.
     *
     * @param int     $user_id The WordPress user ID.
     * @param ?string $password The new password to set, or null/empty.
     *
     * @return bool True if password was updated, false otherwise.
     */
    private function update_password_and_auth( int $user_id, ?string $password ): bool {
        if ( empty( $password ) ) {
            return false;
        }

        wp_set_password( $password, $user_id );
        wp_set_auth_cookie( $user_id, 1, true );

        return true;
    }

    /**
     * Updates a user's contact number and email address when they differ from the current values.
     *
     * @param User   $user The user whose contact details should be updated.
     * @param string $contact_no The new contact number to store for the user.
     * @param string $contact_email The new email address to store for the user.
     *
     * @return bool True if any contact detail was updated, false if no changes were made or the email update failed.
     * @throws Throwable This method does not throw exceptions.
     */
    public function update_contact( User $user, string $contact_no, string $contact_email ): bool {
        $updates               = false;
        $user_id               = $user->id;
        $current_contact_no    = (string) get_user_meta( $user_id, 'contactno', true );
        $current_contact_email = $user->user_email;
        if ( $current_contact_no !== $contact_no ) {
            update_user_meta( $user_id, 'contactno', $contact_no );
            $user->set_contactno( $contact_no );
            $updates = true;
        }
        if ( $current_contact_email !== $contact_email ) {
            $result = wp_update_user(
                array(
                    'ID'         => $user_id,
                    'user_email' => $contact_email,
                )
            );
            if ( is_wp_error( $result ) ) {
                error_log( 'Unable to update user email ' . $user_id . ' - ' . $contact_email . ' - ' . $result->get_error_message() );  // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                return false;
            }
            $user->set_email( $contact_email );
            $updates = true;
        }
        return $updates;
    }

    /**
     * Retrieves a user's favourites, optionally filtered by favourite type.
     *
     * @param User    $user The user whose favourites should be retrieved.
     * @param ?string $type The optional favourite type to retrieve.
     *
     * @return array The matching favourites for the requested type, or grouped favourites for all supported types.
     * @throws Throwable This method does not throw exceptions.
     */
    public function get_favourites( User $user, ?string $type = null ): array {
        $favourites_types = array( 'competition', 'league', 'club', 'team', 'player' );
        $favourites       = array();
        if ( $type ) {
            if ( in_array( $type, $favourites_types, true ) ) {
                $favourites = $this->get_favourites_for_type( $user, $type );
            }
            return $favourites;
        }
        foreach ( $favourites_types as $f => $favourites_type ) {
            $favourites[ $f ]['name'] = $favourites_type;
            $type_favourites          = $this->get_favourites_for_type( $user, $favourites_type );
            array_multisort( $type_favourites );
            $favourites[ $f ]['favourites'] = $type_favourites;
        }
        return $favourites;
    }

    /**
     * Deletes an item by its ID.
     *
     * @param int $id The ID of the item to delete.
     *
     * @return bool True if the item was deleted successfully, false otherwise.
     * @throws Throwable If the delete operation fails.
     */
    public function delete( int $id ): bool {
        return false;
    }

    /**
     * Retrieves a user's favourite items for the specified favourite type.
     *
     * @param User   $user The user whose favourites should be retrieved.
     * @param string $favourites_type The type of favourites to retrieve.
     *
     * @return array The list of favourite items with ID, name, and detail data.
     * @throws Throwable This method does not throw exceptions.
     */
    private function get_favourites_for_type( User $user, string $favourites_type ): array {
        $userid          = $user->ID;
        $meta_key        = 'favourite-' . $favourites_type;
        $meta_favourites = get_user_meta( $userid, $meta_key, false );
        if ( ! is_array( $meta_favourites ) ) {
            $meta_favourites = array();
        }
        $favourites = array();
        foreach ( $meta_favourites as $i => $favourite ) {
            $favourites[ $i ] = $this->resolve_favourite_item( $favourites_type, $favourite );
        }
        return $favourites;
    }

    /**
     * Resolves a single favourite item into an object containing its ID, name, and detail.
     *
     * @param string $favourites_type The type of favourite to resolve.
     * @param mixed  $favourite The favourite identifier or name.
     *
     * @return stdClass The resolved favourite item.
     * @throws Throwable If repository lookup fails.
     */
    private function resolve_favourite_item( string $favourites_type, mixed $favourite ): stdClass {
        $favourite_item = new stdClass();

        [ $detail, $name_property ] = match ( $favourites_type ) {
            'league'      => [ $this->find_favourite_league( $favourite ), 'title' ],
            'club'        => [ $favourite ? $this->club_repository()->find_by_id( $favourite ) : null, 'name' ],
            'competition' => [ $favourite ? $this->event_repository()->find_by_id( $favourite ) : null, 'name' ],
            'player'      => [ $favourite ? $this->player_repository()->find( $favourite ) : null, 'display_name' ],
            'team'        => [ $favourite ? $this->team_repository()->find_by_id( $favourite ) : null, 'title' ],
            default       => [ null, null ],
        };

        if ( null !== $name_property ) {
            $favourite_item->name   = is_object( $detail ) ? ( $detail->{$name_property} ?? '' ) : '';
            $favourite_item->detail = is_object( $detail ) ? $detail : null;
        }

        $favourite_item->id = $favourite;

        return $favourite_item;
    }

    /**
     * Finds the favourite league by ID or name.
     *
     * @param mixed $favourite The favourite league identifier or name to search for.
     *
     * @return ?object The matching league object, or null when no favourite value is provided.
     * @throws Throwable If the league repository lookup fails.
     */
    private function find_favourite_league( mixed $favourite ): ?object {
        if ( empty( $favourite ) ) {
            return null;
        }
        return is_numeric( $favourite )
            ? $this->league_repository()->find_by_id( (int) $favourite )
            : $this->league_repository()->find_by_name( (string) $favourite );
    }

    /**
     * Synchronises a user's stored email opt-in choices with the provided user entity.
     *
     * @param int  $user_id The WordPress user ID whose opt-in metadata should be synchronized.
     * @param User $entity The user entity containing the desired opt-in choices.
     *
     * @return bool True if opt-in metadata was updated, false otherwise.
     * @throws Exception If an underlying metadata operation fails unexpectedly.
     */
    private function sync_opt_ins( int $user_id, User $entity ): bool {
        $updates          = false;
        $opt_in_choices   = Email_Opt_In_Lookup::all();
        $existing_opt_ins = get_user_meta( $user_id, 'racketmanager_opt_in', false ) ?: array();
        $existing_opt_ins = array_map( 'strval', is_array( $existing_opt_ins ) ? $existing_opt_ins : array() );
        $desired          = array_values( array_unique( array_map( 'strval', $entity->opt_ins ) ) );
        $opt_ins          = array();
        foreach ( $opt_in_choices as $opt_in_choice => $opt_in_desc ) {
            $choice_str = (string) $opt_in_choice;
            $has_choice = in_array( $choice_str, $desired, true );
            if ( in_array( $choice_str, $existing_opt_ins, true ) ) {
                if ( ! $has_choice ) {
                    delete_user_meta( $user_id, 'racketmanager_opt_in', $opt_in_choice );
                    $updates = true;
                } else {
                    $opt_ins[] = $choice_str;
                }
            } elseif ( $has_choice ) {
                add_user_meta( $user_id, 'racketmanager_opt_in', $opt_in_choice );
                $opt_ins[] = $choice_str;
                $updates   = true;
            }
        }
        $entity->set_opt_ins( $opt_ins );
        return $updates;
    }

    /**
     * Determines whether the BTM value has changed between stored and incoming values.
     *
     * @param mixed $stored The currently stored BTM value.
     * @param mixed $incoming The incoming BTM value to compare against the stored value.
     *
     * @return bool True if the BTM value has changed, otherwise false.
     * @throws Throwable If value comparison fails unexpectedly.
     */
    private function btm_changed( mixed $stored, mixed $incoming ): bool {
        if ( empty( $stored ) ) {
            return ! empty( $incoming );
        }
        return (int) $stored !== (int) $incoming;
    }

    /**
     * Retrieves the stored email address for a user.
     *
     * @param int $user_id The user ID to retrieve the stored email address for.
     *
     * @return string The stored user email address, or an empty string when unavailable.
     * @throws Throwable If retrieving the user data fails unexpectedly.
     */
    private function stored_email( int $user_id ): string {
        $userdata = get_userdata( $user_id );
        if ( ! $userdata ) {
            return '';
        }
        if ( isset( $userdata->user_email ) ) {
            $email = $userdata->user_email;
        } elseif ( isset( $userdata->data->user_email ) ) {
            $email = (string) $userdata->data->user_email;
        }
        return $email ?? '';
    }

    /**
     * Hydrates a domain user from a WordPress user object and related metadata.
     *
     * @param object $wp_user The WordPress user object to hydrate.
     *
     * @return User The hydrated user instance.
     * @throws Throwable If user metadata retrieval or user factory hydration fails.
     */
    private function hydrate_user( object $wp_user ): User {
        $data = get_object_vars( $wp_user );
        if ( isset( $data['data'] ) && is_object( $data['data'] ) ) {
            $data = array_merge( get_object_vars( $data['data'] ), $data );
        }
        $id = (int) ( $data['ID'] ?? ( $data['id'] ?? ( $wp_user->ID ?? ( $wp_user->id ?? 0 ) ) ) );

        $meta_attributes = $this->build_user_metadata_attributes( $id );

        return User_Factory::from_array( array_merge( $data, $meta_attributes ) );
    }

    /**
     * Loads and builds user metadata attributes for user hydration.
     *
     * @param int $id The user ID.
     *
     * @return array<string, mixed> The metadata attributes for the user.
     */
    private function build_user_metadata_attributes( int $id ): array {
        $year_of_birth = (string) get_user_meta( $id, 'year_of_birth', true );
        $age           = ! empty( $year_of_birth ) ? Utc_Year::of( $this->clock->now() ) - (int) $year_of_birth : 0;
        $locked_user   = (string) get_user_meta( $id, 'locked_user', true );
        $locked_name   = '';
        if ( ! empty( $locked_user ) ) {
            $locked_ud   = get_userdata( (int) $locked_user );
            $locked_name = ( $locked_ud && isset( $locked_ud->display_name ) ) ? $locked_ud->display_name : '';
        }
        $opt_ins = get_user_meta( $id, 'racketmanager_opt_in', false );

        return array(
            'firstname'        => (string) get_user_meta( $id, 'first_name', true ),
            'surname'          => (string) get_user_meta( $id, 'last_name', true ),
            'gender'           => (string) get_user_meta( $id, 'gender', true ),
            'type'             => (string) get_user_meta( $id, 'racketmanager_type', true ),
            'btm'              => (string) get_user_meta( $id, 'btm', true ),
            'year_of_birth'    => $year_of_birth,
            'age'              => $age,
            'contactno'        => (string) get_user_meta( $id, 'contactno', true ),
            'removed_date'     => (string) get_user_meta( $id, 'remove_date', true ),
            'removed_user'     => (string) get_user_meta( $id, 'remove_user', true ),
            'locked'           => (string) get_user_meta( $id, 'locked', true ),
            'locked_date'      => (string) get_user_meta( $id, 'locked_date', true ),
            'locked_user'      => $locked_user,
            'locked_user_name' => $locked_name,
            'system_record'    => (string) get_user_meta( $id, 'racketmanager_type', true ),
            'opt_ins'          => is_array( $opt_ins ) ? array_values( array_map( 'strval', $opt_ins ) ) : array(),
        );
    }
}
